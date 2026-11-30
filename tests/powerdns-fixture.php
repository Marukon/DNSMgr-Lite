<?php
declare(strict_types=1);

// Only used by tests in a loopback server, out of the application's document root.
if (($_SERVER['HTTP_X_API_KEY'] ?? '') !== 'test-api-key') {
    http_response_code(401);
    exit;
}
header('Content-Type: application/json');
$file = getenv('TEST_ZONE_STATE');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$base = '/api/v1/servers/localhost/zones';
if ($path === $base && $method === 'GET') {
    echo json_encode([['id' => 'example.test.', 'name' => 'example.test.']]);
    exit;
}
if ($path !== "$base/example.test.") {
    http_response_code(404);
    echo '{"error":"Unknown zone"}';
    exit;
}
$rrsets = file_exists($file) ? json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [
    ['name'=>'www.example.test.', 'type'=>'A', 'ttl'=>300,
        'records'=>[['content'=>'192.0.2.10','disabled'=>false]], 'comments'=>[]],
    ['name'=>'mail.example.test.', 'type'=>'A', 'ttl'=>600,
        'records'=>[['content'=>'192.0.2.20','disabled'=>false]], 'comments'=>[]],
];
if ($method === 'GET') {
    // Reverse order on alternating reads so positional IDs cannot pass unnoticed.
    echo json_encode(['rrsets' => (int) ($_SERVER['REQUEST_TIME_FLOAT'] * 1000) % 2 === 0 ? array_reverse($rrsets) : $rrsets]);
    exit;
}
if ($method !== 'PATCH') {
    http_response_code(405);
    exit;
}
$changes = json_decode(file_get_contents('php://input'), true, flags: JSON_THROW_ON_ERROR)['rrsets'];
foreach ($changes as $change) {
    foreach ($rrsets as $index => $rrset) {
        if ($rrset['name'] === $change['name'] && $rrset['type'] === $change['type']) {
            $change['comments'] ??= $rrset['comments'];
            unset($rrsets[$index]);
        }
    }
    if ($change['changetype'] === 'REPLACE') {
        $change['comments'] ??= [];
        foreach ($change['records'] as $record) {
            if (array_keys($record) !== ['content', 'disabled']) {
                http_response_code(422);
                echo '{"error":"Unexpected record fields"}';
                exit;
            }
        }
        unset($change['changetype']);
        $rrsets[] = $change;
    }
}
file_put_contents($file, json_encode(array_values($rrsets), JSON_THROW_ON_ERROR));
http_response_code(204);
