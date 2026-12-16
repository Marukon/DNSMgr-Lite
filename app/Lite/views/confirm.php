<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="compact-head"><div class="compact-head-main"><h1 class="compact-title"><?= e($title) ?></h1></div></div>
<form class="panel form measure" action="<?= e($target) ?>" method="post">
    <?= csrfField() ?><p><?= e($message) ?></p>
    <?php foreach ($fields ?? [] as $name => $list): foreach ((array) $list as $value): ?>
        <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
    <?php endforeach; endforeach ?>
    <div class="actions"><a class="button secondary" href="<?= e($back) ?>">取消</a><button class="danger"><?= e($confirm) ?></button></div>
</form>
