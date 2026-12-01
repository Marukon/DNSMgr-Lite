<?php
declare(strict_types=1);

use app\lib\TOTP;
use app\Lite\{Auth, Dns, Problem};
use function app\Lite\{go, href, textValue};

if ($route === '/profile') {
    if (isset($user['only_domain'])) throw new Problem('临时会话仅管理授权域名。', 403);
    if ($post) {
        $operation = textValue($data, 'operation');
        $current = $data['current'] ?? '';
        if (!is_string($current) || !password_verify($current, $user['password'])) throw new Problem('当前密码有误。', 403);
        $otp = textValue($data, 'otp');
        if ($user['totp_open'] && !TOTP::create($user['totp_secret'])->verify($otp, null, 1)) {
            throw new Problem('动态口令有误。', 403);
        }
        $uid = $user['id'];
        switch ($operation) {
            case 'password':
                $pass = $data['password'] ?? '';
                if (!is_string($pass)) throw new Problem('密码格式无效。');
                $db->run('UPDATE user SET password = ? WHERE id = ?', [Auth::password($pass), $uid]);
                session_regenerate_id(true);
                break;
            case 'rotate-api':
                if (!$user['is_api'] && !$admin) throw new Problem('请联系管理员开通 API。', 403);
                $db->run('UPDATE user SET apikey = ?, is_api = 1 WHERE id = ?', [bin2hex(random_bytes(16)), $uid]);
                break;
            case 'disable-api':
                $db->run('UPDATE user SET apikey = NULL, is_api = 0 WHERE id = ?', [$uid]);
                break;
            case 'totp-start':
                if ($user['totp_open']) throw new Problem('动态口令已启用。', 409);
                $_SESSION['totp_setup'] = TOTP::create()->getSecret();
                break;
            case 'totp-enable':
                $secret = $_SESSION['totp_setup'] ?? '';
                if (!$secret || !TOTP::create($secret)->verify($otp, null, 1)) throw new Problem('请填入验证器显示的 6 位数字。');
                $db->run('UPDATE user SET totp_open = 1, totp_secret = ? WHERE id = ?', [$secret, $uid]);
                unset($_SESSION['totp_setup']);
                break;
            case 'totp-disable':
                $db->run('UPDATE user SET totp_open = 0, totp_secret = NULL WHERE id = ?', [$uid]);
                break;
            default:
                throw new Problem('操作不受支持。');
        }
        go(href('/profile'), '安全设置已更新。');
    }
    $view('profile', '个人设置', ['setup' => $_SESSION['totp_setup'] ?? null, 'admin' => $admin]);
    return;
}
if ($route === '/people') {
    $person = $id ? $db->one('SELECT id, username, level, status, is_api FROM user WHERE id = ?', [$id]) : null;
    if ($id && !$person) throw new Problem('用户不存在。', 404);
    if ($person && (int) $person['level'] === 2) throw new Problem('管理员请在个人设置中管理账户。', 403);
    if ($post) {
        $username = textValue($data, 'username');
        if (!$username || mb_strlen($username) > 64) throw new Problem('请输入 1–64 字的用户名。');
        $existing = $db->one('SELECT id FROM user WHERE username = ? AND id <> ?', [$username, $id]);
        if ($existing) throw new Problem('此用户名已存在。', 409);
        $pass = $data['password'] ?? '';
        if (!is_string($pass)) throw new Problem('密码格式无效。');
        $hash = $pass === '' && $id ? null : Auth::password($pass);
        $domains = preg_split('/\R/', textValue($data, 'domains'), flags: PREG_SPLIT_NO_EMPTY);
        $picked = $data['domain_list'] ?? [];
        if (is_array($picked)) {
            foreach ($picked as $item) {
                if (is_string($item)) $domains[] = $item;
            }
        }
        $scopes = [];
        foreach ($domains as $domain) {
            if (trim($domain) === '') continue;
            $name = Dns::zoneName($domain);
            if ($name === null || !$db->one('SELECT 1 FROM domain WHERE name = ?', [$name])) {
                throw new Problem('未添加此域名：' . $domain);
            }
            $scopes[$name] = $name;
        }
        $api = isset($data['api']) ? 1 : 0;
        $enabled = isset($data['enabled']) ? 1 : 0;
        $db->pdo->beginTransaction();
        try {
            if (!$id) {
                $db->run('INSERT INTO user(username,password,level,status,is_api,apikey) VALUES(?,?,1,?,?,?)',
                    [$username, $hash, $enabled, $api, $api ? bin2hex(random_bytes(16)) : null]);
                $id = (int) $db->pdo->lastInsertId();
            } else {
                $db->run('UPDATE user SET username = ?, status = ?, is_api = ?, password = coalesce(?,password),
                    apikey = CASE WHEN ? = 1 THEN coalesce(apikey, ?) ELSE NULL END WHERE id = ?',
                    [$username, $enabled, $api, $hash, $api, bin2hex(random_bytes(16)), $id]);
                $db->run('DELETE FROM permission WHERE uid = ?', [$id]);
            }
            foreach ($scopes as $domain) $db->run('INSERT INTO permission VALUES (?,?)', [$id, $domain]);
            $db->pdo->commit();
        } catch (Throwable $e) {
            $db->pdo->rollBack();
            throw $e;
        }
        go(href('/people'), '用户权限已保存。');
    }
    $members = $db->all('SELECT id, username, level, status, is_api FROM user ORDER BY level DESC,id');
    $domains = $id ? array_column($db->all('SELECT domain FROM permission WHERE uid = ? ORDER BY domain', [$id]), 'domain') : [];
    $allDomains = array_column($db->all('SELECT name FROM domain ORDER BY name'), 'name');
    $view('people', '访问权限', compact('members', 'person', 'domains', 'allDomains', 'id'));
    return;
}
if (isset($user['only_domain'])) throw new Problem('临时会话仅管理授权域名。', 403);
$word = textValue($_GET, 'q');
$conditions = [];
$params = [];
if (!$admin) {
    $conditions[] = 'log.uid = ?';
    $params[] = $user['id'];
}
if ($word !== '') {
    $conditions[] = '(instr(lower(log.domain), lower(?)) > 0 OR instr(lower(log.action), lower(?)) > 0 OR instr(lower(log.data), lower(?)) > 0 OR instr(lower(coalesce(user.username, "")), lower(?)) > 0)';
    array_push($params, $word, $word, $word, $word);
}
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$total = $db->one('SELECT count(*) AS n FROM log LEFT JOIN user ON user.id = log.uid' . $where, $params)['n'];
$logs = $db->all('SELECT log.*, user.username FROM log LEFT JOIN user ON user.id = log.uid' . $where .
    ' ORDER BY log.id DESC LIMIT ? OFFSET ?', [...$params, $size, ($page - 1) * $size]);
$view('log', '活动日志', compact('logs', 'total', 'word', 'page', 'size'));
