<?php use function app\Lite\{csrfField, e, href}; ?>
<?php
$verb = ['open' => '启用', 'pause' => '暂停', 'delete' => '删除'][$task];
$action = href('/record/edit', ['id' => $id, 'rid' => $rid] + ($dialog ? ['dialog' => 1] : ['task' => $task]));
?>
<form class="form" aria-label="<?= e($verb) ?>解析记录" method="post" action="<?= e($action) ?>">
    <?= csrfField() ?><input type="hidden" name="intent" value="<?= e($task) ?>">
    <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
    <p>将在 DNS 厂商处<?= e($verb) ?> <strong class="mono"><?= e($old['Name']) ?></strong> 的 <?= e($old['Type']) ?> 记录。</p>
    <div class="actions">
        <?php if ($dialog): ?><button type="button" class="secondary" data-dialog-close autofocus>取消</button>
        <?php else: ?><a class="button secondary" href="<?= e(href('/records', ['id' => $id])) ?>">取消</a><?php endif ?>
        <button <?= $task === 'delete' ? 'class="danger"' : '' ?>>确认<?= e($verb) ?></button>
    </div>
</form>
