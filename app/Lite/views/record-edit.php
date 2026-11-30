<?php use function app\Lite\{e, href}; ?>
<a class="breadcrumb" href="<?= e(href('/records', ['id' => $id])) ?>">← <?= e($zone['name']) ?> 的解析记录</a>
<div class="page-head"><div><p class="eyebrow"><?= e($provider['name']) ?></p><h1><?= e($title) ?></h1><p>保存后会立即提交给 DNS 厂商。</p></div></div>
<?php if (isset($task)): ?>
    <div class="measure panel"><?php require __DIR__ . '/record-task.php'; ?></div>
<?php else: require __DIR__ . '/record-fields.php'; endif ?>
