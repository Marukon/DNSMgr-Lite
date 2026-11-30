<?php
declare(strict_types=1);

namespace app\Lite;

function batch(Dns $dns, array $user, array $zone, array $ids, string $action, array $input = []): array
{
    $operations = ['open' => 'status', 'pause' => 'status', 'delete' => 'delete', 'remark' => 'remark'];
    if (!isset($operations[$action])) throw new Problem('该批量操作不可用。');
    $values = ['status' => $action === 'open' ? '1' : '0', 'remark' => textValue($input, 'remark')];
    $success = 0;
    $failed = [];
    foreach (array_unique($ids) as $id) {
        try {
            $dns->mutate($user, $zone, $operations[$action], ['recordid' => $id] + $values);
            $success++;
        } catch (Problem $e) {
            $failed[] = ['id' => $id, 'message' => $e->getMessage()];
        }
    }
    return ['success' => $success, 'failed' => $failed, 'message' => "已完成 $success 条，失败 " . count($failed) . ' 条。'];
}
