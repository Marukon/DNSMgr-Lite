<?php
declare(strict_types=1);

namespace app\Lite;

use app\lib\DnsHelper;
use PDO;

final class LegacyImport
{
    public static function mysql(LegacySettings $settings, ?string $target = null): array
    {
        foreach (['pdo_mysql', 'pdo_sqlite', 'intl'] as $ext) {
            if (!extension_loaded($ext)) throw new Problem('请启用 PHP 扩展：' . $ext);
        }
        $source = new PDO($settings->dsn, $settings->username, $settings->password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 10,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
        ]);
        $source->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $source->beginTransaction();
        try {
            return self::run(Store::open(true, $target), $source, $settings->prefix, true);
        } finally {
            $source->rollBack();
        }
    }

    public static function run(Store $db, PDO $source, string $prefix, bool $initialize = false): array
    {
        if (!preg_match('/^[A-Za-z0-9_]{0,40}$/D', $prefix)) throw new Problem('旧库表前缀无效。');
        $columns = [
            'user' => ['id','username','password','level','status','is_api','apikey','totp_open','totp_secret'],
            'account' => ['id','type','name','config','remark','addtime'],
            'domain' => ['id','aid','name','thirdid','addtime','is_hide','is_sso','recordcount','remark','regtime','expiretime'],
            'permission' => ['uid','domain'],
            'log' => ['id','uid','action','domain','data','addtime'],
        ];
        $db->pdo->beginTransaction();
        try {
            if ($initialize) {
                $existing = $db->all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\'");
                $known = [...array_keys($columns), 'setting', 'cache', 'login_attempt', 'login_link'];
                if (array_diff(array_column($existing, 'name'), $known)) {
                    throw new Problem('目标文件含有其他应用的数据表，请选择一个新的 SQLite 文件。');
                }
                $db->pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
                if ($db->one('SELECT 1 FROM setting LIMIT 1')) throw new Problem('请使用空的 Lite 数据库导入。');
            }
            $counts = [];
            $skippedPermissions = 0;
            foreach ($columns as $table => $names) {
                if ($db->one("SELECT 1 FROM $table LIMIT 1")) throw new Problem('请使用空的 Lite 数据库导入。');
                $fields = implode(',', $names);
                $marks = implode(',', array_fill(0, count($names), '?'));
                $insert = $db->pdo->prepare("INSERT INTO $table ($fields) VALUES ($marks)");
                $from = $source->query("SELECT $fields FROM `$prefix$table`");
                $counts[$table] = 0;
                while (($row = $from->fetch(PDO::FETCH_NUM)) !== false) {
                    if ($table === 'account') {
                        if (!isset(DnsHelper::getList()[$row[1]])) throw new Problem('旧库包含未知 DNS 厂商：' . $row[1]);
                        if (!is_array(json_decode($row[3] ?? '', true))) throw new Problem('旧库的 DNS 账户配置无效，ID：' . $row[0]);
                        $row[5] ??= date('Y-m-d H:i:s');
                    } elseif ($table === 'domain') {
                        $name = Dns::zoneName($row[2]);
                        if ($name === null) {
                            $sourceTable = $prefix . 'domain';
                            if ($source->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                                // Release the streaming result before querying the selected database.
                                $from->closeCursor();
                                $database = $source->query('SELECT DATABASE()')->fetchColumn();
                                if (is_string($database) && $database !== '') $sourceTable = $database . '.' . $sourceTable;
                            }
                            throw new Problem('旧库 ' . $sourceTable . ' 的域名记录 ID ' . (int) $row[0]
                                . ' 含有无法识别的区域名（读取到 ' . strlen($row[2]) . ' 个字节）。');
                        }
                        $row[2] = $name;
                        $row[3] ??= $row[2];
                        $row[4] ??= date('Y-m-d H:i:s');
                    } elseif ($table === 'permission') {
                        $name = Dns::zoneName($row[1]);
                        if ($name === null || !$db->one('SELECT 1 FROM domain WHERE name = ?', [$name])) {
                            $skippedPermissions++;
                            continue;
                        }
                        $row[1] = $name;
                        if ($db->one('SELECT 1 FROM permission WHERE uid = ? AND domain = ?', $row)) continue;
                    } elseif ($table === 'user') {
                        // 旧库管理员级别保留；其他用户按原域名授权。
                        $row[3] = (int) $row[3] === 2 ? 2 : 1;
                    }
                    $insert->execute($row);
                    $counts[$table]++;
                }
            }
            if (!$db->one('SELECT 1 FROM user WHERE level = 2 AND status = 1')) {
                throw new Problem('旧库需要至少一个可登录的管理员。');
            }
            if ($initialize) self::migrateProxy($db, $source, $prefix);
            $db->pdo->commit();
            if ($skippedPermissions) $counts['skipped_permissions'] = $skippedPermissions;
            return $counts;
        } catch (\Throwable $e) {
            $db->pdo->rollBack();
            throw $e;
        }
    }

    private static function migrateProxy(Store $db, PDO $source, string $prefix): void
    {
        $from = $source->query("SELECT `key`, `value` FROM `{$prefix}config`
            WHERE `key` IN ('proxy_server', 'proxy_port', 'proxy_type', 'proxy_user', 'proxy_pwd')");
        $proxy = $from->fetchAll(PDO::FETCH_KEY_PAIR);
        $host = $proxy['proxy_server'] ?? '';
        $port = filter_var($proxy['proxy_port'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if (!$host || !$port) return;
        $scheme = match ($proxy['proxy_type'] ?? '') {
            'https' => 'https',
            'sock4' => 'socks4',
            'sock5' => 'socks5',
            'sock5h' => 'socks5h',
            default => 'http',
        };
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) $host = '[' . $host . ']';
        if (!preg_match('/^(?:[a-zA-Z0-9._-]+|\\[[0-9a-fA-F:]+\\])$/D', $host)) {
            throw new Problem('旧库的代理地址格式无效，请检查旧版代理设置。');
        }
        $credentials = '';
        if (!empty($proxy['proxy_user']) || !empty($proxy['proxy_pwd'])) {
            $credentials = rawurlencode($proxy['proxy_user'] ?? '') . ':' . rawurlencode($proxy['proxy_pwd'] ?? '') . '@';
        }
        $db->run("INSERT INTO setting VALUES ('provider_proxy', ?)", ["$scheme://$credentials$host:$port"]);
    }
}
