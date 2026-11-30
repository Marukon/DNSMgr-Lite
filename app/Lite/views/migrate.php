<?php use function app\Lite\{csrfField, e, href}; ?>
<div class="page-head"><div>
    <p class="eyebrow">DNSMGR LITE</p><h1><?= e($title) ?></h1>
    <?php if (!isset($result)): ?><p>从旧版 MySQL 导入到 Lite 的 SQLite 数据库。</p><?php endif ?>
</div></div>
<?php if (isset($result)): ?>
<section class="panel form" aria-labelledby="migration-result">
    <h2 id="migration-result">已导入</h2>
    <ul><?php foreach ($labels as $table => $label): ?><li><?= e($label) ?>：<?= e($result[$table]) ?></li><?php endforeach ?></ul>
    <?php if (!empty($result['skipped_permissions'])): ?>
        <p class="hint">另有 <?= e($result['skipped_permissions']) ?> 条旧权限未匹配到已导入的域名，已略过。</p>
    <?php endif ?>
    <p>迁移入口已关闭。请用原账户登录，并先核对一个测试域名。</p>
    <a class="button" href="<?= e(href('/login')) ?>">前往登录</a>
</section>
<?php else: ?>
<form class="panel form" method="post" action="<?= e(href('/migrate')) ?>" aria-label="迁移旧版数据">
    <?= csrfField() ?>
    <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
    <div class="field">
        <label for="legacy-source">旧版目录</label>
        <input id="legacy-source" name="source" type="text" required maxlength="2048" autocomplete="off"
            autocapitalize="none" spellcheck="false" aria-describedby="legacy-source-hint" value="<?= e($source) ?>">
        <small id="legacy-source-hint">填服务器上的绝对路径，例如 /var/www/dnsmgr-old。目录内须有旧版的 .env。</small>
    </div>
    <div class="field">
        <label for="migration-key">迁移密钥</label>
        <input id="migration-key" name="migration_key" type="password" required minlength="32" maxlength="128"
            autocomplete="off" aria-describedby="migration-key-hint">
        <small id="migration-key-hint">填入 Lite 的 storage/migration.key 中设置的密钥。</small>
    </div>
    <p class="hint">迁移只读取旧库。数据会写入 Lite 配置的空 SQLite，成功后入口自动关闭。</p>
    <button>迁移到 SQLite</button>
</form>
<?php endif ?>
