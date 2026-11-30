<?php use function app\Lite\{csrfField, e, href, tablePages}; ?>
<div class="page-head"><div><h1>批量操作结果</h1><p><?= e($result['message']) ?></p></div></div>
<section class="panel form"><h2>未完成的记录</h2>
    <ul><?php foreach ($result['failed'] as $item): ?><li><code><?= e($item['id']) ?></code>：<?= e($item['message']) ?></li><?php endforeach ?></ul>
    <a href="<?= e($back) ?>">返回解析记录 →</a></section>
