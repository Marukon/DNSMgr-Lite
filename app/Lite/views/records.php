<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<a class="breadcrumb" href="<?= e(href('/')) ?>">← 域名</a>
<div class="page-head records-heading">
    <div><p class="eyebrow">DNS RECORDS / <?= e($provider['name']) ?></p><h1 class="mono"><?= e($zone['name']) ?></h1>
        <p><?= e($zone['accountname']) ?><?= $zone['remark'] ? ' · ' . e($zone['remark']) : '' ?></p></div>
    <a class="button" href="<?= e(href('/record/edit', ['id' => $id])) ?>">＋ 添加记录</a>
</div>
<section class="panel records-panel">
    <div class="section-bar records-toolbar"><h2 id="records-list-heading">解析记录 <span class="count"><?= e($result['total']) ?></span></h2>
        <search><form class="inline record-filters" action="/index.php" method="get">
            <input type="hidden" name="r" value="/records"><input type="hidden" name="id" value="<?= e($id) ?>">
            <?php if (isset($filters['subdomain'])): ?><input type="hidden" name="subdomain" value="<?= e($filters['subdomain']) ?>"><?php endif ?>
            <label class="sr" for="search-record">按主机记录或值搜索</label><input id="search-record" name="keyword" type="search" placeholder="主机记录或值" value="<?= e($filters['keyword'] ?? '') ?>">
            <label class="sr" for="filter-type">记录类型</label><select id="filter-type" name="type"><option value="">所有类型</option>
                <?php foreach (['A','AAAA','CNAME','MX','TXT','NS','SRV','CAA','HTTPS','ALIAS'] as $kind): ?>
                    <option <?= ($filters['type'] ?? '') === $kind ? 'selected' : '' ?>><?= e($kind) ?></option>
                <?php endforeach ?>
            </select><button class="secondary">筛选</button>
            <?php if ($filters): ?><a href="<?= e(href('/records', ['id' => $id])) ?>">重置</a><?php endif ?>
        </form></search>
    </div>
    <?php if (!$result['rows']): ?>
        <div class="empty"><span class="empty-mark" aria-hidden="true">＋</span><h3><?= $filters ? '没有匹配的记录' : '暂无解析记录' ?></h3>
            <p><?= $filters ? '清除筛选后可以查看全部记录。' : '添加一条记录，将主机名指向你的服务。' ?></p></div>
    <?php else: ?>
    <?php $hasRecords = (bool) array_filter($result['rows'], static fn ($row) => $row['Type'] !== null || !isset($row['Count'])); ?>
    <form method="post" action="<?= e(href('/record/batch', ['id' => $id])) ?>" aria-label="批量管理解析记录">
        <?= csrfField() ?>
        <?php if ($hasRecords): ?>
        <div class="record-bulk">
            <div class="record-selection">
                <label class="record-check record-select-page" data-select-control hidden>
                    <input type="checkbox" data-select-all aria-label="选中本页所有记录">全选本页
                </label>
                <span class="hint" data-selected-count role="status">批量操作</span>
            </div>
            <div class="actions">
                <?php if ($provider['status']): ?>
                    <button class="secondary" name="action" value="open" data-record-action>启用</button>
                    <button class="secondary" name="action" value="pause" data-record-action>暂停</button>
                <?php endif ?>
                <button class="danger" name="action" value="delete" data-record-action>删除</button>
            </div>
        </div>
        <?php endif ?>
        <div class="records-table-wrap" role="region" aria-labelledby="records-list-heading" tabindex="0">
            <table class="records-table" role="table" aria-labelledby="records-list-heading">
                <colgroup>
                    <col class="record-col-check"><col class="record-col-host"><col class="record-col-type">
                    <col><col class="record-col-meta">
                    <?php if ($provider['status']): ?><col class="record-col-status"><?php endif ?><col class="record-col-action">
                </colgroup>
                <thead role="rowgroup"><tr role="row">
                    <th scope="col"><span class="sr">选择</span></th>
                    <th scope="col">主机记录</th><th scope="col">类型</th><th scope="col">记录值</th><th scope="col">线路 / TTL</th>
                    <?php if ($provider['status']): ?><th scope="col">状态</th><?php endif ?><th scope="col" class="record-action-cell">操作</th>
                </tr></thead>
                <tbody role="rowgroup">
                <?php foreach ($result['rows'] as $row): ?>
                    <?php if ($row['Type'] === null && isset($row['Count'])): ?>
                    <tr class="record-group" role="row">
                        <td class="record-check-cell" role="cell"></td>
                        <th scope="row" role="rowheader" class="record-host mono"><?= e($row['Name']) ?></th>
                        <td class="record-group-link" role="cell" colspan="<?= $provider['status'] ? 5 : 4 ?>">
                            <a href="<?= e(href('/records', ['id' => $id, 'subdomain' => $row['Name']])) ?>">查看 <?= e($row['Count']) ?> 条记录 <span aria-hidden="true">→</span></a>
                        </td>
                    </tr>
                    <?php continue; endif ?>
                    <?php $edit = href('/record/edit', ['id' => $id, 'rid' => $row['RecordId']]); ?>
                    <tr class="record-row" role="row">
                        <td class="record-check-cell" role="cell">
                            <label class="record-check"><input type="checkbox" name="records[]" value="<?= e($row['RecordId']) ?>" aria-label="<?= e('勾选 ' . $row['Name'] . ' ' . $row['Type']) ?>"></label>
                        </td>
                        <th scope="row" role="rowheader" class="record-host">
                            <a class="mono" href="<?= e($edit) ?>"><?= e($row['Name']) ?></a>
                            <?php if (!empty($row['Remark'])): ?><small><?= e($row['Remark']) ?></small><?php endif ?>
                        </th>
                        <td class="record-type" role="cell"><span class="record-mobile-sr sr">类型：</span><span class="tag"><?= e($row['Type']) ?></span></td>
                        <td class="record-data" role="cell">
                            <span class="record-mobile-sr sr">记录值：</span>
                            <span class="mono record-value"><?= e(app\Lite\Dns::valueText($row['Value'])) ?></span>
                        </td>
                        <td class="record-meta" role="cell">
                            <span class="record-mobile-sr sr">线路：</span><span class="record-line"><?= e(($row['LineName'] ?? $row['Line'] ?? '') ?: '默认') ?></span>
                            <small class="record-ttl"><span class="record-mobile-sr sr">TTL：</span><?= e($row['TTL'] ?? '—') ?> 秒</small>
                        </td>
                        <?php if ($provider['status']): ?>
                        <?php $enabled = (string) ($row['Status'] ?? '1') === '1'; ?>
                        <td class="record-state" role="cell"><span class="record-status <?= $enabled ? 'live' : '' ?>"><?= $enabled ? '启用' : '暂停' ?></span></td>
                        <?php endif ?>
                        <td class="record-action-cell" role="cell"><a class="record-edit" href="<?= e($edit) ?>">编辑</a></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </form>
    <?php endif ?>
    <?php tablePages('/records', ['id' => $id] + $filters, $page, $result['total'], $size); ?>
</section>
