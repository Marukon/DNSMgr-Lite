<?php use function app\Lite\{assetUrl, csrfField, e, href, tablePages}; ?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title><?= e($title) ?> · DNSMgr Lite</title>
    <link rel="icon" href="/logo.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(assetUrl('style.css')) ?>">
    <script src="<?= e(assetUrl('app.js')) ?>" defer></script>
</head>
<body>
<a class="skip" href="#main">跳到主要内容</a>
<header class="topbar">
    <div class="shell top-inner">
        <a class="brand" href="<?= e(href('/')) ?>"><img src="/logo.svg" width="32" height="32" alt=""><strong>DNSMgr</strong><span>Lite</span></a>
        <?php if ($user ?? null): ?>
        <?php $menu = ['/' => '域名']; if (!isset($user['only_domain'])) {
            if ((int) $user['level'] === 2) $menu += ['/accounts' => 'DNS 账户', '/people' => '访问权限'];
            $menu += ['/log' => '活动日志', '/profile' => '设置'];
        }
        $current = match ($route ?? '') {
            '/account/edit', '/account/remove', '/zone/import' => '/accounts',
            '/domain', '/records', '/record/edit', '/record/batch', '/zone/edit' => '/',
            default => $route ?? '',
        }; ?>
        <nav class="nav" aria-label="主导航">
            <?php foreach ($menu as $key => $label): ?>
                <a href="<?= e(href($key)) ?>" <?= $key === $current ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach ?>
        </nav>
        <form action="<?= e(href('/logout')) ?>" method="post" class="logout"><?= csrfField() ?><button class="quiet">退出</button></form>
        <?php endif ?>
    </div>
</header>
<main class="shell <?= empty($user) ? 'narrow auth' : '' ?>" id="main">
    <?php if ($notice): ?><div class="notice" role="status" data-notice><span><?= e($notice) ?></span><button type="button" class="notice-close" data-notice-close aria-label="关闭提示">×</button></div><?php endif ?>
    <?php require $folder . '/' . $view . '.php'; ?>
</main>
<footer class="shell footer"><span>DNSMgr Lite</span><span>个人 DNS 工作台 <a class="muted-link" href="https://github.com/Marukon/DNSMgr-Lite" target="_blank" rel="noopener">GitHub</a></span></footer>
</body>
</html>
