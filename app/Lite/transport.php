<?php
declare(strict_types=1);

use app\Lite\Store;

function isNullOrEmpty($value): bool
{
    return $value === null || $value === '';
}

function getMillisecond(): int
{
    return (int) round(microtime(true) * 1000);
}

function random($length): string
{
    return substr(bin2hex(random_bytes((int) ceil($length / 2))), 0, $length);
}

function curl_set_proxy(&$ch): void
{
    $proxy = getenv('DNSMGR_PROXY');
    if ($proxy === false || $proxy === '') {
        [$db] = adapter_scope();
        $proxy = $db->one("SELECT value FROM setting WHERE name = 'provider_proxy'")['value'] ?? '';
    }
    if ($proxy !== '') {
        curl_setopt($ch, CURLOPT_PROXY, $proxy);
    }
}

function http_request($url, $data = null, $referer = null, $cookie = null, $headers = null, $proxy = false, $method = null, $timeout = 10): array
{
    $responseHeaders = [];
    $ch = curl_init($url);
    $lines = [];
    foreach ($headers ?? [] as $key => $value) {
        $lines[] = is_int($key) ? $value : "$key: $value";
    }
    curl_setopt_array($ch, [
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => min(8, $timeout),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => 'DNSMgr-Lite/1.0',
        CURLOPT_PROXY => '',
        CURLOPT_CUSTOMREQUEST => $method ?? ($data !== null ? 'POST' : 'GET'),
        CURLOPT_HTTPHEADER => $lines,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
            if (str_starts_with($line, 'HTTP/')) {
                $responseHeaders = [];
            } elseif (str_contains($line, ':')) {
                [$key, $value] = explode(':', $line, 2);
                $responseHeaders[strtolower($key)][] = trim($value);
            }
            return strlen($line);
        },
    ]);
    if ($referer) curl_setopt($ch, CURLOPT_REFERER, $referer);
    if ($cookie) curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    if ($data !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($data) ? http_build_query($data) : $data);
    if ($proxy) curl_set_proxy($ch);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($body === false) throw new RuntimeException('连接 DNS 厂商失败（cURL ' . curl_errno($ch) . '）。');
    return ['code' => $status, 'body' => $body, 'headers' => $responseHeaders,
        'redirect_url' => $responseHeaders['location'][0] ?? ''];
}

function adapter_scope(?Store $store = null, ?string $scope = null): array
{
    static $current;
    if ($store !== null) {
        $current = [$store, $scope];
    }
    if (!$current) throw new LogicException('DNS adapter scope has not been initialized.');
    return $current;
}

function cache(string $key, mixed ...$write): mixed
{
    [$db, $scope] = adapter_scope();
    return $db->cache($scope, $key, ...$write);
}

function cache_delete(string $key): void
{
    [$db, $scope] = adapter_scope();
    $db->run('DELETE FROM cache WHERE scope = ? AND name = ?', [$scope, $key]);
}
