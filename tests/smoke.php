<?php
declare(strict_types=1);

use app\lib\DnsHelper;
use app\lib\DnsInterface;
use app\Lite\LegacyImport;
use app\Lite\Problem;
use app\Lite\Store;

require dirname(__DIR__) . '/app/Lite/bootstrap.php';
require dirname(__DIR__) . '/app/Lite/web.php';

function expect(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$schema = file_get_contents(dirname(__DIR__) . '/app/Lite/schema.sql');
$db = new Store(new PDO('sqlite::memory:'));
$db->pdo->exec($schema);
$dns = new app\Lite\Dns($db, new app\Lite\Auth($db));

foreach (DnsHelper::getList() as $key => $definition) {
    $config = ['domain' => 'example.test', 'domainid' => '1'];
    foreach ($definition['config'] as $field => $settings) {
        $config[$field] = (string) ($settings['value'] ?? 'https://example.test');
    }
    expect($dns->model(['id' => 1, 'type' => $key, 'config' => json_encode($config)]) instanceof DnsInterface, 'adapter: ' . $key);
}
echo 'Loaded ' . count(DnsHelper::getList()) . " provider adapters.\n";

$old = new PDO('sqlite::memory:');
$old->exec($schema);
$old->exec("INSERT INTO user(id,username,password,level,is_api,apikey,totp_open,totp_secret) VALUES(10,'owner','hash',2,1,'sample',1,'secret');
INSERT INTO account(id,type,name,config,addtime) VALUES(21,'powerdns','provider','{}','2026-11-01');
INSERT INTO domain(id,aid,name,thirdid,addtime,is_sso) VALUES(37,21,'Example.Test.','example.test.','2026-11-01',1);
INSERT INTO permission VALUES(10,'Example.Test.');
INSERT INTO log(uid,action,domain,addtime) VALUES(10,'test','example.test','2026-11-01');");
$count = LegacyImport::run($db, $old, '');
expect(array_sum($count) === 5, 'migration count');
expect($db->one('SELECT id, name, is_sso FROM domain') === ['id' => 37, 'name' => 'example.test', 'is_sso' => 1], 'preserves zone IDs and quick login flag');
expect($db->one('SELECT id, apikey, totp_open FROM user') === ['id' => 10, 'apikey' => 'sample', 'totp_open' => 1], 'preserves auth configuration');
try {
    LegacyImport::run($db, $old, '');
    throw new RuntimeException('nonempty migration must fail');
} catch (Problem $e) {
    expect($db->one('SELECT count(*) AS n FROM domain')['n'] === 1, 'nonempty protection');
}
echo "Migration data mapping and nonempty protection passed.\n";
