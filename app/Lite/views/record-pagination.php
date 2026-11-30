<?php use function app\Lite\{e, href, queryFields}; ?>
<?php
$base = ['id' => $id] + $query;
$shown = count($result['rows']);
$start = $shown ? ($page - 1) * $size + 1 : 0;
$end = $shown ? $start + $shown - 1 : 0;
$first = max(1, min($page - 2, $pageCount - 4));
$numbers = array_unique([1, ...range($first, min($pageCount, $first + 4)), $pageCount]);
?>
<div class="record-pager" data-record-pager data-page="<?= e($page) ?>" data-size="<?= e($size) ?>">
    <div class="record-pager-info">
        <span class="hint" data-record-range><?php if ($shown): ?>第 <?= e($start) ?>–<?= e($end) ?> 条，<?php endif ?>共 <?= e($result['total']) ?> 条</span>
        <form action="/index.php" method="get" class="inline" data-page-size>
            <?php queryFields(['r' => '/records'] + array_diff_key($base, ['size' => true])); ?>
            <label for="records-page-size">每页</label>
            <select id="records-page-size" name="size">
                <?php foreach ($pageSizes as $option): ?>
                    <option value="<?= e($option) ?>" <?= $option === $size ? 'selected' : '' ?>><?= e($option) ?> 条</option>
                <?php endforeach ?>
            </select>
            <noscript><button class="secondary">应用</button></noscript>
        </form>
    </div>
    <div class="record-pager-nav">
        <nav class="record-page-links" aria-label="解析记录页码">
            <?php if ($page > 1): ?><a href="<?= e(href('/records', ['page' => $page - 1] + $base)) ?>">上一页</a>
            <?php else: ?><span class="muted">上一页</span><?php endif ?>
            <?php $last = 0; foreach ($numbers as $number): ?>
                <?php if ($number > $last + 1): ?><span aria-hidden="true">…</span><?php endif ?>
                <?php if ($number === $page): ?><span aria-current="page" aria-label="<?= e('第 ' . $number . ' 页') ?>"><?= e($number) ?></span>
                <?php else: ?><a href="<?= e(href('/records', ['page' => $number] + $base)) ?>" aria-label="<?= e('第 ' . $number . ' 页') ?>"><?= e($number) ?></a><?php endif ?>
            <?php $last = $number; endforeach ?>
            <?php if ($page < $pageCount): ?><a href="<?= e(href('/records', ['page' => $page + 1] + $base)) ?>">下一页</a>
            <?php else: ?><span class="muted">下一页</span><?php endif ?>
        </nav>
        <form action="/index.php" method="get" class="inline record-jump">
            <?php queryFields(['r' => '/records'] + $base); ?>
            <label class="sr" for="records-jump">跳至页码</label>
            <input id="records-jump" name="page" type="number" min="1" max="<?= e($pageCount) ?>" required value="<?= e($page) ?>">
            <button class="secondary">跳转</button>
            <span class="hint" data-record-page-count>共 <?= e($pageCount) ?> 页</span>
        </form>
    </div>
</div>
