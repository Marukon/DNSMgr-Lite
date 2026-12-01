<?php
declare(strict_types=1);

use app\lib\DnsHelper;
use app\lib\TOTP;
use app\Lite\Auth;
use app\Lite\Dns;
use app\Lite\Problem;
use function app\Lite\{batch, go, href, intValue, render, textValue};

$post = $method === 'POST';
$data = $_POST;
$page = intValue($_GET, 'page', 1, 1, 1000000);
$word = textValue($_GET, 'q');
$id = intValue($_GET, 'id', 0, 0, PHP_INT_MAX);
$view = static function (string $name, string $title, array $data = []) use (&$user, $route): void {
    render($name, $title, $data + ['user' => $user, 'route' => $route]);
};
if ($route === '/login') {
    if ($user && !isset($user['only_domain'])) go(href('/'));
    $error = null;
    if ($post) {
        try {
            $password = $data['password'] ?? '';
            if (!is_string($password)) throw new Problem('参数格式有误。');
            $auth->login(textValue($data, 'username'), $password, textValue($data, 'code'), Auth::clientIp());
            go(href('/'));
        } catch (Problem $e) {
            http_response_code($e->status);
            $error = $e->getMessage();
        }
    }
    $view('login', '登录', compact('error'));
    return;
}
if ($route === '/quicklogin' && !$post) {
    $did = $auth->redeem(textValue($_GET, 'token'));
    go(href('/records', ['id' => $did]));
}
if (!$user) go(href('/login'));
if ($route === '/logout' && $post) {
    $_SESSION = [];
    session_regenerate_id(true);
    go(href('/login'));
}

$admin = $auth->admin($user);
$providers = DnsHelper::getList();
$roles = ['/accounts', '/account/edit', '/account/remove', '/zone/import', '/zone/edit', '/people'];
if (in_array($route, $roles, true) && !$admin) throw new Problem('只有管理员可进入此页面。', 403);
$size = 25;

switch ($route) {
    case '/':
    case '/domain':
        $aid = intValue($_GET, 'aid', 0, 0, PHP_INT_MAX);
        $result = $dns->zones($user, $word, ($page - 1) * $size, $size, $aid);
        $accounts = $db->all('SELECT DISTINCT a.id, a.type, a.name FROM account a JOIN domain d ON d.aid = a.id ORDER BY a.id');
        $view('zones', '域名', compact('result', 'word', 'aid', 'accounts', 'page', 'size', 'admin', 'providers'));
        return;

    case '/accounts':
        $accounts = $db->all('SELECT id, type, name, remark, (SELECT count(*) FROM domain WHERE aid = account.id) AS zones FROM account ORDER BY id');
        $view('accounts', 'DNS 账户', compact('accounts', 'providers'));
        return;

    case '/account/edit':
        $account = $id ? $dns->account($id) : null;
        $type = $account['type'] ?? textValue($_GET, 'type');
        $provider = $providers[$type] ?? throw new Problem('请选择一个 DNS 平台。');
        if ($post) {
            if (textValue($data, 'intent') === 'test' && $account) {
                $model = $dns->model($account);
                if (!$model->check()) throw new Problem('连接未通过，请检查凭据、权限和网络。', 502);
                go(href('/account/edit', ['id' => $id]), '连接测试通过。');
            }
            $aid = $dns->saveAccount($id, $data + ['type' => $type]);
            go(href($id ? '/accounts' : '/zone/import', $id ? [] : ['id' => $aid]), 'DNS 账户已保存。');
        }
        $config = $account ? json_decode($account['config'], true, flags: JSON_THROW_ON_ERROR) : [];
        $view('account-edit', $id ? '编辑 DNS 账户' : '添加 DNS 账户', compact('account', 'type', 'provider', 'config', 'id'));
        return;

    case '/account/remove':
        $account = $dns->account($id);
        if ($post) {
            if ($db->one('SELECT 1 FROM domain WHERE aid = ?', [$id])) throw new Problem('请先移除此账户下的域名。', 409);
            $db->run('DELETE FROM account WHERE id = ?', [$id]);
            $db->run('DELETE FROM cache WHERE scope LIKE ?', [$id . ':%']);
            go(href('/accounts'), '账户已移除。');
        }
        $view('confirm', '移除 DNS 账户', ['message' => '将移除本地凭据：' . $account['name'] . '。', 'confirm' => '移除账户',
            'target' => href('/account/remove', ['id' => $id]), 'back' => href('/accounts')]);
        return;

    case '/zone/import':
        $account = $dns->account($id);
        $provider = $providers[$account['type']];
        $result = null;
        $error = null;
        $known = array_column($db->all('SELECT name FROM domain WHERE aid = ?', [$id]), 'name');
        if ($post) {
            $mode = textValue($data, 'mode');
            if ($mode === 'select') {
                $selected = $data['selected'] ?? [];
                $snapshot = $db->cache('import:' . $user['id'] . ':' . $id, textValue($data, 'choices'));
                if (!is_array($snapshot) || !is_array($selected) || !$selected || count($selected) > $size) {
                    throw new Problem('请选择域名；若列表已失效，请刷新后重试。');
                }
                $db->pdo->beginTransaction();
                try {
                    $count = 0;
                    $seen = [];
                    foreach ($selected as $key) {
                        if (!is_string($key) || !preg_match('/^[0-9]+$/D', $key) || !isset($snapshot[$key])) throw new Problem('域名选项无效。');
                        if (isset($seen[$key])) continue;
                        $seen[$key] = true;
                        $item = $snapshot[$key];
                        if (in_array(Dns::domainName($item['Domain']), $known, true)) continue;
                        $dns->attach($account, $item['Domain'], (string) $item['DomainId'], (int) ($item['RecordCount'] ?? 0));
                        $count++;
                    }
                    $db->pdo->commit();
                } catch (Throwable $e) {
                    $db->pdo->rollBack();
                    throw $e;
                }
                go(href('/'), "已导入 $count 个域名。");
            }
            if (!in_array($mode, ['manual', 'create'], true)) throw new Problem('域名添加方式无效。');
            $dns->attach($account, textValue($data, 'name'), textValue($data, 'thirdid'), 0, $mode === 'create');
            go(href('/'), '域名已添加。');
        }
        $choices = '';
        if (isset($_GET['browse'])) {
            try {
                $result = $dns->available($account, $word, $page);
                $choices = bin2hex(random_bytes(16));
                $db->run('DELETE FROM cache WHERE expires <= ?', [time()]);
                $db->cache('import:' . $user['id'] . ':' . $id, $choices, array_values($result['list']), 900);
            } catch (Problem $e) {
                $error = $e->getMessage();
            }
        }
        $view('import', '添加域名', compact('account', 'provider', 'result', 'error', 'word', 'known', 'page', 'size', 'choices', 'id'));
        return;

    case '/zone/edit':
        $zone = $dns->zone($user, $id);
        if ($post) {
            if (textValue($data, 'intent') === 'remove') {
                $db->run('DELETE FROM domain WHERE id = ?', [$id]);
                $db->run('DELETE FROM cache WHERE scope = ?', [$zone['aid'] . ':' . $id]);
                go(href('/'), '域名已从面板移除；厂商侧解析保持原样。');
            }
            $db->run('UPDATE domain SET remark = ?, is_hide = ?, is_sso = ? WHERE id = ?',
                [textValue($data, 'remark'), isset($data['hidden']) ? 1 : 0, isset($data['sso']) ? 1 : 0, $id]);
            go(href('/'), '域名设置已保存。');
        }
        $view('zone-edit', '域名设置', compact('zone', 'id'));
        return;

    case '/records':
    case '/record/edit':
    case '/record/batch':
        require __DIR__ . '/records-panel.php';
        return;

    case '/profile':
    case '/people':
    case '/log':
        require __DIR__ . '/access-panel.php';
        return;
}
throw new Problem('页面不存在。', 404);
