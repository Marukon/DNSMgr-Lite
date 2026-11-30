<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<a class="breadcrumb" href="<?= e(href('/')) ?>">← 域名</a>
<div class="page-head">
    <div><p class="eyebrow">DNS RECORDS / <?= e($provider['name']) ?></p><h1 class="mono"><?= e($zone['name']) ?></h1>
        <p><?= e($zone['accountname']) ?><?= $zone['remark'] ? ' · ' . e($zone['remark']) : '' ?></p></div>
    <a class="button" href="<?= e(href('/record/edit', ['id' => $id])) ?>">＋ 添加记录</a>
</div>
<section class="panel">
    <div class="section-bar"><h2>解析记录 <span class="count"><?= e($result['total']) ?></span></h2>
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
    <form method="post" action="<?= e(href('/record/batch', ['id' => $id])) ?>" aria-label="批量管理解析记录">
        <?= csrfField() ?>
        <p class="table-hint">横向滑动可查看线路、TTL 和状态</p>
        <div class="table-wrap" role="region" aria-label="解析记录列表" tabindex="0"><table>
        <thead><tr><th scope="col"><input type="checkbox" data-select-all aria-label="选中本页所有记录" hidden></th>
            <th scope="col">主机记录</th><th scope="col">类型</th><th scope="col">记录值</th><th scope="col">线路 / TTL</th>
            <?php if ($provider['status']): ?><th scope="col">状态</th><?php endif ?><th scope="col">操作</th></tr></thead>
        <tbody><?php foreach ($result['rows'] as $row): ?>
        <?php if ($row['Type'] === null && isset($row['Count'])): ?>
        <tr><td></td><th scope="row" class="mono"><?= e($row['Name']) ?></th>
            <td colspan="<?= $provider['status'] ? 5 : 4 ?>"><a href="<?= e(href('/records', ['id' => $id, 'subdomain' => $row['Name']])) ?>">查看此主机的 <?= e($row['Count']) ?> 条记录 →</a></td></tr>
        <?php continue; endif ?>
        <tr>
            <td><input type="checkbox" name="records[]" value="<?= e($row['RecordId']) ?>" aria-label="<?= e('勾选 ' . $row['Name'] . ' ' . $row['Type']) ?>"></td>
            <th scope="row" class="mono"><a href="<?= e(href('/record/edit', ['id' => $id, 'rid' => $row['RecordId']])) ?>"><?= e($row['Name']) ?></a><?php if (!empty($row['Remark'])): ?><small><?= e($row['Remark']) ?></small><?php endif ?></th>
            <td><span class="tag"><?= e($row['Type']) ?></span></td>
            <td><span class="mono record-value"><?= e(app\Lite\Dns::valueText($row['Value'])) ?></span></td>
            <td><?= e(($row['LineName'] ?? $row['Line'] ?? '') ?: '默认') ?><small><?= e($row['TTL'] ?? '—') ?> 秒</small></td>
            <?php if ($provider['status']): ?><td><span class="tag <?= (string) ($row['Status'] ?? '1') === '1' ? 'live' : '' ?>"><?= (string) ($row['Status'] ?? '1') === '1' ? '启用' : '暂停' ?></span></td><?php endif ?>
            <td><a href="<?= e(href('/record/edit', ['id' => $id, 'rid' => $row['RecordId']])) ?>">编辑</a></td>
        </tr>
        <?php endforeach ?></tbody></table></div>
        <div class="actions inset bulk"><span class="hint">已选记录</span>
            <?php if ($provider['status']): ?><button class="secondary" name="action" value="open">启用</button><button class="secondary" name="action" value="pause">暂停</button><?php endif ?>
            <button class="danger" name="action" value="delete">删除</button>
        </div>
    </form>
    <?php endif ?>
    <?php tablePages('/records', ['id' => $id] + $filters, $page, $result['total'], $size); ?>
</section>
