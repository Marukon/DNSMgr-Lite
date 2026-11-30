<?php
declare(strict_types=1);

date_default_timezone_set(getenv('TZ') ?: 'Asia/Shanghai');
spl_autoload_register(static function (string $name): void {
    if (str_starts_with($name, 'app\\') && preg_match('/^[a-zA-Z0-9_\\\\]+$/D', $name)) {
        $file = dirname(__DIR__) . '/' . str_replace('\\', '/', substr($name, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
require __DIR__ . '/transport.php';
