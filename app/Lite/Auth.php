<?php
declare(strict_types=1);

namespace app\Lite;

use app\lib\TOTP;

final class Auth
{
    public function __construct(private readonly Store $db) {}

    public function sessionUser(): ?array
    {
        if (!isset($_SESSION['uid'])) return null;
        if (isset($_SESSION['expires']) && $_SESSION['expires'] < time()) return null;
        $user = $this->db->one('SELECT * FROM user WHERE id = ? AND status = 1', [$_SESSION['uid']]);
        if ($user && isset($_SESSION['did'])) {
            $zone = $this->db->one('SELECT name, is_sso FROM domain WHERE id = ?', [$_SESSION['did']]);
            if (!$zone || !$zone['is_sso'] || !$this->allowed($user, $zone['name'])) return null;
            $user['only_domain'] = (int) $_SESSION['did'];
        }
        return $user;
    }

    public static function clientIp(): string
    {
        if (getenv('DNSMGR_TRUST_PROXY') === '1') {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR'] as $header) {
                $raw = $_SERVER[$header] ?? '';
                if (!is_string($raw) || $raw === '') continue;
                $first = trim(explode(',', $raw)[0]);
                if (filter_var($first, FILTER_VALIDATE_IP)) return $first;
            }
        }
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    }

    public function login(string $name, string $password, string $otp, string $remote): void
    {
        $now = time();
        $buckets = ['ip:' . $remote, 'user:' . mb_strtolower($name)];
        $this->db->run('DELETE FROM login_attempt WHERE expires <= ?', [$now]);
        foreach ($buckets as $bucket) {
            $hits = $this->db->one('INSERT INTO login_attempt(bucket, hits, expires) VALUES(?, 1, ?)
                ON CONFLICT(bucket) DO UPDATE SET hits = hits + 1 RETURNING hits', [$bucket, $now + 300]);
            if ($hits['hits'] > 8) throw new Problem('尝试次数过多，请在五分钟后重试。', 429);
        }
        $user = $this->db->one('SELECT * FROM user WHERE username = ? AND status = 1', [$name]);
        $hash = $user['password'] ?? '$2y$10$tZprjGS9pOYug3WSxSO8ge4ivL.LNgs7A8UtT1oTXYuVTiPio.Tta';
        $valid = password_verify($password, $hash);
        if (!$user || !$valid || ($user['totp_open'] &&
            (!$user['totp_secret'] || !TOTP::create($user['totp_secret'])->verify($otp, null, 1)))) {
            throw new Problem('用户名、密码或动态口令有误。', 401);
        }
        $this->db->run('DELETE FROM login_attempt WHERE bucket = ?', [$buckets[1]]);
        $this->establish((int) $user['id']);
        $this->db->audit((int) $user['id'], '登录');
    }

    public function apiUser(array $input): array
    {
        $uid = textValue($input, 'uid');
        $stamp = textValue($input, 'timestamp');
        $sign = textValue($input, 'sign');
        if (!preg_match('/^[0-9]+$/D', $uid) || !preg_match('/^[0-9]+$/D', $stamp) || abs(time() - (int) $stamp) > 300) {
            throw new Problem('API 凭据或时间戳有误。', 403);
        }
        $user = $this->db->one('SELECT * FROM user WHERE id = ? AND status = 1 AND is_api = 1', [(int) $uid]);
        if (!$user || !$user['apikey'] || !hash_equals(md5((int) $uid . $stamp . $user['apikey']), $sign)) {
            throw new Problem('API 签名有误。', 403);
        }
        return $user;
    }

    public function allowed(array $user, string $domain): bool
    {
        return $this->admin($user) || (bool) $this->db->one(
            'SELECT 1 FROM permission WHERE uid = ? AND domain = ?', [$user['id'], $domain]);
    }

    public function admin(array $user): bool
    {
        return !isset($user['only_domain']) && (int) $user['level'] === 2;
    }

    public function link(array $user, array $zone): string
    {
        if (!$zone['is_sso'] || !$this->allowed($user, $zone['name'])) {
            throw new Problem('此域名未启用临时登录。', 403);
        }
        $token = bin2hex(random_bytes(32));
        $this->db->run('DELETE FROM login_link WHERE expires < ?', [time()]);
        $this->db->run('INSERT INTO login_link VALUES (?, ?, ?, ?)',
            [hash('sha256', $token), $user['id'], $zone['id'], time() + 900]);
        return href('/quicklogin', ['token' => $token]);
    }

    public function redeem(string $token): int
    {
        $row = $this->db->run('DELETE FROM login_link WHERE token_hash = ? AND expires >= ? RETURNING uid, did',
            [hash('sha256', $token), time()])->fetch();
        if (!$row) throw new Problem('登录链接已失效，请重新生成。', 403);
        $this->establish((int) $row['uid'], (int) $row['did']);
        if (!$this->sessionUser()) {
            $_SESSION = [];
            throw new Problem('此域名已撤销临时登录权限。', 403);
        }
        return (int) $row['did'];
    }

    private function establish(int $uid, ?int $did = null): void
    {
        session_regenerate_id(true);
        $_SESSION = ['uid' => $uid, 'csrf' => bin2hex(random_bytes(32))];
        if ($did !== null) $_SESSION += ['did' => $did, 'expires' => time() + 3600];
    }

    public static function password(string $password): string
    {
        if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new Problem('密码须为 12–72 字节。');
        }
        return password_hash($password, PASSWORD_DEFAULT);
    }
}
