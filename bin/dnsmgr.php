<?php
declare(strict_types=1);

use app\Lite\Auth;
use app\Lite\LegacyImport;
use app\Lite\LegacySettings;
use app\Lite\Problem;
use app\Lite\Store;

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/app/Lite/bootstrap.php';
require dirname(__DIR__) . '/app/Lite/web.php';

$command = $argv[1] ?? '';
if (!in_array($command, ['init', 'reset-password', 'import-mysql'], true)) {
    fwrite(STDERR, "用法：php bin/dnsmgr.php init 用户名 | reset-password 用户名 | import-mysql [表前缀]\n");
    exit(1);
}

function readPassword(): string
{
    $interactive = stream_isatty(STDIN);
    if ($interactive) fwrite(STDERR, '输入密码：');
    if ($interactive && PHP_OS_FAMILY !== 'Windows') {
        system('stty -echo', $result);
        try {
            $line = fgets(STDIN);
        } finally {
            if ($result === 0) system('stty echo');
            fwrite(STDERR, PHP_EOL);
        }
    } else {
        $line = fgets(STDIN);
    }
    if ($line === false) throw new Problem('未读取到密码。');
    return rtrim($line, "\r\n");
}

try {
    if ($command === 'import-mysql') {
        $dsn = getenv('DNSMGR_LEGACY_DSN');
        $username = getenv('DNSMGR_LEGACY_USER');
        if (!$dsn || !str_starts_with($dsn, 'mysql:') || !$username) {
            throw new Problem('请设置 DNSMGR_LEGACY_DSN 和 DNSMGR_LEGACY_USER，或直接使用 php bin/migrate.php 旧版目录。');
        }
        $counts = LegacyImport::mysql(new LegacySettings($dsn, $username, readPassword(), $argv[2] ?? 'dnsmgr_'));
        echo '导入完成：' . json_encode($counts, JSON_THROW_ON_ERROR) . PHP_EOL;
        exit;
    }
    foreach (['pdo_sqlite', 'curl', 'intl', 'mbstring', 'dom', 'simplexml'] as $ext) {
        if (!extension_loaded($ext)) throw new Problem("请启用 PHP 扩展：$ext");
    }
    $db = Store::open($command !== 'reset-password');
    $db->pdo->exec(file_get_contents(dirname(__DIR__) . '/app/Lite/schema.sql'));
    $name = $argv[2] ?? '';
    if ($name === '' || $name !== trim($name) || mb_strlen($name) > 64) throw new Problem('请输入 1–64 字的用户名。');
    if ($command === 'init' && $db->one('SELECT 1 FROM user LIMIT 1')) throw new Problem('面板已初始化。');
    if ($command === 'reset-password' && !$db->one('SELECT 1 FROM user WHERE username = ?', [$name])) throw new Problem('用户不存在。');
    $password = Auth::password(readPassword());
    if ($command === 'init') {
        $db->run('INSERT INTO user(username, password, level) SELECT ?, ?, 2 WHERE NOT EXISTS (SELECT 1 FROM user)', [$name, $password]);
        echo "管理员已创建。\n";
    } else {
        $db->run('UPDATE user SET password = ? WHERE username = ?', [$password, $name]);
        echo "密码已更新。\n";
    }
} catch (Problem $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
} catch (PDOException $e) {
    fwrite(STDERR, '数据库操作失败，请检查读写权限、旧库版本与表前缀（SQLSTATE ' . $e->getCode() . "）。\n");
    exit(1);
}
