<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<?php $sortMode = !empty($sortMode); ?>
<?php if ($sortMode): ?>
<h1 class="sr">域名排序</h1>
<section class="panel">
    <?php if (count($result['rows']) < 2): ?>
        <div class="empty"><span class="empty-mark" aria-hidden="true">◎</span><h3>暂无可排序的域名</h3>
            <p>至少需要两个域名才可调整顺序。</p>
            <a href="<?= e(href('/')) ?>">返回域名列表</a>
        </div>
    <?php else: ?>
    <form id="zone-order-form" method="post" action="<?= e(href('/zone/order')) ?>" data-zone-sort>
        <?= csrfField() ?>
        <div class="section-bar zone-sort-bar">
            <h2>全部域名 <span class="count"><?= e($result['total']) ?></span></h2>
            <div class="actions">
                <button name="intent" value="save">保存排序</button>
                <button class="secondary" name="intent" value="reset">恢复默认</button>
                <a class="button secondary" href="<?= e(href('/')) ?>">取消</a>
            </div>
        </div>
        <p class="sr" role="status" data-zone-sort-status></p>
        <div class="table-wrap zone-sort-wrap" role="region" aria-label="调整域名顺序" tabindex="0">
            <table class="zone-sort-table">
                <thead><tr><th scope="col" class="zone-col-sort">顺序</th><th scope="col">域名</th><th scope="col">来源账户</th><th scope="col">备注</th><th scope="col" class="zone-col-move">调整</th></tr></thead>
                <tbody data-zone-sort-rows>
                <?php $totalRows = count($result['rows']); foreach ($result['rows'] as $i => $row): ?>
                    <tr class="zone-sort-row" data-zone-id="<?= e($row['id']) ?>" data-zone-name="<?= e($row['name']) ?>">
                        <td class="zone-sort-cell">
                            <input type="hidden" name="order[]" value="<?= e($row['id']) ?>">
                            <button type="button" class="secondary zone-drag-handle" data-zone-handle aria-label="<?= e('拖动调整 ' . $row['name'] . ' 的顺序') ?>" title="拖动排序">⋮⋮</button>
                            <span class="zone-rank" data-zone-rank><?= $i + 1 ?></span>
                            <noscript><input type="number" class="zone-rank-input" name="rank[<?= e($row['id']) ?>]" value="<?= $i + 1 ?>" min="1" aria-label="<?= e($row['name'] . ' 序号') ?>"></noscript>
                        </td>
                        <th scope="row"><span class="mono zone"><?= e($row['name']) ?></span>
                            <?php if ($row['is_hide']): ?><span class="tag">隐藏</span><?php endif ?></th>
                        <td class="zone-sort-account"><strong><?= e($row['accountname']) ?></strong><small><?= e($providers[$row['dnstype']]['name'] ?? $row['dnstype']) ?></small></td>
                        <td class="zone-sort-remark"><?= e($row['remark'] ?: '—') ?></td>
                        <td class="zone-move-cell">
                            <div class="zone-move-actions">
                                <button type="button" class="secondary zone-move-btn" data-zone-move="top" <?= $i === 0 ? 'disabled' : '' ?> aria-label="<?= e('将 ' . $row['name'] . ' 置顶') ?>">置顶</button>
                                <button type="button" class="secondary zone-move-btn" data-zone-move="up" <?= $i === 0 ? 'disabled' : '' ?> aria-label="<?= e('将 ' . $row['name'] . ' 上移一位') ?>">↑</button>
                                <button type="button" class="secondary zone-move-btn" data-zone-move="down" <?= $i === $totalRows - 1 ? 'disabled' : '' ?> aria-label="<?= e('将 ' . $row['name'] . ' 下移一位') ?>">↓</button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </form>
    <?php endif ?>
</section>
<?php else: ?>
<h1 class="sr">域名</h1>
<section class="panel zones-panel">
    <div class="section-bar"><h2>域名列表 <span class="count" data-live-count="zones"><?= e($result['total']) ?></span></h2>
        <div class="zones-toolbar">
            <search><form action="/index.php" method="get" class="inline" data-live-search="zones">
                <label class="sr" for="search-zone">搜索域名</label><input id="search-zone" type="search" name="q" placeholder="搜索域名" value="<?= e($word) ?>" autocorrect="off" autocapitalize="none" spellcheck="false">
                <?php if (count($accounts) > 1): ?>
                <label class="sr" for="filter-account">筛选 DNS 账户</label>
                <select id="filter-account" name="aid">
                    <option value="">全部账户</option>
                    <?php foreach ($accounts as $account): ?>
                        <option value="<?= e($account['id']) ?>" <?= (int) $aid === (int) $account['id'] ? 'selected' : '' ?>><?= e($account['name']) ?></option>
                    <?php endforeach ?>
                </select>
                <?php endif ?>
                <button class="secondary">搜索</button>
            </form></search>
            <?php if ($admin): ?>
            <div class="actions">
                <?php if (!empty($canSort)): ?><a class="button secondary" href="<?= e(href('/', ['sort' => 1])) ?>">自定义排序</a><?php endif ?>
                <a class="button" href="<?= e(href('/accounts')) ?>">添加域名 <span aria-hidden="true">↗</span></a>
            </div>
            <?php endif ?>
        </div>
    </div>
    <div data-live-region="zones">
    <?php if (!$result['rows']): ?>
        <div class="empty"><span class="empty-mark" aria-hidden="true">◎</span><h3><?= $word ? '没有匹配的域名' : '暂无域名' ?></h3>
            <p><?= $word ? '试试更短的关键词。' : ($admin ? '先添加 DNS 账户，再导入要管理的域名。' : '管理员分配域名后，这里会显示可用列表。') ?></p>
            <?php if ($word): ?><a href="<?= e(href('/')) ?>">清除搜索</a><?php elseif ($admin): ?><a href="<?= e(href('/accounts')) ?>">管理 DNS 账户 →</a><?php endif ?>
        </div>
    <?php else: ?>
    <div class="table-wrap" role="region" aria-label="域名列表" tabindex="0">
        <table class="zones-table"><thead><tr><th scope="col">域名</th><th scope="col">来源账户</th><th scope="col">解析数</th><th scope="col">备注</th><th scope="col">操作</th></tr></thead>
        <tbody><?php foreach ($result['rows'] as $row): ?><tr>
            <th scope="row" class="zone-col-name"><a class="mono zone" href="<?= e(href('/records', ['id' => $row['id']])) ?>"><?= e($row['name']) ?></a>
                <?php if ($row['is_hide']): ?><span class="tag">隐藏</span><?php endif ?></th>
            <td class="zone-col-account"><strong><?= e($row['accountname']) ?></strong><small><?= e($providers[$row['dnstype']]['name'] ?? $row['dnstype']) ?></small></td>
            <td class="zone-col-count"><?= e($row['recordcount']) ?></td><td class="zone-col-remark"<?= $row['remark'] ? '' : ' data-empty' ?>><?= e($row['remark'] ?: '—') ?></td>
            <td class="nowrap zone-col-actions"><a href="<?= e(href('/records', ['id' => $row['id']])) ?>">解析</a>
                <?php if ($admin): ?><a class="muted-link" href="<?= e(href('/zone/edit', ['id' => $row['id']])) ?>">设置</a><?php endif ?></td>
        </tr><?php endforeach ?></tbody></table>
    </div>
    <?php endif ?>
    <?php tablePages('/', array_filter(['q' => $word, 'aid' => $aid ?: '']), $page, $result['total'], $size) ?>
    </div>
</section>
<?php endif ?>
