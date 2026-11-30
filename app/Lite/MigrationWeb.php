<?php
declare(strict_types=1);

namespace app\Lite;

use PDOException;

final class MigrationWeb
{
    private const COUNTS = ['user' => '用户', 'account' => 'DNS 账户', 'domain' => '域名', 'permission' => '域名权限', 'log' => '日志'];

    public static function offer(bool $secure): bool
    {
        return self::activationKey($secure) !== null;
    }

    public static function handle(string $method, bool $secure): void
    {
        if ($method === 'GET' && isset($_SESSION['migration_result'])) {
            $result = $_SESSION['migration_result'];
            unset($_SESSION['migration_result']);
            render('migrate', '迁移完成', ['result' => $result, 'labels' => self::COUNTS]);
            return;
        }

        $key = self::activationKey($secure);
        if ($key === null) throw new Problem('页面不存在。', 404);

        $folder = '';
        $error = null;
        if ($method === 'POST') {
            verifyCsrf();
            try {
                $submitted = $_POST['migration_key'] ?? '';
                if (!is_string($submitted) || strlen($submitted) > 128 || !hash_equals($key, $submitted)) {
                    throw new Problem('迁移密钥有误，请核对 storage/migration.key。', 403);
                }

                $folder = textValue($_POST, 'source');
                $absolute = PHP_OS_FAMILY === 'Windows'
                    ? preg_match('~^[A-Za-z]:[\\\\/]~D', $folder)
                    : str_starts_with($folder, '/');
                if (!$absolute || strlen($folder) > 2048 || preg_match('/[\x00-\x1F\x7F]/D', $folder)) {
                    throw new Problem('请填写旧版在服务器上的绝对目录。');
                }
                $source = @realpath($folder);
                if ($source === false || !is_dir($source)) throw new Problem('PHP 无法读取此目录，请检查路径和读取权限。');

                $_SESSION['migration_result'] = LegacyImport::mysql(LegacySettings::load($source));
                go(href('/migrate'));
            } catch (Problem $e) {
                http_response_code($e->status);
                $error = $e->getMessage();
            } catch (PDOException $e) {
                http_response_code(502);
                $error = '迁移失败。请检查旧库连通性、表前缀和 SQLite 目录权限。';
                error_log('DNSMgr Lite migration: SQLSTATE ' . (string) $e->getCode());
            }
        }

        render('migrate', '迁移旧版数据', ['source' => $folder, 'error' => $error]);
    }

    private static function activationKey(bool $secure): ?string
    {
        $loopbackPreview = PHP_SAPI === 'cli-server'
            && in_array($_SERVER['SERVER_NAME'] ?? '', ['127.0.0.1', '::1'], true)
            && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
        if (!$secure && !$loopbackPreview) return null;

        $path = dirname(__DIR__, 2) . '/storage/migration.key';
        if (!is_file($path) || !is_readable($path)) return null;
        $content = @file_get_contents($path, false, null, 0, 132);
        if ($content === false) return null;
        $key = trim($content, "\r\n");
        if (!preg_match('/^[A-Za-z0-9_-]{32,128}$/D', $key) || strlen($content) >= 132) return null;

        $target = Store::defaultPath();
        if (is_file($target)) {
            $db = Store::open();
            if ($db->one("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'user'")
                && $db->one('SELECT 1 FROM user LIMIT 1')) {
                return null;
            }
        }
        return $key;
    }
}
