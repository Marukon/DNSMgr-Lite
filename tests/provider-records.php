<?php
declare(strict_types=1);

use app\lib\client\Aliyun;
use app\lib\client\BaiduCloud;
use app\lib\client\TencentCloud;
use app\lib\dns\aliyun as AliyunDns;
use app\lib\dns\baidu;
use app\lib\dns\dnspod;
use app\lib\dns\huawei;

$pod = new dnspod(['SecretId' => 'fixture', 'SecretKey' => 'fixture', 'domain' => 'example.test']);
$podClient = new class extends TencentCloud {
    public array $calls = [];

    public function __construct() {}

    public function request($action, $param)
    {
        $this->calls[] = [$action, $param];
        return [
            'RecordCountInfo' => ['TotalCount' => 1],
            'RecordList' => [[
                'RecordId' => 21, 'Name' => '@', 'Type' => 'A', 'Value' => '192.0.2.21',
                'LineId' => '0', 'TTL' => 600, 'MX' => 0, 'Status' => 'ENABLE',
                'Weight' => null, 'Remark' => '', 'UpdatedOn' => '2026-11-01 00:00:00',
            ]],
        ];
    }
};
(new ReflectionProperty($pod, 'client'))->setValue($pod, $podClient);
$result = $pod->getDomainRecords();
expect($result['total'] === 1 && $result['list'][0]['RecordId'] === 21, 'DNSPod lists DNS records');
[$action, $params] = $podClient->calls[0];
expect($action === 'DescribeRecordList' && $params['Domain'] === 'example.test', 'DNSPod default list request');
$pod->getDomainRecords(2, 25, '192.0.2', null, '192.0.2.21', 'A', '0', '0', 'UpdateTime', 'desc');
[$action, $params] = $podClient->calls[1];
expect($action === 'DescribeRecordFilterList' && $params['RecordStatus'] === ['DISABLE'] &&
    $params['RecordValue'] === '192.0.2.21' && $params['Offset'] === 25 &&
    $params['SortField'] === 'updated_on' && $params['SortType'] === 'DESC', 'DNSPod retains filter and sort inputs');

$pod->getDomainRecords(1, 15, null, null, null, null, null, null, 'TTL', 'asc');
[$action, $params] = $podClient->calls[2];
expect($action === 'DescribeRecordList' && $params['Limit'] === 15 && $params['SortField'] === 'ttl' &&
    $params['SortType'] === 'ASC', 'DNSPod sorts TTL across pages');

$ali = new AliyunDns(['AccessKeyId' => 'fixture', 'AccessKeySecret' => 'fixture', 'domain' => 'example.test']);
$aliClient = new class extends Aliyun {
    public array $params = [];

    public function __construct() {}

    public function request($param, $method = 'POST')
    {
        $this->params = $param;
        return ['TotalCount' => 1, 'DomainRecords' => ['Record' => [[
            'RecordId' => '42', 'DomainName' => 'example.test', 'RR' => '@', 'Type' => 'A',
            'Value' => '192.0.2.42', 'Line' => 'default', 'TTL' => 600, 'Status' => 'ENABLE',
        ]]]];
    }
};
(new ReflectionProperty($ali, 'client'))->setValue($ali, $aliClient);
$result = $ali->getDomainRecords(1, 20, '192.0.2', null, null, null, null, '1', 'Name');
expect($result['total'] === 1 && $result['list'][0]['RecordId'] === '42', 'Aliyun DNS lists DNS records');
expect($aliClient->params['Action'] === 'DescribeDomainRecords' && $aliClient->params['KeyWord'] === '192.0.2' &&
    $aliClient->params['Status'] === 'Enable' && $aliClient->params['OrderBy'] === 'RR', 'Aliyun DNS retains filter and sort inputs');

$hw = new huawei([
    'AccessKeyId' => 'fixture', 'SecretAccessKey' => 'fixture', 'domain' => 'example.test', 'domainid' => 'fixture-zone',
]);
$lines = $hw->getRecordLine();
expect(isset($lines['default_view']['name']) && array_key_exists('parent', $lines['default_view']),
    'Huawei DNS loads its local line catalog');

$bce = new baidu([
    'AccessKeyId' => 'fixture', 'SecretAccessKey' => 'fixture', 'domain' => 'example.test', 'domainid' => 'fixture-zone',
]);
$bceClient = new class extends BaiduCloud {
    public array $tokens = [];

    public function __construct() {}

    public function request($method, $path, $query = null, $params = null)
    {
        if ($method === 'GET') {
            return ['zones' => [['id' => 'fixture-zone', 'name' => 'example.test.']]];
        }
        $this->tokens[] = $query['clientToken'] ?? $params['clientToken'] ?? null;
        return ['ok' => true];
    }
};
(new ReflectionProperty($bce, 'client'))->setValue($bce, $bceClient);
expect((bool) $bce->addDomainRecord('@', 'A', '192.0.2.11'), 'Baidu DNS record add');
expect((bool) $bce->updateDomainRecord('51', '@', 'A', '192.0.2.12'), 'Baidu DNS record update');
expect((bool) $bce->deleteDomainRecord('51'), 'Baidu DNS record delete');
expect((bool) $bce->setDomainRecordStatus('51', '1'), 'Baidu DNS record enable');
expect($bce->addDomain('example.test') === ['id' => 'fixture-zone', 'name' => 'example.test'], 'Baidu DNS zone add');
expect(count($bceClient->tokens) === 5 && count(array_unique($bceClient->tokens)) === 5, 'Baidu request tokens are distinct');
foreach ($bceClient->tokens as $token) {
    expect(is_string($token) && preg_match('/^[a-f0-9]{32}$/D', $token) === 1, 'Baidu request token format');
}

echo "DNSPod and Aliyun record lists, Huawei lines and Baidu writes passed.\n";
