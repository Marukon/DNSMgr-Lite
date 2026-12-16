<?php use function app\Lite\{e, href}; ?>
<div class="compact-head">
    <div class="compact-head-main">
        <a class="breadcrumb" href="<?= e(href('/records', ['id' => $id])) ?>">← <?= e($zone['name']) ?> 的解析记录</a>
        <h1 class="compact-title"><?= e($title) ?></h1>
        <span class="tag"><?= e($provider['name']) ?></span>
    </div>
</div>
<?php if (isset($task)): ?>
    <div class="measure panel"><?php require __DIR__ . '/record-task.php'; ?></div>
<?php else: require __DIR__ . '/record-fields.php'; endif ?>
