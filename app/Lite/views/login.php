<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="page-head"><div><p class="eyebrow">PERSONAL DNS</p><h1>登录工作台</h1><p>集中管理你的域名和解析记录。</p></div></div>
<form method="post" action="<?= e(href('/login')) ?>" class="panel form" aria-label="账户登录">
    <?= csrfField() ?>
    <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
    <label>用户名<input name="username" required maxlength="64" autocomplete="username" autocapitalize="none" spellcheck="false" value="<?= e(is_string($_POST['username'] ?? null) ? $_POST['username'] : '') ?>"></label>
    <label>密码<input type="password" name="password" required autocomplete="current-password"></label>
    <label>动态口令 <small>仅在已启用时填写</small><input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code"></label>
    <button>登录</button>
</form>
