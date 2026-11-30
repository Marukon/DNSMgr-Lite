<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="page-head"><div><p class="eyebrow">SECURITY</p><h1>个人设置</h1><p>当前账户：<?= e($user['username']) ?></p></div></div>
<div class="split">
<div class="stack">
<form action="<?= e(href('/profile')) ?>" method="post" class="panel form" aria-labelledby="pw-title">
    <?= csrfField() ?><h2 id="pw-title">修改密码</h2>
    <label>当前密码<input name="current" type="password" required autocomplete="current-password"></label>
    <label>新密码<input name="password" type="password" required autocomplete="new-password" minlength="12"></label>
    <?php if ($user['totp_open']): ?><label>动态口令<input name="otp" inputmode="numeric" pattern="[0-9]{6}" required autocomplete="one-time-code"></label><?php endif ?>
    <button name="operation" value="password">修改密码</button>
</form>
<form action="<?= e(href('/profile')) ?>" method="post" class="panel form" aria-labelledby="otp-title">
    <?= csrfField() ?><h2 id="otp-title">动态口令 <span class="tag"><?= $user['totp_open'] ? '已启用' : '未启用' ?></span></h2>
    <?php if ($setup): ?><p class="hint">在验证器中添加基于时间的账户，输入下方密钥，然后填写 6 位动态口令。</p><code class="token"><?= e($setup) ?></code><?php endif ?>
    <label>当前密码<input name="current" type="password" required autocomplete="current-password"></label>
    <?php if ($user['totp_open'] || $setup): ?><label>动态口令<input name="otp" inputmode="numeric" pattern="[0-9]{6}" required autocomplete="one-time-code"></label><?php endif ?>
    <?php if ($user['totp_open']): ?><button class="danger" name="operation" value="totp-disable">关闭动态口令</button>
    <?php elseif ($setup): ?><button name="operation" value="totp-enable">确认启用</button>
    <?php else: ?><button class="secondary" name="operation" value="totp-start">生成验证器密钥</button><?php endif ?>
</form>
</div>
<aside class="panel form">
    <h2>DNS API</h2><p class="hint">用户 ID：<?= e($user['id']) ?></p>
    <?php if ($user['is_api']): ?><details><summary>查看 API 密钥</summary><code class="token"><?= e($user['apikey']) ?></code></details><?php endif ?>
    <?php if ($user['is_api'] || $admin): ?>
    <form action="<?= e(href('/profile')) ?>" method="post" class="form plain" aria-label="API 密钥设置">
        <?= csrfField() ?><?php if ($user['is_api']): ?><p class="hint">重置或关闭后，原有对接立即失效。</p><?php endif ?>
        <label>当前密码<input name="current" type="password" required autocomplete="current-password"></label>
        <?php if ($user['totp_open']): ?><label>动态口令<input name="otp" inputmode="numeric" pattern="[0-9]{6}" required autocomplete="one-time-code"></label><?php endif ?>
        <div class="actions"><button class="secondary" name="operation" value="rotate-api"><?= $user['is_api'] ? '重置密钥' : '启用 API' ?></button>
            <?php if ($user['is_api']): ?><button class="danger" name="operation" value="disable-api">关闭 API</button><?php endif ?></div>
    </form>
    <?php else: ?><p class="hint">需要 API 权限时，请联系管理员。</p><?php endif ?>
</aside>
</div>
