<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="page-head"><div><h1><?= e($title) ?></h1></div></div>
<section class="panel form measure"><p class="error" role="alert"><?= e($message) ?></p>
    <a href="<?= e(href(empty($user) ? '/login' : '/')) ?>"><?= empty($user) ? '返回登录' : '返回域名列表' ?> →</a>
</section>
