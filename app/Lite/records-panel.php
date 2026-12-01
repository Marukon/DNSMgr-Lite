<?php
declare(strict_types=1);

use app\lib\DnsHelper;
use app\Lite\Problem;
use function app\Lite\{batch, go, href, reply, textValue};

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
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
        reply($result);
    }
    if ($result['failed']) {
        $view('batch-result', '批量操作结果', ['result' => $result, 'back' => $return]);
        return;
    }
    go($return, $result['message']);
}

if ($route === '/record/edit') {
    $rid = textValue($_GET, 'rid');
    $editing = $rid !== '';
    $dialog = $recordDialog;
    $error = null;
    if ($post) {
        try {
            $op = textValue($data, 'intent', 'save');
            $action = match ($op) {
                'remark' => 'remark',
                'pause', 'open' => 'status',
                'delete' => 'delete',
                'save' => $editing ? 'update' : 'add',
                default => throw new Problem('不支持此记录操作。'),
            };
            if (!$editing && $action !== 'add') throw new Problem('请先保存记录。');
            $input = ['recordid' => $rid] + ($action === 'status' ? ['status' => $op === 'open' ? '1' : '0'] : []) + $data;
            $result = $dns->mutate($user, $zone, $action, $input, true);
            if (!$dialog) go($return, '解析记录已保存。');
            if ($action === 'delete') reply(['removed' => true]);

            try {
                $row = $dns->savedRecord($zone, $action, $input, $result);
            } catch (Throwable $e) {
                // The provider already confirmed the write; a failed readback must not invite resubmission.
                error_log('DNSMgr Lite record readback: ' . get_class($e) . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
                $row = null;
            }
            if (!$row) reply(['row' => null]);
            ob_start();
            require __DIR__ . '/views/record-row.php';
            reply(['row' => ob_get_clean()]);
        } catch (Problem $e) {
            if ($dialog) reply(['error' => $e->getMessage()], $e->status);
            http_response_code($e->status);
            $error = $e->getMessage();
        }
    }
    $old = $editing ? $dns->record($zone, $rid) : [];
    $task = textValue($_GET, 'task');
    $confirm = $editing && in_array($task, ['open', 'pause', 'delete'], true);
    if ($dialog) {
        header('Content-Type: text/html; charset=utf-8');
        if ($confirm) {
            require __DIR__ . '/views/record-task.php';
        } else {
            [$lines, $minTTL] = $dns->metadata($zone);
            require __DIR__ . '/views/record-fields.php';
        }
        return;
    }
    if ($confirm) {
        $view('record-edit', '确认记录操作', compact('task', 'old', 'zone', 'id', 'rid', 'dialog', 'error', 'provider'));
        return;
    }
    [$lines, $minTTL] = $dns->metadata($zone);
    $view('record-edit', $editing ? '编辑解析记录' : '添加解析记录',
        compact('zone', 'provider', 'lines', 'minTTL', 'old', 'rid', 'error', 'id', 'editing', 'data', 'dialog'));
    return;
}
[$lines, $minTTL] = $dns->metadata($zone, isset($_GET['refresh_meta']));
$filters = [];
foreach (['keyword', 'subdomain', 'type', 'line', 'status'] as $key) {
    $value = textValue($_GET, $key);
    if ($value !== '') $filters[$key] = $value;
}
$pageSizes = [10, 15, 25, 50, $zone['type'] === 'jdcloud' ? 99 : 100];
$size = (int) textValue($_GET, 'size', '25');
if (!in_array($size, $pageSizes, true)) $size = 25;
$sortLabels = ['Name' => '主机记录', 'Type' => '类型', 'Value' => '记录值', 'TTL' => 'TTL'];
if ($provider['status']) $sortLabels['Status'] = '状态';
$order = textValue($_GET, 'order');
[$sortName, $sortOrder] = array_pad(explode('.', $order, 2), 2, '');
if (!isset($sortLabels[$sortName]) || !in_array($sortOrder, ['asc', 'desc'], true)) $order = $sortName = $sortOrder = '';
$query = $filters + ['size' => $size, 'order' => $order];

$result = $dns->records($zone, $filters + compact('sortName', 'sortOrder'), ($page - 1) * $size, $size);
$pageCount = max(1, (int) ceil($result['total'] / $size));
if ($page > $pageCount) go(href('/records', ['id' => $id, 'page' => $pageCount] + $query));
$view('records', '解析记录', compact('zone', 'provider', 'lines', 'minTTL', 'filters', 'result', 'page', 'size', 'id', 'admin',
    'pageSizes', 'sortLabels', 'order', 'sortName', 'sortOrder', 'query', 'pageCount'));
