<?php
declare(strict_types=1);

namespace app\Lite;

function textValue(array $data, string $key, string $default = ''): string
{
    $value = $data[$key] ?? $default;
    if (!is_scalar($value)) throw new Problem('参数格式有误：' . $key);
    return trim((string) $value);
}

function intValue(array $data, string $key, int $default, int $min, int $max): int
{
    $value = textValue($data, $key, (string) $default);
    $result = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($result === false) throw new Problem("请输入 $min–$max 之间的整数：$key");
    return $result;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function href(string $path, array $query = []): string
{
    return '/index.php?' . http_build_query(['r' => $path] + $query, '', '&', PHP_QUERY_RFC3986);
}

function queryFields(array $query): void
{
    foreach ($query as $name => $value) {
        echo '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
}

function assetUrl(string $file): string
{
    return '/' . $file . '?v=' . filemtime(dirname(__DIR__, 2) . '/public/' . $file);
}

function absoluteUrl(string $relative): string
{
    $base = getenv('DNSMGR_BASE_URL');
    if (!$base) throw new Problem('生成对接链接前，请设置 DNSMGR_BASE_URL。', 409);
    return rtrim($base, '/') . $relative;
}

function go(string $target, ?string $status = null): never
{
    if ($status !== null) $_SESSION['notice'] = $status;
    header('Location: ' . $target, true, 303);
    exit;
}

function reply(array $body, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">';
}

function verifyCsrf(): void
{
    if (!hash_equals(csrf(), textValue($_POST, 'csrf'))) {
        throw new Problem('表单已失效，请刷新页面后重试。', 403);
    }
}

function render(string $view, string $title, array $data = []): void
{
    $notice = $_SESSION['notice'] ?? null;
    unset($_SESSION['notice']);
    extract($data, EXTR_SKIP);
    $folder = dirname(__DIR__) . '/Lite/views';
    require $folder . '/layout.php';
}

function tablePages(string $route, array $query, int $page, int $total, int $size): void
{
    if ($page <= 1 && $total <= $size) return;
    echo '<nav aria-label="分页" class="pagination">';
    if ($page > 1) echo '<a href="' . e(href($route, ['page' => $page - 1] + $query)) . '">上一页</a>';
    echo '<span>第 ' . $page . ' 页</span>';
    if ($total > $page * $size) echo '<a href="' . e(href($route, ['page' => $page + 1] + $query)) . '">下一页</a>';
    echo '</nav>';
}
