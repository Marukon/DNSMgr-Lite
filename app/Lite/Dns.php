<?php
declare(strict_types=1);

namespace app\Lite;

use app\lib\DnsHelper;
use app\lib\DnsInterface;

final class Dns
{
    private const PAGE_SIZE = 25;
    private bool $sortColumnReady = false;

    public function __construct(private readonly Store $db, private readonly Auth $auth) {}

    private function ensureSortColumn(): void
    {
        if ($this->sortColumnReady) return;
        $hasColumn = fn (): bool => in_array('sort_order', array_column($this->db->all('PRAGMA table_info(domain)'), 'name'), true);
        if (!$hasColumn()) {
            try {
                $this->db->pdo->exec('ALTER TABLE domain ADD COLUMN sort_order INTEGER NOT NULL DEFAULT 0');
            } catch (\PDOException $e) {
                if (!$hasColumn()) throw $e;
            }
        }
        $this->sortColumnReady = true;
    }

    public function account(int $id): array
    {
        return $this->db->one('SELECT * FROM account WHERE id = ?', [$id]) ?? throw new Problem('DNS 账户不存在。', 404);
    }

    public function saveAccount(int $id, array $input): int
    {
        $old = $id ? $this->account($id) : null;
        $type = $old['type'] ?? textValue($input, 'type');
        $provider = DnsHelper::getList()[$type] ?? throw new Problem('请选择支持的 DNS 平台。');
        $config = $old ? json_decode($old['config'], true, flags: JSON_THROW_ON_ERROR) : [];
        foreach ($provider['config'] as $key => $field) {
            $value = textValue($input, $key);
            if ($value === '' && self::secretField($key) && !empty($config[$key])) continue;
            if (preg_match('/[\\x00-\\x1f\\x7f]/', $value)) throw new Problem('请检查 ' . $field['name'] . ' 是否含有换行或其他控制字符。');
            $required = !empty($field['required']) && !($type === 'cloudflare' && $key === 'email' && textValue($input, 'auth') === '1');
            if ($value === '' && $required) throw new Problem('请填写 ' . $field['name'] . '。');
            if (isset($field['options'])) {
                $allowed = $field['type'] === 'select' ? array_column($field['options'], 'value') : array_keys($field['options']);
                if (!in_array($value, array_map('strval', $allowed), true)) throw new Problem('无效选项：' . $field['name']);
            }
            if (in_array($key, ['base_url', 'url', 'endpoint'], true) && $value !== '' &&
                !in_array(parse_url($value, PHP_URL_SCHEME), ['http', 'https'], true)) {
                throw new Problem('服务地址须以 http:// 或 https:// 开头。');
            }
            $config[$key] = $value;
        }
        $name = textValue($input, 'name');
        if ($name === '' || mb_strlen($name) > 64) throw new Problem('账户名称须为 1–64 个字符。');
        $remark = textValue($input, 'remark');
        $json = json_encode($config, JSON_THROW_ON_ERROR);
        if ($id) {
            $this->db->run('UPDATE account SET name = ?, config = ?, remark = ? WHERE id = ?', [$name, $json, $remark, $id]);
            $this->db->run('DELETE FROM cache WHERE scope LIKE ?', [$id . ':%']);
        } else {
            $this->db->run('INSERT INTO account(type, name, config, remark, addtime) VALUES(?, ?, ?, ?, ?)',
                [$type, $name, $json, $remark, date('Y-m-d H:i:s')]);
            $id = (int) $this->db->pdo->lastInsertId();
        }
        return $id;
    }

    public static function secretField(string $key): bool
    {
        return (bool) preg_match('/(secret|token|password|pass$|api_?key|private)/i', $key);
    }

    public function zones(array $user, string $keyword, int $offset, int $limit, int $aid = 0): array
    {
        $this->ensureSortColumn();
        $filter = ' WHERE instr(lower(d.name), lower(?)) > 0';
        $params = [$keyword];
        if ($aid > 0) {
            $filter .= ' AND d.aid = ?';
            $params[] = $aid;
        }
        if (isset($user['only_domain'])) {
            $filter .= ' AND d.id = ?';
            $params[] = $user['only_domain'];
        } elseif (!$this->auth->admin($user)) {
            $filter .= ' AND d.is_hide = 0 AND EXISTS (SELECT 1 FROM permission p WHERE p.uid = ? AND p.domain = d.name)';
            $params[] = $user['id'];
        }
        $total = $this->db->one('SELECT count(*) AS n FROM domain d' . $filter, $params)['n'];
        $rows = $this->db->all('SELECT d.*, a.type AS dnstype, a.name AS accountname
            FROM domain d JOIN account a ON a.id = d.aid' . $filter .
            ' ORDER BY CASE WHEN d.sort_order > 0 THEN 0 ELSE 1 END, d.sort_order ASC, d.name ASC, d.id ASC LIMIT ? OFFSET ?', [...$params, $limit, $offset]);
        return ['total' => $total, 'rows' => $rows];
    }

    public function saveZoneOrder(array $ids): void
    {
        $this->ensureSortColumn();
        $ordered = [];
        $seen = [];
        foreach ($ids as $raw) {
            if (is_int($raw)) {
                $id = $raw;
            } elseif (is_string($raw) && preg_match('/^[1-9][0-9]*$/D', $raw)) {
                $id = (int) $raw;
            } else {
                throw new Problem('域名排序参数无效。');
            }
            if ($id <= 0) throw new Problem('域名排序参数无效。');
            if (!isset($seen[$id])) {
                $seen[$id] = true;
                $ordered[] = $id;
            }
        }
        if (!$ordered) throw new Problem('请提供有效的域名排序列表。');
        $this->db->pdo->beginTransaction();
        try {
            $existing = array_map('intval', array_column(
                $this->db->all('SELECT id FROM domain ORDER BY CASE WHEN sort_order > 0 THEN 0 ELSE 1 END, sort_order ASC, name ASC, id ASC'),
                'id'
            ));
            $existingSet = array_flip($existing);
            $final = [];
            foreach ($ordered as $id) {
                if (isset($existingSet[$id])) $final[] = $id;
            }
            foreach ($existing as $id) {
                if (!isset($seen[$id])) $final[] = $id;
            }
            $stmt = $this->db->pdo->prepare('UPDATE domain SET sort_order = ? WHERE id = ?');
            foreach ($final as $index => $id) {
                $stmt->execute([$index + 1, $id]);
            }
            $this->db->pdo->commit();
        } catch (\Throwable $e) {
            $this->db->pdo->rollBack();
            throw $e;
        }
    }

    public function resetZoneOrder(): void
    {
        $this->ensureSortColumn();
        $this->db->run('UPDATE domain SET sort_order = 0');
    }

    public function zone(array $user, int $id): array
    {
        $zone = $this->db->one('SELECT d.*, a.type, a.config, a.name AS accountname
            FROM domain d JOIN account a ON a.id = d.aid WHERE d.id = ?', [$id]);
        if (!$zone || (isset($user['only_domain']) ? $id !== $user['only_domain'] : !$this->auth->allowed($user, $zone['name']))) {
            throw new Problem('域名不存在或没有访问权限。', 404);
        }
        return $zone;
    }

    public function available(array $account, string $keyword, int $page): array
    {
        $dns = $this->model($account);
        $result = $dns->getDomainList($keyword ?: null, $page, self::PAGE_SIZE);
        if ($result === false) $this->reject($dns, '读取远程域名失败', $account);
        if (count($result['list']) > self::PAGE_SIZE) {
            $result['list'] = array_slice($result['list'], ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);
        }
        return $result;
    }

    public function attach(array $account, string $name, string $remoteId, int $count = 0, bool $create = false): void
    {
        $name = self::domainName($name);
        if ($this->db->one('SELECT id FROM domain WHERE aid = ? AND name = ?', [$account['id'], $name])) {
            throw new Problem('此 DNS 账户已添加该域名。', 409);
        }
        if ($create) {
            if (empty(DnsHelper::getList()[$account['type']]['add'])) throw new Problem('此平台不支持创建区域。');
            $dns = $this->model($account);
            $result = $dns->addDomain($name);
            if (!$result) $this->reject($dns, '创建远程域名失败', $account);
            $remoteId = (string) $result['id'];
            $name = self::domainName($result['name']);
        } elseif (!preg_match('~^(?:/hostedzone/)?[ A-Za-z0-9_.:@\p{L}\p{N}-]{1,255}$~uD', $remoteId)) {
            throw new Problem('请输入有效的厂商区域 ID。');
        }
        $this->ensureSortColumn();
        $maxOrder = (int) ($this->db->one('SELECT COALESCE(MAX(sort_order), 0) AS m FROM domain')['m'] ?? 0);
        $sortOrder = $maxOrder > 0 ? $maxOrder + 1 : 0;
        $this->db->run('INSERT INTO domain(aid, name, thirdid, addtime, recordcount, sort_order) VALUES(?, ?, ?, ?, ?, ?)',
            [$account['id'], $name, $remoteId, date('Y-m-d H:i:s'), $count, $sortOrder]);
    }

    public static function domainName(string $name): string
    {
        $ascii = idn_to_ascii(rtrim(trim($name), '.'), IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        if (!$ascii || !filter_var($ascii, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new Problem('请输入有效的域名。');
        }
        return strtolower($ascii);
    }

    public static function zoneName(string $name): ?string
    {
        $name = trim($name, ' ');
        if ($name === '.') return '.';
        $name = rtrim($name, '.');

        // ASCII labels are already in DNS form; only internationalized names need ICU.
        if (preg_match('/[\x80-\xff]/', $name)) {
            $name = idn_to_ascii($name, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($name === false) return null;
            $name = rtrim($name, '.');
        }
        if (strlen($name) > 253) return null;
        $name = strtolower($name);
        $labels = explode('.', str_starts_with($name, '*.') ? substr($name, 2) : $name);
        foreach ($labels as $label) {
            $length = strlen($label);
            if ($length === 0 || $length > 63 || strspn($label, 'abcdefghijklmnopqrstuvwxyz0123456789_-') !== $length) {
                return null;
            }
        }
        return $name;
    }

    public function model(array $account, ?array $zone = null): DnsInterface
    {
        $type = $account['type'];
        if (!isset(DnsHelper::getList()[$type])) throw new Problem('DNS 厂商不可用。');
        $class = 'app\\lib\\dns\\' . $type;
        $config = json_decode($account['config'], true, flags: JSON_THROW_ON_ERROR);
        $scope = ($zone['aid'] ?? $account['id']) . ':' . ($zone['id'] ?? 'account');
        adapter_scope($this->db, $scope);
        return new $class(array_replace($config, ['domain' => $zone['name'] ?? null, 'domainid' => $zone['thirdid'] ?? null]));
    }

    private static function cacheTtl(): int
    {
        $raw = getenv('DNSMGR_CACHE_TTL');
        if ($raw === false || $raw === '') return 86400;
        $ttl = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 31536000]]);
        return $ttl === false ? 86400 : $ttl;
    }

    public function metadata(array $zone, bool $refresh = false): array
    {
        $model = $this->model($zone, $zone);
        $ttlSeconds = self::cacheTtl();
        $lines = $refresh || $ttlSeconds === 0 ? null : cache('lines');
        if ($lines === null) {
            $lines = $model->getRecordLine();
            if ($lines === false) $this->reject($model, '读取解析线路失败', $zone);
            if ($ttlSeconds > 0) cache('lines', $lines, $ttlSeconds);
        }
        $ttl = $refresh || $ttlSeconds === 0 ? null : cache('minTTL');
        if ($ttl === null) {
            $ttl = (int) $model->getMinTTL();
            if ($ttlSeconds > 0) cache('minTTL', $ttl, $ttlSeconds);
        }
        return [$lines, $ttl];
    }

    public function records(array $zone, array $input, int $offset, int $size, bool $api = false): array
    {
        $spec = DnsHelper::getList()[$zone['type']];
        $dns = $this->model($zone, $zone);
        $sort = textValue($input, 'sortName');
        $descending = strtolower(textValue($input, 'sortOrder')) === 'desc';
        $nativeSort = $api ? ['Name', 'Type', 'LineName', 'Value', 'UpdateTime'] : match ($zone['type']) {
            'dnspod' => ['Name', 'Type', 'Value', 'TTL'],
            'huawei' => ['Name', 'Type'],
            'cloudflare', 'tencenteo' => ['Name', 'Type', 'Value'],
            default => [],
        };
        $localSort = !$api && in_array($sort, ['Name', 'Type', 'Value', 'TTL', 'Status'], true)
            && ($spec['page'] || !in_array($sort, $nativeSort, true));
        $args = [$localSort ? 1 : intdiv($offset, max(1, $size)) + 1, $size];
        foreach (['keyword', 'subdomain', 'value', 'type', 'line', 'status'] as $key) {
            $value = textValue($input, $key);
            $args[] = $key === 'line' && array_key_exists('line', $input) ? $value : ($value === '' ? null : $value);
        }
        if ($spec['sort']) {
            $args[] = !$localSort && in_array($sort, $nativeSort, true) ? $sort : null;
            $args[] = $descending ? 'desc' : 'asc';
        }
        $result = $dns->getDomainRecords(...$args);
        if ($result === false) $this->reject($dns, '读取解析记录失败', $zone);
        if (!array_filter(array_slice($args, 2, 6), static fn ($v) => $v !== null) && $zone['recordcount'] != $result['total']) {
            $this->db->run('UPDATE domain SET recordcount = ? WHERE id = ?', [$result['total'], $zone['id']]);
        }
        $lines = cache('lines') ?? [];
        $rows = $result['list'];
        if ($localSort && !$spec['page']) {
            // An explicit sort must apply across pages, including when the provider cannot sort that field.
            $last = min(10, (int) ceil($result['total'] / $size));
            for ($page = 2; $page <= $last; $page++) {
                $args[0] = $page;
                $part = $dns->getDomainRecords(...$args);
                if ($part === false) $this->reject($dns, '读取解析记录失败', $zone);
                if (!$part['list']) break;
                array_push($rows, ...$part['list']);
            }
        }
        if ($localSort) {
            usort($rows, static function (array $a, array $b) use ($sort, $descending): int {
                $left = $a[$sort] ?? '';
                $right = $b[$sort] ?? '';
                $compare = $sort === 'TTL' || $sort === 'Status'
                    ? (int) $left <=> (int) $right
                    : strnatcasecmp(self::valueText($left), self::valueText($right));
                return $descending ? -$compare : $compare;
            });
        }
        foreach ($rows as &$row) {
            $row['LineName'] ??= $lines[$row['Line'] ?? '']['name'] ?? ($row['Line'] ?? '');
        }
        unset($row);
        if ($spec['page'] || $localSort) {
            if ($api) return $rows;
            $result['total'] = count($rows);
            $rows = array_slice($rows, $offset, $size);
        }
        return ['total' => $result['total'], 'rows' => $rows];
    }

    public function record(array $zone, string $id, ?DnsInterface $dns = null): array
    {
        if (!DnsHelper::isSafeRecordId($id)) throw new Problem('解析记录 ID 无效。');
        $dns ??= $this->model($zone, $zone);
        $row = $dns->getDomainRecordInfo($id);
        $storedZone = self::zoneName($zone['name']);
        if ($row && $storedZone !== null && is_string($row['Domain'] ?? null) &&
            self::zoneName($row['Domain']) === $storedZone) {
            return $row;
        }
        // 一些适配器通过列表实现记录定位；按当前区域校验归属。
        $localPage = DnsHelper::getList()[$zone['type']]['page'];
        for ($page = 1; ; $page++) {
            $data = $dns->getDomainRecords($page, self::PAGE_SIZE);
            if ($data === false) $this->reject($dns, '校验记录失败', $zone);
            foreach ($data['list'] as $candidate) {
                if ($zone['type'] === 'qingcloud' && $candidate['Type'] === null) {
                    $host = $dns->getSubDomainRecords($candidate['Name']);
                    if ($host !== false) foreach ($host['list'] as $record) {
                        if ((string) $record['RecordId'] === $id) return $record;
                    }
                } elseif ((string) $candidate['RecordId'] === $id) return $candidate;
            }
            if ($localPage || $page * self::PAGE_SIZE >= $data['total'] || !$data['list']) break;
        }
        throw new Problem('当前域名没有这条解析记录。', 404);
    }

    public static function editorTypes(string $provider, ?string $existing = null): array
    {
        $types = ['A','AAAA','CNAME','MX','TXT','NS','SRV','CAA','PTR','HTTPS','SVCB','SOA','DS','TLSA','NAPTR','SSHFP','URI','DNAME'];
        if (DnsHelper::supportsRecordType($provider, 'ALIAS')) $types[] = 'ALIAS';
        if ($existing !== null && !in_array($existing, $types, true)) $types[] = $existing;
        return $types;
    }

    public function mutate(array $user, array $zone, string $action, array $input, bool $editor = false): mixed
    {
        $dns = $this->model($zone, $zone);
        $spec = DnsHelper::getList()[$zone['type']];
        $id = textValue($input, 'recordid');
        $old = $action === 'add' ? null : $this->record($zone, $id, $dns);
        $detail = $old ? $old['Name'] . ' [' . $old['Type'] . '] ' . self::valueText($old['Value']) : '';
        $ok = false;
        switch ($action) {
            case 'add':
            case 'update':
                $name = textValue($input, 'name');
                $type = strtoupper(textValue($input, 'type'));
                $value = textValue($input, 'value');
                if ($editor && !in_array($type, self::editorTypes($zone['type'], $old['Type'] ?? null), true)) {
                    throw new Problem('请从下拉框选择记录类型。');
                }
                if (!preg_match('/^(?:@|(?:[\p{L}\p{N}\p{M}_-]+|\*)(?:\.[\p{L}\p{N}\p{M}_-]+)*\.?)$/uD', $name)
                    || strlen($name) > 253 || !preg_match('/^[A-Z][A-Z0-9]{0,15}$/D', $type)
                    || $value === '' || strlen($value) > 16384
                    || ($type === 'ALIAS' && !DnsHelper::supportsRecordType($zone['type'], $type))) {
                    throw new Problem('请检查主机记录、类型和记录值，确认厂商支持所选类型。');
                }
                if (($type === 'A' && !filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
                    || ($type === 'AAAA' && !filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6))) {
                    // 支持返回 RRset 的平台用换行分隔多值。
                    foreach (preg_split('/[\r\n,]+/', $value) as $address) {
                        if (!filter_var(trim($address), FILTER_VALIDATE_IP, $type === 'A' ? FILTER_FLAG_IPV4 : FILTER_FLAG_IPV6)) {
                            throw new Problem('记录值与所选的 IP 地址类型不符。');
                        }
                    }
                }
                $line = textValue($input, 'line', DnsHelper::$line_name[$zone['type']]['DEF'] ?? 'default');
                $ttl = intValue($input, 'ttl', 600, 1, 2147483647);
                $mx = intValue($input, 'mx', 1, 0, 65535);
                $weight = intValue($input, 'weight', 0, 0, 2147483647);
                $remark = $spec['remark'] === 2 ? textValue($input, 'remark') : null;
                $detail = "$name [$type] $value · $line · TTL $ttl";
                if ($old && $zone['type'] === 'cloudflare' && (string) ($old['Status'] ?? '1') === '0' && !str_ends_with($name, '_pause')) {
                    $name = ($name === '@' ? '__root__' : $name) . '_pause';
                }
                if ($zone['type'] === 'qingcloud') {
                    $mode = textValue($input, 'mode', (string) ($old['Mode'] ?? 1));
                    if (!in_array($mode, ['1', '2', '3'], true)) throw new Problem('无效的解析模式。');
                    $dns->recordMode = $mode;
                }
                $args = [$name, $type, $value, $line, $ttl, $mx, $weight, $remark];
                $ok = $action === 'add' ? $dns->addDomainRecord(...$args) : $dns->updateDomainRecord($id, ...$args);
                break;
            case 'delete':
                $ok = $dns->deleteDomainRecord($id);
                break;
            case 'status':
                if (!$spec['status']) throw new Problem('此厂商暂不支持暂停解析。');
                $status = textValue($input, 'status');
                if (!in_array($status, ['0', '1'], true)) throw new Problem('请选择启用或暂停。');
                $ok = (string) ($old['Status'] ?? '') === $status || $dns->setDomainRecordStatus($id, $status);
                $detail .= $status === '1' ? ' · 启用' : ' · 暂停';
                break;
            case 'remark':
                if ($spec['remark'] !== 1) throw new Problem('此厂商不支持单独修改备注；请检查编辑表单。');
                $ok = $dns->updateDomainRecordRemark($id, textValue($input, 'remark') ?: null);
                break;
            default:
                throw new Problem('操作不受支持。', 404);
        }
        if (!$ok) $this->reject($dns, '解析操作失败', $zone);
        if ($action === 'add') {
            $this->db->run('UPDATE domain SET recordcount = recordcount + 1 WHERE id = ?', [$zone['id']]);
        } elseif ($action === 'delete') {
            $this->db->run('UPDATE domain SET recordcount = MAX(0, recordcount - 1) WHERE id = ?', [$zone['id']]);
        }
        $actions = ['add' => '添加解析', 'update' => '修改解析', 'delete' => '删除解析', 'status' => '切换状态', 'remark' => '修改备注'];
        $this->db->audit((int) $user['id'], $actions[$action], $zone['name'], $detail);
        return $ok;
    }

    public function savedRecord(array $zone, string $action, array $input, mixed $result): ?array
    {
        $dns = $this->model($zone, $zone);
        $previous = textValue($input, 'recordid');
        if ($action === 'remark' || $action === 'status') {
            return $this->withLineName($this->record($zone, $previous, $dns));
        }

        $name = textValue($input, 'name');
        $type = strtoupper(textValue($input, 'type'));
        $value = textValue($input, 'value');
        $mx = intValue($input, 'mx', 1, 0, 65535);
        $host = self::hostKey($name, $zone['name']);
        $wanted = self::valueKey($value, $type);
        $matches = static function (array $row) use ($zone, $host, $type, $wanted, $mx): bool {
            return isset($row['Name'], $row['Type'], $row['Value'])
                && strtoupper((string) $row['Type']) === $type
                && self::hostKey($row['Name'], $zone['name']) === $host
                && self::valueKey($row['Value'], $type) === $wanted
                && ($type !== 'MX' || !isset($row['MX']) || (int) $row['MX'] === $mx);
        };

        $ids = array_unique(array_filter([$result, $previous],
            static fn ($id) => (is_string($id) || is_int($id)) && DnsHelper::isSafeRecordId($id)));
        foreach ($ids as $id) {
            $row = $dns->getDomainRecordInfo((string) $id);
            if ($row && isset($row['Domain']) && self::zoneName($row['Domain']) === self::zoneName($zone['name']) && $matches($row)) {
                return $this->withLineName($row);
            }
        }

        // Some providers return only success or derive record IDs from the value.
        $rows = [];
        $localPage = DnsHelper::getList()[$zone['type']]['page'];
        for ($page = 1; ; $page++) {
            $result = $dns->getSubDomainRecords($host, $page, self::PAGE_SIZE, $type);
            if ($result === false) break;
            foreach ($result['list'] as $row) {
                $id = $row['RecordId'] ?? null;
                if (!DnsHelper::isSafeRecordId($id) || !$matches($row)) continue;
                if (in_array((string) $id, array_map('strval', $ids), true)) return $this->withLineName($row);
                $rows[(string) $id] = $row;
            }
            if ($localPage || $page * self::PAGE_SIZE >= $result['total'] || !$result['list']) break;
        }
        if (count($rows) > 1 && ($line = textValue($input, 'line')) !== '') {
            $rows = array_filter($rows, static fn ($row) => (string) ($row['Line'] ?? '') === $line);
        }
        return count($rows) === 1 ? $this->withLineName(reset($rows)) : null;
    }

    private function withLineName(array $row): array
    {
        $line = $row['Line'] ?? '';
        $row['LineName'] ??= (cache('lines') ?? [])[$line]['name'] ?? $line;
        return $row;
    }

    private static function hostKey(string $name, string $domain): string
    {
        $name = mb_strtolower(rtrim($name, '.'));
        $zone = mb_strtolower(rtrim($domain, '.'));
        if ($name === $zone || $name === '@') return '@';
        return $zone !== '' && str_ends_with($name, '.' . $zone)
            ? substr($name, 0, -strlen($zone) - 1)
            : $name;
    }

    private static function valueKey(mixed $value, string $type): array
    {
        $value = self::valueText($value);
        $values = in_array($type, ['A', 'AAAA'], true) ? preg_split('/[\r\n,]+/', $value) : [$value];
        foreach ($values as &$entry) {
            $entry = trim($entry);
            if (in_array($type, ['CNAME','MX','NS','PTR','ALIAS','DNAME'], true)) $entry = strtolower(rtrim($entry, '.'));
            if ($type === 'TXT' && str_starts_with($entry, '"') && str_ends_with($entry, '"')) $entry = substr($entry, 1, -1);
            if (in_array($type, ['A','AAAA'], true) && ($binary = inet_pton($entry)) !== false) $entry = inet_ntop($binary);
        }
        unset($entry);
        sort($values, SORT_STRING);
        return $values;
    }

    public static function valueText(mixed $value): string
    {
        return is_array($value) ? implode(PHP_EOL, $value) : (string) $value;
    }

    private function reject(DnsInterface $dns, string $label, array $account): never
    {
        $reason = (string) $dns->getError();
        foreach (json_decode($account['config'], true, flags: JSON_THROW_ON_ERROR) as $key => $value) {
            if (self::secretField($key) && is_scalar($value) && $value !== '') {
                $reason = str_replace([(string) $value, rawurlencode((string) $value)], '[已隐藏]', $reason);
            }
        }
        throw new Problem($label . ($reason === '' ? '。请检查凭据、权限和网络。' : '：' . mb_substr($reason, 0, 240)), 502);
    }
}
