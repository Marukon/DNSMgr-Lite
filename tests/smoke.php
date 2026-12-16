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

$old->exec("INSERT INTO user(id,username,password,level) VALUES (11,'member','hash',1);
INSERT INTO domain(id,aid,name,thirdid,addtime) VALUES
    (40,21,'_Svc.Example.Test.','provider-svc','2026-11-01'),
    (41,21,'.','.','2026-11-01'),
    (42,21,'*.edge.test.','provider-wildcard','2026-11-01'),
    (43,21,'BÜCHER.TEST.','xn--bcher-kva.test.','2026-11-01');
INSERT INTO permission VALUES
    (11,'_Svc.Example.Test.'), (11,'*.edge.test.'), (11,'*'), (11,'deleted.test.');");
$target = new Store(new PDO('sqlite::memory:'));
$target->pdo->exec($schema);
$count = LegacyImport::run($target, $old, '');
expect($count['domain'] === 5 && $count['permission'] === 3 && $count['skipped_permissions'] === 2, 'legacy zone and permission counts');
expect($target->one('SELECT name,thirdid FROM domain WHERE id=40') === ['name'=>'_svc.example.test','thirdid'=>'provider-svc'], 'legacy labels and provider IDs');
expect($target->one('SELECT name FROM domain WHERE id=41')['name'] === '.', 'root zone');
expect($target->one('SELECT name FROM domain WHERE id=43')['name'] === 'xn--bcher-kva.test', 'IDN normalization');
$auth = new app\Lite\Auth($target);
$member = $target->one('SELECT * FROM user WHERE id=11');
expect($auth->allowed($member, '_svc.example.test'), 'legacy permission still applies');
expect($auth->allowed($member, '*.edge.test'), 'wildcard syntax is preserved literally');
expect(!$auth->allowed($member, 'foo.edge.test') && !$auth->allowed($member, '.'), 'wildcard is never treated as a permission pattern');
try {
    app\Lite\Dns::domainName('_svc.example.test');
    throw new RuntimeException('adding new domains should retain hostname validation');
} catch (Problem) {
}
$old->exec("INSERT INTO domain(id,aid,name,thirdid,addtime)
    VALUES (51,21,'https://example.test','wrong','2026-11-01');");
$empty = new Store(new PDO('sqlite::memory:'));
$empty->pdo->exec($schema);
try {
    LegacyImport::run($empty, $old, '');
    throw new RuntimeException('non-DNS input must fail');
} catch (Problem $e) {
    expect(str_contains($e->getMessage(), 'domain 的域名记录 ID 51'), 'reports source table and old row ID');
    expect(str_contains($e->getMessage(), '20 个字节'), 'reports stored name length');
    expect($empty->one('SELECT count(*) AS n FROM user')['n'] === 0, 'rolls back prior tables on malformed zone');
}
echo "Legacy DNS zone names, literal permissions, stale permissions and malformed-zone rollback passed.\n";

foreach (['123456.test', '123456.TEST.', '123456.789'] as $numericZone) {
    expect(app\Lite\Dns::zoneName($numericZone) === strtolower(rtrim($numericZone, '.')), 'numeric ASCII zone is accepted');
}
expect(app\Lite\Dns::zoneName("123456.test\t") === null, 'control characters still invalid');
expect(app\Lite\Dns::zoneName('123456..test') === null, 'empty label still invalid');
echo "Numeric ASCII zones and malformed-label rejection passed.\n";

$legacySchema = preg_replace('/^\s*sort_order\b[^\r\n]*\r?\n/m', '', $schema);
$sortDb = new Store(new PDO('sqlite::memory:'));
$sortDb->pdo->exec($legacySchema);
$sortDb->pdo->exec("INSERT INTO user(id,username,password,level) VALUES(1,'admin','hash',2);
INSERT INTO account(id,type,name,config,addtime) VALUES(1,'powerdns','p1','{}','2026-11-01');
INSERT INTO domain(id,aid,name,thirdid,addtime) VALUES
    (1,1,'zeta.test','z','2026-11-01'),
    (2,1,'alpha.test','a','2026-11-01'),
    (3,1,'mid.test','m','2026-11-01');");
$sortDns = new app\Lite\Dns($sortDb, new app\Lite\Auth($sortDb));
$adminUser = $sortDb->one('SELECT * FROM user WHERE id = 1');
expect(array_column($sortDns->zones($adminUser, '', 0, 25)['rows'], 'name') === ['alpha.test', 'mid.test', 'zeta.test'], 'default alphabetical zone order');
$sortDns->saveZoneOrder(['1', '3', '2']);
expect(array_column($sortDns->zones($adminUser, '', 0, 25)['rows'], 'name') === ['zeta.test', 'mid.test', 'alpha.test'], 'custom zone order');
$sortDns->attach(['id' => 1, 'type' => 'powerdns'], 'beta.test', 'b');
expect(array_column($sortDns->zones($adminUser, '', 0, 25)['rows'], 'name') === ['zeta.test', 'mid.test', 'alpha.test', 'beta.test'], 'newly attached zone appends after custom order');
$sortDns->resetZoneOrder();
expect(array_column($sortDns->zones($adminUser, '', 0, 25)['rows'], 'name') === ['alpha.test', 'beta.test', 'mid.test', 'zeta.test'], 'reset restores alphabetical order');
echo "Custom domain sort order and schema upgrade passed.\n";

require __DIR__ . '/provider-records.php';
