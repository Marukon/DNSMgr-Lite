<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="compact-head">
    <div class="compact-head-main">
        <a class="breadcrumb" href="<?= e(href('/accounts')) ?>">← DNS 账户</a>
        <h1 class="compact-title">添加域名</h1>
        <span class="tag"><?= e($provider['name']) ?> · <?= e($account['name']) ?></span>
    </div>
</div>
<div class="split">
<section class="panel">
    <div class="section-bar"><h2>从厂商导入</h2><search>
        <form method="get" action="/index.php" class="inline" data-live-search="import">
            <input type="hidden" name="r" value="/zone/import"><input type="hidden" name="id" value="<?= e($id) ?>"><input type="hidden" name="browse" value="1">
            <label class="sr" for="search-remote">搜索远程域名</label><input type="search" id="search-remote" name="q" placeholder="按域名筛选" value="<?= e($word) ?>" autocorrect="off" autocapitalize="none" spellcheck="false">
            <button class="secondary">读取域名</button>
        </form>
    </search></div>
    <div data-live-region="import">
    <?php if ($error): ?><p class="error inset" role="alert"><?= e($error) ?></p>
    <?php elseif ($result === null): ?><div class="empty"><h3>读取该账户的远程域名</h3><p>勾选需要加入面板的域名。导入时不会更改远程解析。</p></div>
    <?php elseif (!$result['list']): ?><div class="empty"><h3>没有找到域名</h3><p>检查关键词或使用右侧表单手动添加。</p></div>
    <?php else: ?>
    <form method="post" action="<?= e(href('/zone/import', ['id' => $id])) ?>" aria-label="选择要导入的域名">
        <?= csrfField() ?><input type="hidden" name="mode" value="select"><input type="hidden" name="choices" value="<?= e($choices) ?>">
        <div class="table-wrap" role="region" tabindex="0" aria-label="远程域名"><table><thead><tr><th scope="col">选择</th><th scope="col">域名</th><th scope="col">区域 ID</th></tr></thead>
        <tbody><?php foreach (array_values($result['list']) as $index => $item): ?>
            <?php $exists = in_array(strtolower(rtrim($item['Domain'], '.')), $known, true); ?>
            <tr><td><?php if ($exists): ?><span class="tag">已添加</span><?php else: ?><input type="checkbox" name="selected[]" value="<?= e($index) ?>" aria-label="<?= e('导入 ' . $item['Domain']) ?>"><?php endif ?></td>
            <th scope="row"><?= e($item['Domain']) ?></th><td class="mono"><?= e($item['DomainId']) ?></td></tr>
        <?php endforeach ?></tbody></table></div>
        <div class="actions inset"><button>导入所选域名</button></div>
    </form>
    <?php tablePages('/zone/import', ['id' => $id, 'browse' => 1, 'q' => $word], $page, $result['total'], $size) ?>
    <?php endif ?>
    </div>
</section>
<div class="stack">
<form method="post" action="<?= e(href('/zone/import', ['id' => $id])) ?>" class="panel form" aria-labelledby="manual-title">
    <?= csrfField() ?><h2 id="manual-title">手动关联</h2><input type="hidden" name="mode" value="manual">
    <label>域名<input name="name" required placeholder="example.com" spellcheck="false"></label>
    <label>厂商区域 ID<input name="thirdid" required spellcheck="false"></label>
    <button class="secondary">关联已有域名</button>
</form>
<?php if ($provider['add']): ?><form method="post" action="<?= e(href('/zone/import', ['id' => $id])) ?>" class="panel form" aria-labelledby="create-title">
    <?= csrfField() ?><h2 id="create-title">在厂商新建区域</h2><input type="hidden" name="mode" value="create">
    <label>域名<input name="name" required placeholder="example.com" spellcheck="false"></label><button class="secondary">新建 DNS 区域</button>
</form><?php endif ?>
</div>
</div>
