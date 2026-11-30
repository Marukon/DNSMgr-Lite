<?php
declare(strict_types=1);

use app\Lite\LegacyImport;
use app\Lite\LegacySettings;
use app\Lite\Problem;
use app\Lite\Store;

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/app/Lite/bootstrap.php';

if (count($argv) > 3 || in_array($argv[1] ?? '', ['-h', '--help'], true)) {
    $stream = count($argv) > 3 ? STDERR : STDOUT;
    fwrite($stream, "用法：php bin/migrate.php [旧版目录或 .env] [目标 SQLite 文件]\n");
    exit($stream === STDERR ? 1 : 0);
}
try {
    $settings = LegacySettings::load($argv[1] ?? getcwd());
    $target = $argv[2] ?? Store::defaultPath();
    $counts = LegacyImport::mysql($settings, $target);
    $labels = ['user'=>'用户', 'account'=>'DNS 账户', 'domain'=>'域名', 'permission'=>'权限', 'log'=>'日志'];
    foreach ($labels as $name => $label) {
        echo $label . '：' . $counts[$name] . PHP_EOL;
    }
    if (!empty($counts['skipped_permissions'])) {
        echo '已略过未匹配到已导入域名的旧权限：' . $counts['skipped_permissions'] . PHP_EOL;
    }
    echo 'SQLite：' . $target . PHP_EOL;
    echo '迁移完成。请用原账户登录 Lite，确认域名和解析记录。' . PHP_EOL;
} catch (Problem $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
} catch (PDOException $e) {
    fwrite(STDERR, '迁移失败，请检查旧库连接、表前缀和目标文件权限（SQLSTATE ' . $e->getCode() . '）。' . PHP_EOL);
    exit(1);
} catch (RuntimeException $e) {
    fwrite(STDERR, '无法读取目标数据库。请检查目录是否存在、是否可写，并确保文件位于 public 之外。' . PHP_EOL);
    exit(1);
}
