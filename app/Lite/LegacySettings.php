<?php
declare(strict_types=1);

namespace app\Lite;

final class LegacySettings
{
    public function __construct(
        public readonly string $dsn,
        public readonly string $username,
        public readonly string $password,
        public readonly string $prefix,
    ) {}

    public static function load(string $path): self
    {
        $file = is_dir($path) ? rtrim($path, '/\\') . DIRECTORY_SEPARATOR . '.env' : $path;
        if (!is_file($file) || !is_readable($file)) {
            throw new Problem('找不到旧版 .env。请传入旧版项目根目录或 .env 文件路径。');
        }
        $sections = @parse_ini_file($file, true, INI_SCANNER_RAW);
        $settings = is_array($sections) ? (array_change_key_case($sections)['database'] ?? null) : null;
        if (!is_array($settings)) throw new Problem('旧版 .env 缺少可读取的 [DATABASE] 配置。');
        $settings = array_change_key_case($settings);
        foreach (['type','hostname','database','username','hostport','charset','prefix','password'] as $key) {
            if (isset($settings[$key]) && !is_string($settings[$key])) throw new Problem('旧版 .env 的 [DATABASE] 字段格式有误。');
        }
        $type = (string) ($settings['type'] ?? 'mysql');
        $host = (string) ($settings['hostname'] ?? '');
        $db = (string) ($settings['database'] ?? '');
        $username = (string) ($settings['username'] ?? '');
        $port = (string) ($settings['hostport'] ?? '3306');
        $charset = (string) ($settings['charset'] ?? 'utf8mb4');
        $prefix = (string) ($settings['prefix'] ?? '');
        if (!in_array(strtolower($type), ['mysql', 'mariadb'], true) || $host === '' || $db === '' || $username === ''
            || preg_match('/[;\x00-\x1f]/', $host . $db)
            || !filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]])
            || !preg_match('/^[a-zA-Z0-9_]+$/D', $charset)
            || !preg_match('/^[A-Za-z0-9_]{0,40}$/D', $prefix)) {
            throw new Problem('请检查旧版 .env 的 MySQL 地址、端口、数据库名称、字符集和表前缀。');
        }
        return new self("mysql:host=$host;port=$port;dbname=$db;charset=$charset", $username,
            (string) ($settings['password'] ?? ''), $prefix);
    }
}
