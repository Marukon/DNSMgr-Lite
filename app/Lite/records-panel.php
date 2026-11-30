<?php
declare(strict_types=1);

use app\lib\DnsHelper;
use app\Lite\Problem;
use function app\Lite\{batch, go, href, textValue};

$zone = $dns->zone($user, $id);
$provider = $providers[$zone['type']];
$return = href('/records', ['id' => $id]);
if ($route === '/record/batch') {
    if (!$post) go($return);
    $action = textValue($data, 'action');
    $ids = $data['records'] ?? [];
    if (!is_array($ids) || !array_is_list($ids) || !$ids || count($ids) > 100) throw new Problem('请先勾选 1–100 条解析记录。');
    foreach ($ids as $rid) {
        if (!DnsHelper::isSafeRecordId($rid)) throw new Problem('包含无效的解析记录 ID。');
    }
    if ($action === 'delete' && !isset($data['confirm'])) {
        $target = href('/record/batch', ['id' => $id]);
        $view('confirm', '删除解析记录', [
            'message' => '将从 ' . $zone['name'] . ' 的 DNS 厂商删除所选 ' . count($ids) . ' 条记录。',
            'confirm' => '删除记录', 'back' => $return, 'target' => $target,
            'fields' => ['action' => 'delete', 'confirm' => '1', 'records[]' => $ids]
        ]);
        return;
    }
    $result = batch($dns, $user, $zone, $ids, $action, $data);
    if ($result['failed']) {
        $view('batch-result', '批量操作结果', ['result' => $result, 'back' => $return]);
        return;
    }
    go($return, $result['message']);
}

[$lines, $minTTL] = $dns->metadata($zone);
if ($route === '/record/edit') {
    $rid = textValue($_GET, 'rid');
    $editing = $rid !== '';
    $error = null;
    if ($post) {
        try {
            $op = textValue($data, 'intent', 'save');
            if ($op === 'remark' && !$editing) throw new Problem('请先保存记录。');
            $dns->mutate($user, $zone, $op === 'remark' ? 'remark' : ($editing ? 'update' : 'add'), ['recordid' => $rid] + $data);
            go($return, '解析记录已保存。');
        } catch (Problem $e) {
            http_response_code($e->status);
            $error = $e->getMessage();
        }
    }
    $old = $editing ? $dns->record($zone, $rid) : [];
    $view('record-edit', $editing ? '编辑解析记录' : '添加解析记录',
        compact('zone', 'provider', 'lines', 'minTTL', 'old', 'rid', 'error', 'id', 'editing', 'data'));
    return;
}
$filters = [];
foreach (['keyword', 'subdomain', 'type', 'line', 'status'] as $key) {
    $value = textValue($_GET, $key);
    if ($value !== '') $filters[$key] = $value;
}
$result = $dns->records($zone, $filters, ($page - 1) * $size, $size);
$view('records', '解析记录', compact('zone', 'provider', 'lines', 'filters', 'result', 'page', 'size', 'id', 'admin'));
