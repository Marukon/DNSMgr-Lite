<?php

namespace app\lib\dns;

use app\lib\DnsInterface;
use Exception;

class powerdns implements DnsInterface
{
    private $url;
    private $apikey;
    private $server_id = 'localhost';
    private $error;
    private $domain;
    private $domainid;
    private $proxy;

    function __construct($config)
    {
        $this->url = 'http://' . $config['ip'] . ':' . $config['port'] . '/api/v1';
        $this->apikey = $config['apikey'];
        $this->proxy = isset($config['proxy']) ? $config['proxy'] == 1 : false;
        $this->domain = $config['domain'];
        $this->domainid = $config['domainid'];
    }

    public function getError()
    {
        return $this->error;
    }

    public function check()
    {
        if ($this->getDomainList() !== false) {
            return true;
        }
        return false;
    }

    //获取域名列表
    public function getDomainList($KeyWord = null, $PageNumber = 1, $PageSize = 20)
    {
        $data = $this->send_reuqest('GET', '/servers/' . $this->server_id . '/zones');
        if (is_array($data)) {
            $list = [];
            foreach ($data as $row) {
                if (!isNullOrEmpty($KeyWord) && stripos($row['name'], $KeyWord) === false) continue;
                $list[] = [
                    'DomainId' => $row['id'],
                    'Domain' => rtrim($row['name'], '.'),
                    'RecordCount' => 0,
                ];
            }
            return ['total' => count($list), 'list' => $list];
        }
        return false;
    }

    //获取解析记录列表
    public function getDomainRecords($PageNumber = 1, $PageSize = 20, $KeyWord = null, $SubDomain = null, $Value = null, $Type = null, $Line = null, $Status = null)
    {
        $data = $this->send_reuqest('GET', '/servers/' . $this->server_id . '/zones/' . $this->domainid);
        if ($data) {
            $list = [];
            foreach ($data['rrsets'] as &$row) {
                $name = $row['name'] == $this->domainid ? '@' : str_replace('.' . $this->domainid, '', $row['name']);
                $row['host'] = $name;
                $row['id'] = substr(hash('sha256', $row['name'] . "\0" . $row['type']), 0, 32);
                foreach ($row['records'] as &$record) {
                    $record['id'] = substr(hash('sha256', $record['content']), 0, 32);
                    $remark = !empty($row['comments']) ? $row['comments'][0]['content'] : null;
                    $value = $record['content'];
                    if ($row['type'] == 'MX') list($record['mx'], $value) = explode(' ', $record['content']);
                    $list[] = [
                        'RecordId' => $row['id'] . '_' . $record['id'],
                        'Domain' => $this->domain,
                        'Name' => $name,
                        'Type' => $row['type'],
                        'Value' => $value,
                        'Line' => 'default',
                        'TTL' => $row['ttl'],
                        'MX' => isset($record['mx']) ? $record['mx'] : null,
                        'Status' => $record['disabled'] ? '0' : '1',
                        'Weight' => null,
                        'Remark' => $remark,
                        'UpdateTime' => null,
                    ];
                }
            }
            cache('powerdns_' . $this->domainid, $data['rrsets'], 86400);
            if (!isNullOrEmpty($SubDomain)) {
                $list = array_values(array_filter($list, function ($v) use ($SubDomain) {
                    return strcasecmp($v['Name'], $SubDomain) === 0;
                }));
            } else {
                if (!isNullOrEmpty($KeyWord)) {
                    $list = array_values(array_filter($list, function ($v) use ($KeyWord) {
                        return strpos($v['Name'], $KeyWord) !== false || strpos($v['Value'], $KeyWord) !== false;
                    }));
                }
                if (!isNullOrEmpty($Value)) {
                    $list = array_values(array_filter($list, function ($v) use ($Value) {
                        return $v['Value'] == $Value;
                    }));
                }
                if (!isNullOrEmpty($Type)) {
                    $list = array_values(array_filter($list, function ($v) use ($Type) {
                        return $v['Type'] == $Type;
                    }));
                }
                if (!isNullOrEmpty($Status)) {
                    $list = array_values(array_filter($list, function ($v) use ($Status) {
                        return $v['Status'] == $Status;
                    }));
                }
            }
            return ['total' => count($list), 'list' => $list];
        }
        return false;
    }

    //获取子域名解析记录列表
    public function getSubDomainRecords($SubDomain, $PageNumber = 1, $PageSize = 20, $Type = null, $Line = null)
    {
        return $this->getDomainRecords($PageNumber, $PageSize, null, $SubDomain, null, $Type, $Line);
    }

    //获取解析记录详细信息
    public function getDomainRecordInfo($RecordId)
    {
        return false;
    }

    //添加解析记录
    public function addDomainRecord($Name, $Type, $Value, $Line = 'default', $TTL = 600, $MX = 1, $Weight = null, $Remark = null)
    {
        if ($Type == 'TXT' && substr($Value, 0, 1) != '"') $Value = '"' . $Value . '"';
        if (in_array($Type, ['CNAME', 'MX', 'ALIAS'], true) && substr($Value, -1) != '.') $Value .= '.';
        if ($Type == 'MX') $Value = intval($MX) . ' ' . $Value;
        if ($this->getDomainRecords() === false) return false;
        $records = [];
        $rrsets = cache('powerdns_' . $this->domainid);
        if ($rrsets) {
            $rrsets_filter = array_filter($rrsets, function ($row) use ($Name, $Type) {
                return $row['host'] == $Name && $row['type'] == $Type;
            });
            if (!empty($rrsets_filter)) {
                $rrset = $rrsets_filter[array_key_first($rrsets_filter)];
                $records = $rrset['records'];
                $records_filter = array_filter($records, function ($record) use ($Value) {
                    return $record['content'] == $Value;
                });
                if (!empty($records_filter)) {
                    $this->setError('已存在相同记录');
                    return false;
                }
            }
        }
        $records[] = ['content' => $Value, 'disabled' => false];
        return $this->rrset_replace($Name, $Type, $TTL, $records, $Remark);
    }

    //修改解析记录
    public function updateDomainRecord($RecordId, $Name, $Type, $Value, $Line = 'default', $TTL = 600, $MX = 1, $Weight = null, $Remark = null)
    {
        if ($Type == 'TXT' && substr($Value, 0, 1) != '"') $Value = '"' . $Value . '"';
        if (in_array($Type, ['CNAME', 'MX', 'ALIAS'], true) && substr($Value, -1) != '.') $Value .= '.';
        if ($Type == 'MX') $Value = intval($MX) . ' ' . $Value;
        if (!preg_match('/^([a-f0-9]{32})_([a-f0-9]{32})$/D', $RecordId, $match)) {
            $this->setError('记录 ID 已失效，请刷新解析列表。');
            return false;
        }
        [, $sourceId, $recordId] = $match;
        $rrsets = cache('powerdns_' . $this->domainid) ?? [];
        $source = $this->findRecord($rrsets, static fn ($item) => $item['id'] === $sourceId);
        $record = $source ? $this->findRecord($source['records'], static fn ($item) => $item['id'] === $recordId) : null;
        if ($record === null) {
            $this->setError('记录不存在，请刷新页面重试');
            return false;
        }
        $sameSet = $source['host'] === $Name && $source['type'] === $Type;
        $target = $this->findRecord($rrsets, static fn ($item) => $item['host'] === $Name && $item['type'] === $Type);
        $records = array_values(array_filter($target['records'] ?? [], static fn ($item) => !$sameSet || $item['id'] !== $recordId));
        foreach ($records as $existing) {
            if ($existing['content'] === $Value) {
                $this->setError('已存在相同记录');
                return false;
            }
        }
        $records[] = ['content' => $Value, 'disabled' => $record['disabled']];
        $changes = [$this->replacePayload($Name, $Type, $TTL, $records, $Remark)];
        if (!$sameSet) {
            $remaining = array_values(array_filter($source['records'], static fn ($item) => $item['id'] !== $recordId));
            $changes[] = $remaining
                ? $this->replacePayload($source['host'], $source['type'], $source['ttl'], $remaining)
                : ['name' => $source['name'], 'type' => $source['type'], 'changetype' => 'DELETE'];
        }
        return $this->send_reuqest('PATCH', '/servers/' . $this->server_id . '/zones/' . $this->domainid, ['rrsets' => $changes]);
    }

    private function findRecord(array $items, callable $matches): ?array
    {
        foreach ($items as $item) if ($matches($item)) return $item;
        return null;
    }

    //修改解析记录备注
    public function updateDomainRecordRemark($RecordId, $Remark)
    {
        return false;
    }

    //删除解析记录
    public function deleteDomainRecord($RecordId)
    {
        $rrsets = cache('powerdns_' . $this->domainid);
        if (!$rrsets) {
            $this->setError('记录不存在，请刷新页面重试');
            return false;
        }
        [$rrset_id, $record_id] = explode('_', $RecordId);
        $exist = false;
        $res = false;
        foreach ($rrsets as &$rrset) {
            if ($rrset['id'] == $rrset_id) {
                $records = $rrset['records'];
                foreach ($records as $i => &$record) {
                    if ($record['id'] == $record_id) {
                        $exist = true;
                        unset($records[$i]);
                        break;
                    }
                }
                if (!$exist) break;
                $records = array_values($records);
                if (!empty($records)) {
                    $res = $this->rrset_replace($rrset['host'], $rrset['type'], $rrset['ttl'], $records);
                } else {
                    $res = $this->rrset_delete($rrset['host'], $rrset['type']);
                }
                $rrset['records'] = $records;
                break;
            }
        }
        if (!$exist) {
            $this->setError('记录不存在，请刷新页面重试');
            return false;
        }
        cache('powerdns_' . $this->domainid, $rrsets, 86400);
        return $res;
    }

    //设置解析记录状态
    public function setDomainRecordStatus($RecordId, $Status)
    {
        $rrsets = cache('powerdns_' . $this->domainid);
        if (!$rrsets) {
            $this->setError('记录不存在，请刷新页面重试');
            return false;
        }
        [$rrset_id, $record_id] = explode('_', $RecordId);
        $exist = false;
        $res = false;
        foreach ($rrsets as &$rrset) {
            if ($rrset['id'] == $rrset_id) {
                $records = $rrset['records'];
                foreach ($records as &$record) {
                    if ($record['id'] == $record_id) {
                        $exist = true;
                        $record['disabled'] = $Status == '0';
                        break;
                    }
                }
                if (!$exist) break;
                $res = $this->rrset_replace($rrset['host'], $rrset['type'], $rrset['ttl'], $records);
                $rrset['records'] = $records;
                break;
            }
        }
        if (!$exist) {
            $this->setError('记录不存在，请刷新页面重试');
            return false;
        }
        cache('powerdns_' . $this->domainid, $rrsets, 86400);
        return $res;
    }

    //获取解析记录操作日志
    public function getDomainRecordLog($PageNumber = 1, $PageSize = 20, $KeyWord = null, $StartDate = null, $endDate = null)
    {
        return false;
    }

    //获取解析线路列表
    public function getRecordLine()
    {
        return ['default' => ['name' => '默认', 'parent' => null]];
    }

    //获取域名信息
    public function getDomainInfo()
    {
        return false;
    }

    //获取域名最低TTL
    public function getMinTTL()
    {
        return false;
    }

    public function addDomain($Domain)
    {
        if (substr($Domain, -1) != '.') {
            $Domain .= '.';
        }
        $param = [
            'name' => $Domain,
            'kind' => 'Native',
            'soa_edit_api' => 'INCREASE',
        ];
        $result = $this->send_reuqest('POST', '/servers/' . $this->server_id . '/zones', $param);
        if ($result) {
            return ['id' => $result['id'], 'name' => rtrim($result['name'], '.')];
        }
        return false;
    }

    private function rrset_replace($host, $type, $ttl, $records, $remark = null)
    {
        return $this->send_reuqest('PATCH', '/servers/' . $this->server_id . '/zones/' . $this->domainid,
            ['rrsets' => [$this->replacePayload($host, $type, $ttl, $records, $remark)]]);
    }

    private function replacePayload($host, $type, $ttl, $records, $remark = null): array
    {
        $name = $host == '@' ? $this->domainid : $host . '.' . $this->domainid;
        $rrset = [
            'name' => $name,
            'type' => $type,
            'ttl' => intval($ttl),
            'changetype' => 'REPLACE',
            'records' => array_map(static fn ($record) => ['content' => $record['content'], 'disabled' => $record['disabled']], $records),
        ];
        if ($remark !== null) {
            $rrset['comments'] = $remark === '' ? [] : [['account' => '', 'content' => $remark]];
        }
        return $rrset;
    }

    private function rrset_delete($host, $type)
    {
        $name = $host == '@' ? $this->domainid : $host . '.' . $this->domainid;
        $param = [
            'rrsets' => [
                [
                    'name' => $name,
                    'type' => $type,
                    'changetype' => 'DELETE',
                ]
            ],
        ];
        return $this->send_reuqest('PATCH', '/servers/' . $this->server_id . '/zones/' . $this->domainid, $param);
    }

    private function send_reuqest($method, $path, $params = null)
    {
        $url = $this->url . $path;
        $headers['X-API-Key'] = $this->apikey;
        $body = null;
        if ($method == 'GET' || $method == 'DELETE') {
            if ($params) {
                $url .= '?' . http_build_query($params);
            }
        } else {
            $body = json_encode($params);
            $headers['Content-Type'] = 'application/json';
        }
        try {
            $response = http_request($url, $body, null, null, $headers, $this->proxy, $method);
        } catch (Exception $e) {
            $this->setError($e->getMessage());
            return false;
        }

        $arr = json_decode($response['body'], true);
        if ($response['code'] < 400) {
            return is_array($arr) ? $arr : true;
        } elseif (isset($arr['error'])) {
            $this->setError($arr['error']);
            return false;
        } elseif (isset($arr['errors'])) {
            $this->setError(implode(',', $arr['errors']));
            return false;
        } else {
            $this->setError($response['body']);
            return false;
        }
    }

    private function setError($message)
    {
        $this->error = $message;
    }
}
