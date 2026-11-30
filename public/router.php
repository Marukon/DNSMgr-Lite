<?php
declare(strict_types=1);

// 本地内置服务器入口。只允许直接提供本项目的静态资源。
if (in_array(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), ['/style.css', '/app.js', '/logo.svg', '/robots.txt'], true)) {
    return false;
}
require __DIR__ . '/index.php';
