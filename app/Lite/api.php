<?php
declare(strict_types=1);

use app\lib\DnsHelper;
use app\Lite\Problem;
use function app\Lite\{absoluteUrl, intValue, reply, textValue};

$input = $_POST;
$user = $auth->apiUser($input);
if ($route === '/api/domain') {
    reply($dns->zones($user, textValue($input, 'kw'), intValue($input, 'offset', 0, 0, PHP_INT_MAX),
        max(1, intValue($input, 'limit', 10, 0, 1000))));
}
if (preg_match('~^/api/domain/([1-9][0-9]*)$~D', $route, $m)) {
    $zone = $dns->zone($user, (int) $m[1]);
    [$lines, $ttl] = $dns->metadata($zone);
    $type = $zone['type'];
    $zone['config'] = DnsHelper::getList()[$type] + ['type' => $type, 'alias' => DnsHelper::supportsRecordType($type, 'ALIAS')];
    $zone['recordLine'] = [];
    foreach ($lines as $key => $item) {
        $zone['recordLine'][] = ['id' => (string) $key, 'name' => $item['name'], 'parent' => $item['parent'] ?? null];
    }
    $zone['minTTL'] = max(1, $ttl);
    if (textValue($input, 'loginurl') === '1') {
        absoluteUrl('');
        $zone['loginurl'] = absoluteUrl($auth->link($user, $zone));
    }
    reply(['code' => 0, 'data' => $zone]);
}
if (preg_match('~^/api/record/(data|add|update|delete|status|remark|batch)/([1-9][0-9]*)$~D', $route, $m)) {
    $zone = $dns->zone($user, (int) $m[2]);
    $action = $m[1];
    if ($action === 'data') {
        $dns->metadata($zone);
        reply($dns->records($zone, $input, intValue($input, 'offset', 0, 0, PHP_INT_MAX),
            intValue($input, 'limit', 10, 0, 1000), true));
    }
    if ($action === 'batch') {
        try {
            $list = json_decode(textValue($input, 'recordinfo'), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new Problem('记录列表格式无效。');
        }
        if (!is_array($list) || !$list || !array_is_list($list) || count($list) > 100) throw new Problem('每次请提交 1–100 条记录。');
        $ids = [];
        foreach ($list as $item) {
            if (!is_array($item) || !DnsHelper::isSafeRecordId($item['RecordId'] ?? null)) throw new Problem('记录列表包含无效 ID。');
            $ids[] = (string) $item['RecordId'];
        }
        $result = app\Lite\batch($dns, $user, $zone, $ids, textValue($input, 'action'), $input);
        reply(['code' => $result['success'] ? 0 : -1, 'msg' => $result['message'], 'data' => $result]);
    }
    $dns->mutate($user, $zone, $action, $input);
    reply(['code' => 0, 'msg' => '解析操作已完成。']);
}
throw new Problem('接口不存在。', 404);
