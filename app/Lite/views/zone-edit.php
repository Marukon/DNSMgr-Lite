<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="compact-head">
    <div class="compact-head-main">
        <a class="breadcrumb" href="<?= e(href('/')) ?>">← 域名</a>
        <h1 class="mono compact-title"><?= e($zone['name']) ?></h1>
        <span class="tag">域名设置</span>
    </div>
</div>
<div class="stack measure">
    <form method="post" action="<?= e(href('/zone/edit', ['id' => $id])) ?>" class="panel form" aria-labelledby="zone-title">
        <?= csrfField() ?><h2 id="zone-title">域名设置</h2>
        <label>备注<input name="remark" maxlength="100" value="<?= e($zone['remark']) ?>"></label>
        <label class="check"><input type="checkbox" name="hidden" <?= $zone['is_hide'] ? 'checked' : '' ?>>在普通成员的域名列表中隐藏</label>
        <label class="check"><input type="checkbox" name="sso" <?= $zone['is_sso'] ? 'checked' : '' ?>>允许 API 生成此域名的单次登录链接</label>
        <button>保存设置</button>
    </form>
    <div class="panel form"><h2>移除域名</h2><p class="hint">只从工作台移除，不删除厂商的区域或记录。</p>
    <form method="post" action="<?= e(href('/zone/edit', ['id' => $id])) ?>"><?= csrfField() ?>
        <button class="danger" name="intent" value="remove">移除此域名</button>
    </form></div>
</div>
