<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="page-head"><div><p class="eyebrow">WORKSPACE / 02</p><h1>DNS 账户</h1><p>为每家 DNS 厂商配置凭据，再导入该账户下的域名。</p></div></div>
<div class="split">
<section class="panel">
    <div class="section-bar"><h2>已连接账户 <span class="count"><?= count($accounts) ?></span></h2></div>
    <?php if (!$accounts): ?><div class="empty"><span class="empty-mark" aria-hidden="true">◇</span><h3>还没有 DNS 账户</h3><p>选好平台后，填写厂商 API 凭据。</p></div>
    <?php else: ?>
    <div class="table-wrap" role="region" aria-label="DNS 账户列表" tabindex="0">
    <table><thead><tr><th scope="col">账户</th><th scope="col">已添加域名</th><th scope="col">操作</th></tr></thead>
    <tbody><?php foreach ($accounts as $a): ?><tr>
        <th scope="row"><?= e($a['name']) ?><small><?= e($providers[$a['type']]['name'] ?? $a['type']) ?><?= $a['remark'] ? ' · ' . e($a['remark']) : '' ?></small></th>
        <td><?= e($a['zones']) ?></td>
        <td class="nowrap"><a href="<?= e(href('/zone/import', ['id' => $a['id']])) ?>">添加域名</a><a class="muted-link" href="<?= e(href('/account/edit', ['id' => $a['id']])) ?>">编辑</a></td>
    </tr><?php endforeach ?></tbody></table></div>
    <?php endif ?>
</section>
<form action="/index.php" method="get" class="panel form" aria-labelledby="add-account-title">
    <h2 id="add-account-title">添加 DNS 账户</h2>
    <input type="hidden" name="r" value="/account/edit">
    <div class="field"><label for="provider-pick">DNS 平台</label><select id="provider-pick" name="type" required><option value="">请选择</option>
        <?php foreach ($providers as $key => $provider): ?><option value="<?= e($key) ?>"><?= e($provider['name']) ?></option><?php endforeach ?>
    </select></div>
    <button>继续 <span aria-hidden="true">→</span></button>
</form>
</div>
