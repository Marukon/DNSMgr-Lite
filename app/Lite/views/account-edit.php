<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="compact-head">
    <div class="compact-head-main">
        <a class="breadcrumb" href="<?= e(href('/accounts')) ?>">← DNS 账户</a>
        <h1 class="compact-title"><?= e($title) ?></h1>
        <span class="tag"><?= e($provider['name']) ?></span>
    </div>
</div>
<div class="split">
<form class="panel form" method="post" action="<?= e(href('/account/edit', $id ? ['id' => $id] : ['type' => $type])) ?>" aria-labelledby="credentials-title">
    <?= csrfField() ?><h2 id="credentials-title">连接信息</h2>
    <label>账户名称<input name="name" required maxlength="64" value="<?= e($account['name'] ?? '') ?>"></label>
    <?php if ($provider['note']): ?><p class="hint"><?= e($provider['note']) ?></p><?php endif ?>
    <?php foreach ($provider['config'] as $key => $field): ?>
        <?php $secret = app\Lite\Dns::secretField($key);
        $value = $config[$key] ?? $field['value'] ?? '';
        $required = !empty($field['required']) && !($secret && $value !== '') && !($type === 'cloudflare' && $key === 'email'); ?>
        <div class="field"><label for="provider-<?= e($key) ?>"><?= e($field['name']) ?><?= $type === 'cloudflare' && $key === 'email' ? ' <small>使用 API 密钥时填写</small>' : '' ?><?= $secret && $value !== '' ? ' <small>留空保留当前值</small>' : '' ?></label>
        <?php if (isset($field['options'])): ?>
            <select id="provider-<?= e($key) ?>" name="<?= e($key) ?>" <?= $required ? 'required' : '' ?>>
            <?php foreach ($field['options'] as $option => $label): ?>
                <?php if (is_array($label)) { $option = $label['value']; $label = $label['label']; } ?>
                <option value="<?= e($option) ?>" <?= (string) $value === (string) $option ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach ?>
            </select>
        <?php else: ?>
            <input id="provider-<?= e($key) ?>" type="<?= $secret ? 'password' : 'text' ?>" name="<?= e($key) ?>" value="<?= $secret ? '' : e($value) ?>"
                <?= $required ? 'required' : '' ?> placeholder="<?= e($field['placeholder'] ?? '') ?>"
                <?= $secret ? 'autocomplete="new-password" spellcheck="false"' : '' ?>>
        <?php endif ?>
        </div>
    <?php endforeach ?>
    <label>备注<input name="remark" maxlength="100" value="<?= e($account['remark'] ?? '') ?>"></label>
    <div class="actions"><button>保存账户</button><a class="button secondary" href="<?= e(href('/accounts')) ?>">取消</a></div>
</form>
<?php if ($id): ?>
<aside class="panel form"><h2>连接与域名</h2><p class="hint">使用已保存的凭据验证厂商连通性。</p>
    <form method="post" action="<?= e(href('/account/edit', ['id' => $id])) ?>"><?= csrfField() ?><button name="intent" value="test" class="secondary">测试连接</button></form>
    <a href="<?= e(href('/zone/import', ['id' => $id])) ?>">添加此账户下的域名 →</a>
    <a class="danger-link" href="<?= e(href('/account/remove', ['id' => $id])) ?>">移除账户</a>
</aside>
<?php endif ?>
</div>
