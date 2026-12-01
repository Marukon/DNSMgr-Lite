<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="page-head">
    <div><p class="eyebrow">WORKSPACE / 01</p><h1>域名</h1><p>选择域名，查看或修改它的 DNS 解析。</p></div>
    <?php if ($admin): ?><a class="button" href="<?= e(href('/accounts')) ?>">添加域名 <span aria-hidden="true">↗</span></a><?php endif ?>
</div>
<section class="panel">
    <div class="section-bar"><h2>域名列表 <span class="count" data-live-count="zones"><?= e($result['total']) ?></span></h2>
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
    </div>
    <div data-live-region="zones">
    <?php if (!$result['rows']): ?>
        <div class="empty"><span class="empty-mark" aria-hidden="true">◎</span><h3><?= $word ? '没有匹配的域名' : '暂无域名' ?></h3>
            <p><?= $word ? '试试更短的关键词。' : ($admin ? '先添加 DNS 账户，再导入要管理的域名。' : '管理员分配域名后，这里会显示可用列表。') ?></p>
            <?php if ($word): ?><a href="<?= e(href('/')) ?>">清除搜索</a><?php elseif ($admin): ?><a href="<?= e(href('/accounts')) ?>">管理 DNS 账户 →</a><?php endif ?>
        </div>
    <?php else: ?>
    <div class="table-wrap" role="region" aria-label="域名列表" tabindex="0">
        <table><thead><tr><th scope="col">域名</th><th scope="col">来源账户</th><th scope="col">解析数</th><th scope="col">备注</th><th scope="col">操作</th></tr></thead>
        <tbody><?php foreach ($result['rows'] as $row): ?><tr>
            <th scope="row"><a class="mono zone" href="<?= e(href('/records', ['id' => $row['id']])) ?>"><?= e($row['name']) ?></a>
                <?php if ($row['is_hide']): ?><span class="tag">隐藏</span><?php endif ?></th>
            <td><strong><?= e($row['accountname']) ?></strong><small><?= e($providers[$row['dnstype']]['name'] ?? $row['dnstype']) ?></small></td>
            <td><?= e($row['recordcount']) ?></td><td><?= e($row['remark'] ?: '—') ?></td>
            <td class="nowrap"><a href="<?= e(href('/records', ['id' => $row['id']])) ?>">解析</a>
                <?php if ($admin): ?><a class="muted-link" href="<?= e(href('/zone/edit', ['id' => $row['id']])) ?>">设置</a><?php endif ?></td>
        </tr><?php endforeach ?></tbody></table>
    </div>
    <?php endif ?>
    <?php tablePages('/', array_filter(['q' => $word, 'aid' => $aid ?: '']), $page, $result['total'], $size) ?>
    </div>
</section>
