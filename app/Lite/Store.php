<?php
declare(strict_types=1);

namespace app\Lite;

use PDO;
use RuntimeException;

final class Store
{
    public function __construct(public readonly PDO $pdo)
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000; PRAGMA journal_mode = WAL; PRAGMA synchronous = NORMAL');
    }

    public static function open(bool $create = false, ?string $file = null): self
    {
        $file ??= self::defaultPath();
        $dir = dirname($file);
        if ($create && !is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建数据库目录。');
        }
        if (!$create && !is_file($file)) {
            throw new RuntimeException('尚未初始化。请先执行 php bin/dnsmgr.php init。');
        }
        $root = realpath(dirname(__DIR__, 2) . '/public');
        $parent = realpath($dir);
        $target = realpath($file) ?: ($parent . DIRECTORY_SEPARATOR . basename($file));
        $compare = PHP_OS_FAMILY === 'Windows' ? strtolower($target) : $target;
        $web = PHP_OS_FAMILY === 'Windows' ? strtolower((string) $root) : $root;
        if (!$parent || !$root || str_starts_with($compare, $web . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('数据库须存放在 public 目录之外。');
        }
        umask(0077);
        return new self(new PDO('sqlite:' . $file));
    }

    public static function defaultPath(): string
    {
        return getenv('DNSMGR_DB') ?: dirname(__DIR__, 2) . '/storage/dnsmgr.sqlite';
    }

    public function run(string $sql, array $params = []): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    public function one(string $sql, array $params = []): ?array
    {
        return $this->run($sql, $params)->fetch() ?: null;
    }

    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    public function audit(int $uid, string $action, string $domain = '', string $detail = ''): void
    {
        $this->run('INSERT INTO log(uid, action, domain, data, addtime) VALUES(?, ?, ?, ?, ?)',
            [$uid, $action, $domain, mb_substr($detail, 0, 500), date('Y-m-d H:i:s')]);
    }

    public function cache(string $scope, string $key, mixed ...$write): mixed
    {
        if ($write) {
            $this->run('INSERT INTO cache(scope, name, payload, expires) VALUES(?, ?, ?, ?)
                ON CONFLICT(scope, name) DO UPDATE SET payload = excluded.payload, expires = excluded.expires',
                [$scope, $key, json_encode($write[0], JSON_THROW_ON_ERROR), time() + ($write[1] ?? 3600)]);
            return $write[0];
        }
        $row = $this->one('SELECT payload FROM cache WHERE scope = ? AND name = ? AND expires > ?', [$scope, $key, time()]);
        return $row ? json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR) : null;
    }
}
