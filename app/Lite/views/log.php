<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="page-head"><div><p class="eyebrow">ACTIVITY</p><h1>活动日志</h1><p>查看登录及提交给厂商的解析变更。</p></div></div>
<section class="panel"><div class="section-bar"><h2>操作记录 <span class="count" data-live-count="log"><?= e($total) ?></span></h2>
    <search><form action="/index.php" method="get" class="inline" data-live-search="log">
        <input type="hidden" name="r" value="/log">
        <label class="sr" for="search-log">搜索活动日志</label><input id="search-log" type="search" name="q" placeholder="域名、操作或详情" value="<?= e($word) ?>" autocorrect="off" autocapitalize="none" spellcheck="false">
        <button class="secondary">搜索</button>
    </form></search>
</div>
<div data-live-region="log">
<?php if (!$logs): ?><div class="empty"><h3><?= $word !== '' ? '没有匹配的日志' : '暂无日志' ?></h3></div>
<?php else: ?><div class="table-wrap" role="region" aria-label="活动日志列表" tabindex="0"><table>
    <thead><tr><th scope="col">时间</th><th scope="col">用户</th><th scope="col">操作</th><th scope="col">域名 / 详情</th></tr></thead>
    <tbody><?php foreach ($logs as $log): ?><tr><td class="nowrap muted"><?= e($log['addtime']) ?></td>
        <td><?= e($log['username'] ?? $log['uid']) ?></td><th scope="row"><?= e($log['action']) ?></th>
        <td><strong><?= e($log['domain'] ?: '—') ?></strong><small class="record-value"><?= e($log['data']) ?></small></td>
    </tr><?php endforeach ?></tbody></table></div>
<?php endif ?>
<?php tablePages('/log', $word !== '' ? ['q' => $word] : [], $page, $total, $size); ?>
</div></section>
