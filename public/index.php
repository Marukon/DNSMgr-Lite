<?php
declare(strict_types=1);

use app\Lite\Auth;
use app\Lite\Dns;
use app\Lite\MigrationWeb;
use app\Lite\Problem;
use app\Lite\Store;
use function app\Lite\{go, href, render, reply, verifyCsrf};

require dirname(__DIR__) . '/app/Lite/bootstrap.php';
require dirname(__DIR__) . '/app/Lite/web.php';
require dirname(__DIR__) . '/app/Lite/batch.php';

ini_set('display_errors', '0');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$route = $_GET['r'] ?? parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!is_string($route) || $route === '/index.php') $route = '/';
$method = $_SERVER['REQUEST_METHOD'];
$api = str_starts_with($route, '/api/');
$recordDialog = $route === '/record/edit' && ($_GET['dialog'] ?? '') === '1';
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$secure = $secure || str_starts_with((string) getenv('DNSMGR_BASE_URL'), 'https://');
$user = null;
$startSession = static function () use ($secure): void {
    session_name('dnsmgr_lite');
    if (ini_get('session.save_handler') === 'files') {
        $sessionDir = getenv('DNSMGR_SESSION_PATH') ?: dirname(Store::defaultPath()) . '/sessions';
        if ((is_dir($sessionDir) || (!file_exists($sessionDir) && @mkdir($sessionDir, 0700, true))) && is_writable($sessionDir)) {
            session_save_path($sessionDir);
        }
    }
    if (!session_start(['use_strict_mode' => true, 'use_only_cookies' => true,
        'cookie_lifetime' => 31536000, 'gc_maxlifetime' => 31536000,
        'cookie_httponly' => true, 'cookie_samesite' => 'Lax', 'cookie_secure' => $secure])) {
        throw new Problem('会话存储不可用，请检查 PHP session.save_path 的写入权限。', 503);
    }
};

try {
    if ($route === '/migrate') {
        if (!in_array($method, ['GET', 'POST'], true)) throw new Problem('不支持此请求方法。', 405);
        $startSession();
        MigrationWeb::handle($method, $secure);
        return;
    }
    if ($route === '/' && $method === 'GET' && MigrationWeb::offer($secure)) go(href('/migrate'));

    $db = Store::open();
    $auth = new Auth($db);
    $dns = new Dns($db, $auth);
    if ($api) {
        if ($method !== 'POST') throw new Problem('此接口仅接受 POST。', 405);
        require dirname(__DIR__) . '/app/Lite/api.php';
        exit;
    }
    $startSession();
    $user = $auth->sessionUser();
    if (!in_array($method, ['GET', 'POST'], true)) throw new Problem('不支持此请求方法。', 405);
    if ($method === 'POST') verifyCsrf();
    require dirname(__DIR__) . '/app/Lite/panel.php';
} catch (Problem $e) {
    if ($api) reply(['code' => -1, 'msg' => $e->getMessage()], $e->status === 422 || $e->status === 502 ? 200 : $e->status);
    if ($recordDialog) reply(['error' => $e->getMessage()], $e->status);
    http_response_code($e->status);
    render('error', '操作未完成', ['message' => $e->getMessage(), 'user' => $user, 'route' => $route]);
} catch (Throwable $e) {
    // 避免在 HTTP 响应或生产日志里回显凭据及上游请求 URL。
    error_log('DNSMgr Lite: ' . get_class($e) . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    if ($api) reply(['code' => -1, 'msg' => '面板暂时无法处理此请求。'], 500);
    if ($recordDialog) reply(['error' => '请求未完成，请检查后再试。'], 500);
    http_response_code(500);
    $message = $e instanceof RuntimeException && str_starts_with($e->getMessage(), '尚未初始化。')
        ? '请先在服务器执行 php bin/dnsmgr.php init 用户名。'
        : '请检查服务器错误日志；确认操作结果后再重试。';
    render('error', '面板暂不可用', ['message' => $message, 'user' => $user]);
}
