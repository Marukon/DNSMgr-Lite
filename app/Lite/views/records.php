<?php use function app\Lite\{csrfField, e, href, queryFields}; ?>
<div class="compact-head records-heading">
    <div class="compact-head-main">
        <a class="breadcrumb" href="<?= e(href('/')) ?>">← 域名</a>
        <?php if (!empty($filters['subdomain'])): ?>
            <a class="breadcrumb" href="<?= e(href('/records', ['id' => $id, 'size' => $size, 'order' => $order])) ?>">← 返回全部记录（<?= e($filters['subdomain']) ?>）</a>
        <?php endif ?>
        <h1 class="mono compact-title"><?= e($zone['name']) ?></h1>
        <span class="tag"><?= e($provider['name']) ?> · <?= e($zone['accountname']) ?></span>
        <?php if ($zone['remark']): ?><span class="hint"><?= e($zone['remark']) ?></span><?php endif ?>
    </div>
    <div class="actions">
        <a class="button secondary" href="<?= e(href('/records', ['id' => $id, 'refresh_meta' => 1] + $query)) ?>">刷新线路</a>
        <a class="button" data-record-dialog="添加解析记录" aria-haspopup="dialog" href="<?= e(href('/record/edit', ['id' => $id])) ?>">＋ 添加记录</a>
    </div>
</div>
<section class="panel records-panel">
    <div class="section-bar records-toolbar"><h2 id="records-list-heading">解析记录 <span class="count" data-record-total <?= $filters ? '' : 'data-unfiltered' ?>><?= e($result['total']) ?></span></h2>
        <search><form class="inline record-filters" action="/index.php" method="get" data-live-search="records">
            <input type="hidden" name="r" value="/records"><input type="hidden" name="id" value="<?= e($id) ?>">
            <?php queryFields(['size' => $size] + array_intersect_key($filters, array_flip(array_merge(['subdomain'], $lines ? [] : ['line'], $provider['status'] ? [] : ['status'])))); ?>
            <label class="sr" for="search-record">按主机记录或值搜索</label><input id="search-record" name="keyword" type="search" placeholder="主机记录或值" value="<?= e($filters['keyword'] ?? '') ?>" autocorrect="off" autocapitalize="none" spellcheck="false">
            <label class="sr" for="filter-type">记录类型</label><select id="filter-type" name="type"><option value="">所有类型</option>
                <?php foreach (['A','AAAA','CNAME','MX','TXT','NS','SRV','CAA','HTTPS','ALIAS'] as $kind): ?>
                    <option <?= ($filters['type'] ?? '') === $kind ? 'selected' : '' ?>><?= e($kind) ?></option>
                <?php endforeach ?>
            </select>
            <?php if ($lines): ?>
            <label class="sr" for="filter-line">解析线路</label><select id="filter-line" name="line"><option value="">所有线路</option>
                <?php foreach ($lines as $key => $item): ?>
                    <option value="<?= e($key) ?>" <?= ($filters['line'] ?? '') === (string) $key ? 'selected' : '' ?>><?= e($item['name']) ?></option>
                <?php endforeach ?>
            </select>
            <?php endif ?>
            <?php if ($provider['status']): ?>
            <label class="sr" for="filter-status">记录状态</label><select id="filter-status" name="status"><option value="">所有状态</option>
                <option value="1" <?= ($filters['status'] ?? '') === '1' ? 'selected' : '' ?>>启用</option>
                <option value="0" <?= ($filters['status'] ?? '') === '0' ? 'selected' : '' ?>>暂停</option>
            </select>
            <?php endif ?>
            <label class="sr record-sort-mobile" for="records-sort">排序</label>
            <select id="records-sort" class="record-sort-mobile" name="order">
                <option value="">默认顺序</option>
                <?php foreach ($sortLabels as $key => $label): foreach (['asc' => '升序', 'desc' => '降序'] as $direction => $caption):
                    $option = $key . '.' . $direction; ?>
                    <option value="<?= e($option) ?>" <?= $option === $order ? 'selected' : '' ?>><?= e($label . ' · ' . $caption) ?></option>
                <?php endforeach; endforeach ?>
            </select><button class="secondary">筛选</button>
            <span class="inline" data-record-filter-links>
            <?php if ($order !== ''): ?><a class="record-sort-reset" href="<?= e(href('/records', ['id' => $id, 'size' => $size] + $filters)) ?>">清除排序</a><?php endif ?>
            <?php if ($filters): ?><a href="<?= e(href('/records', ['id' => $id, 'size' => $size, 'order' => $order])) ?>">重置</a><?php endif ?>
            </span>
        </form></search>
    </div>
    <div class="empty" data-record-empty <?= $result['rows'] ? 'hidden' : '' ?>>
        <span class="empty-mark" aria-hidden="true">＋</span><h3><?= $filters ? '没有匹配的记录' : '暂无解析记录' ?></h3>
        <p><?= $filters ? '清除筛选后可以查看全部记录。' : '添加一条记录，将主机名指向你的服务。' ?></p>
    </div>
    <form id="record-sort-form" action="/index.php" method="get">
        <?php queryFields(['r' => '/records', 'id' => $id] + array_diff_key($query, ['order' => true])); ?>
    </form>
    <?php $sortHeader = static function (string $key) use ($sortLabels, $sortName, $sortOrder): void {
        $sort = $key === $sortName ? ($sortOrder === 'asc' ? 'ascending' : 'descending') : '';
        $next = $sort === 'ascending' ? 'desc' : 'asc';
        ?>
        <th scope="col" <?= $sort !== '' ? 'aria-sort="' . e($sort) . '"' : '' ?>>
            <button class="record-sort" type="submit" form="record-sort-form" name="order" value="<?= e($key . '.' . $next) ?>">
                <?= e($sortLabels[$key]) ?><span aria-hidden="true"><?= $sort === 'ascending' ? '↑' : ($sort === 'descending' ? '↓' : '↕') ?></span>
            </button>
        </th>
    <?php }; ?>
    <form class="record-batch" data-record-list <?= $result['rows'] ? '' : 'hidden' ?> method="post" action="<?= e(href('/record/batch', ['id' => $id])) ?>" aria-label="批量管理解析记录">
        <?= csrfField() ?>
        <div class="section-bar record-bulk">
            <div class="inline record-selection">
                <div data-select-control hidden>
                    <label class="record-check record-select-page">
                        <input type="checkbox" data-select-all>全选本页
                    </label>
                </div>
                <span class="hint" data-selected-count role="status"></span>
            </div>
            <div class="actions record-bulk-actions">
                <?php if ($provider['status']): ?>
                    <button class="secondary" name="action" value="open" data-record-action>启用</button>
                    <button class="secondary" name="action" value="pause" data-record-action>暂停</button>
                <?php endif ?>
                <?php if ($provider['remark']): ?>
                    <button class="secondary" type="button" data-batch-remark data-record-action>备注</button>
                <?php endif ?>
                <button class="danger" name="action" value="delete" data-record-action>删除</button>
                <span class="hint" data-batch-progress role="status"></span>
            </div>
        </div>
        <div class="records-table-wrap" role="region" aria-labelledby="records-list-heading" tabindex="0">
            <table class="records-table" role="table" aria-labelledby="records-list-heading">
                <colgroup>
                    <col class="record-col-check"><col class="record-col-host"><col class="record-col-type">
                    <col class="record-col-line"><col><col class="record-col-ttl">
                    <?php if ($provider['status']): ?><col class="record-col-status"><?php endif ?><col class="record-col-action">
                </colgroup>
                <thead role="rowgroup"><tr role="row">
                    <th scope="col"><span class="sr">选择</span></th>
                    <?php $sortHeader('Name'); $sortHeader('Type'); ?>
                    <th scope="col">线路</th>
                    <?php $sortHeader('Value'); $sortHeader('TTL'); if ($provider['status']) $sortHeader('Status'); ?>
                    <th scope="col">操作</th>
                </tr></thead>
                <tbody role="rowgroup" data-record-rows>
                <?php foreach ($result['rows'] as $row): ?>
                    <?php if ($row['Type'] === null && isset($row['Count'])): ?>
                    <tr class="record-group" role="row">
                        <td class="record-check-cell" role="cell"></td>
                        <th scope="row" role="rowheader" class="record-host mono"><?= e($row['Name']) ?></th>
                        <td class="record-group-link" role="cell" colspan="<?= $provider['status'] ? 6 : 5 ?>">
                            <a href="<?= e(href('/records', ['id' => $id, 'subdomain' => $row['Name'], 'size' => $size, 'order' => $order])) ?>">查看 <?= e($row['Count']) ?> 条记录 <span aria-hidden="true">→</span></a>
                        </td>
                    </tr>
                    <?php continue; endif ?>
                    <?php require __DIR__ . '/record-row.php'; ?>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </form>
    <?php require __DIR__ . '/record-pagination.php'; ?>
</section>
<dialog class="record-dialog" aria-labelledby="record-dialog-title" data-record-editor>
    <header class="record-dialog-head">
        <div><p class="eyebrow">DNS 解析 · <?= e($zone['name']) ?></p><h1 id="record-dialog-title">解析记录</h1></div>
        <button class="secondary" type="button" data-dialog-close aria-label="关闭弹窗" autofocus>关闭</button>
    </header>
    <div class="record-dialog-content">
        <p class="record-dialog-message" data-dialog-message role="status"></p>
        <div data-dialog-fields></div>
    </div>
</dialog>
<p class="record-feedback" role="status" data-record-feedback></p>
<template data-record-form-template>
    <?php
    $editing = false;
    $rid = '';
    $old = [];
    $data = [];
    $error = null;
    $dialog = true;
    require __DIR__ . '/record-fields.php';
    ?>
</template>
<?php if ($provider['remark'] === 1): ?>
<template data-record-remark-template>
    <form class="panel form" method="post" action="" aria-label="解析记录备注" autocomplete="off">
        <?= csrfField() ?><label>备注<input id="record-remark" name="remark" autocomplete="off" value=""></label>
        <input type="hidden" name="intent" value="remark"><button class="secondary">保存备注</button>
    </form>
</template>
<?php endif ?>
<template data-record-task-template>
    <form class="form" method="post" action="">
        <?= csrfField() ?><input type="hidden" name="intent" value="">
        <p>将在 DNS 厂商处<span data-task-verb></span> <strong class="mono" data-task-name></strong> 的 <span data-task-type></span> 记录。</p>
        <div class="actions">
            <button type="button" class="secondary" data-dialog-close autofocus>取消</button>
            <button data-task-submit>确认<span data-task-verb></span></button>
        </div>
    </form>
</template>
<?php if ($provider['remark']): ?>
<template data-record-batch-remark-template>
    <form class="form" method="post" action="<?= e(href('/record/batch', ['id' => $id])) ?>" autocomplete="off">
        <?= csrfField() ?><input type="hidden" name="action" value="remark">
        <label>批量备注 <small>留空表示清空所选记录的备注</small><input name="remark" maxlength="255" autocomplete="off" autofocus></label>
        <div class="actions">
            <button type="button" class="secondary" data-dialog-close>取消</button>
            <button>应用到所选记录</button>
        </div>
    </form>
</template>
<?php endif ?>
