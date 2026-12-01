<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="page-head"><div><p class="eyebrow">ACCESS</p><h1>访问权限</h1><p>控制成员可管理的域名及 API 权限。</p></div>
    <?php if ($id): ?><a class="button secondary" href="<?= e(href('/people')) ?>">添加成员</a><?php endif ?>
</div>
<div class="split">
<section class="panel"><div class="section-bar"><h2>账户列表 <span class="count"><?= count($members) ?></span></h2></div>
<div class="table-wrap" role="region" aria-label="用户列表" tabindex="0"><table>
<thead><tr><th scope="col">用户名</th><th scope="col">角色</th><th scope="col">状态</th><th scope="col">API</th><th scope="col">操作</th></tr></thead>
<tbody><?php foreach ($members as $member): ?><tr>
    <th scope="row"><?= e($member['username']) ?></th><td><?= $member['level'] === 2 ? '管理员' : '成员' ?></td>
    <td><?= $member['status'] ? '启用' : '停用' ?></td><td><?= $member['is_api'] ? '已开启' : '关闭' ?></td>
    <td><?php if ($member['level'] !== 2): ?><a href="<?= e(href('/people', ['id' => $member['id']])) ?>">编辑</a><?php else: ?>—<?php endif ?></td>
</tr><?php endforeach ?></tbody></table></div>
</section>
<form method="post" class="panel form" action="<?= e(href('/people', $id ? ['id' => $id] : [])) ?>" aria-labelledby="member-title">
    <?= csrfField() ?><h2 id="member-title"><?= $person ? '编辑成员' : '添加成员' ?></h2>
    <label>用户名<input name="username" required maxlength="64" value="<?= e($person['username'] ?? '') ?>"></label>
    <label>密码 <small><?= $person ? '留空保留原密码' : '至少 12 字节' ?></small><input type="password" name="password" <?= $person ? '' : 'required' ?> minlength="12" autocomplete="new-password"></label>
    <div class="field">
        <label for="member-domains">允许访问的域名 <small>勾选工作台域名，或下方每行补充</small></label>
        <?php if ($allDomains): ?>
        <div class="domain-picker" role="group" aria-label="选择允许访问的域名">
            <?php foreach ($allDomains as $domainName): ?>
                <label class="check"><input type="checkbox" name="domain_list[]" value="<?= e($domainName) ?>" <?= in_array($domainName, $domains, true) ? 'checked' : '' ?>><span class="mono"><?= e($domainName) ?></span></label>
            <?php endforeach ?>
        </div>
        <details><summary class="hint">或每行输入域名</summary>
            <textarea id="member-domains" name="domains" rows="3" spellcheck="false" placeholder="example.com"></textarea>
        </details>
        <?php else: ?>
            <textarea id="member-domains" name="domains" rows="4" spellcheck="false"><?= e(implode("\n", $domains)) ?></textarea>
        <?php endif ?>
    </div>
    <label class="check"><input type="checkbox" name="enabled" <?= ($person['status'] ?? 1) ? 'checked' : '' ?>> 允许登录</label>
    <label class="check"><input type="checkbox" name="api" <?= ($person['is_api'] ?? 0) ? 'checked' : '' ?>> 允许使用 DNS API</label>
    <button>保存成员</button>
</form>
</div>
