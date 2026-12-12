<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use PDO;
use PDOStatement;

/**
 * Thin PDO wrapper: exceptions, real prepared statements, utf8mb4, UTC session
 * time zone and the table prefix chosen during setup (SPEC §7).
 */
final class Database
{
    public const PREFIX_PATTERN = '/^[a-z][a-z0-9_]{0,15}$/';

    public function __construct(private PDO $pdo, private string $prefix = 'bkm_')
    {
        if (!self::isValidPrefix($prefix)) {
            throw new InvalidArgumentException('Invalid table prefix.');
        }
    }

    public static function isValidPrefix(string $prefix): bool
    {
        return preg_match(self::PREFIX_PATTERN, $prefix) === 1;
    }

    /**
     * @param array<string, mixed> $cfg keys: host, port, name, user, password, prefix
     */
    public static function connect(array $cfg): self
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            self::str($cfg, 'host', 'localhost'),
            (int) self::str($cfg, 'port', '3306'),
            self::str($cfg, 'name', ''),
        );
        $pdo = new PDO($dsn, self::str($cfg, 'user', ''), self::str($cfg, 'password', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

        return new self($pdo, self::str($cfg, 'prefix', 'bkm_'));
    }

    /** @param array<string, mixed> $cfg */
    private static function str(array $cfg, string $key, string $default): string
    {
        $value = $cfg[$key] ?? $default;

        return is_scalar($value) ? (string) $value : $default;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    /** Prefixed table name, e.g. table('settings') → "bkm_settings". */
    public function table(string $name): string
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException('Invalid table name.');
        }

        return $this->prefix . $name;
    }

    /** @param array<string|int, mixed> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt;
    }

    /**
     * @param array<string|int, mixed> $params
     * @return array<string, mixed>|null
     */
    public function first(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string|int, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function all(string $sql, array $params = []): array
    {
        /** @var list<array<string, mixed>> */
        return $this->run($sql, $params)->fetchAll();
    }

    /** @param array<string|int, mixed> $params */
    public function scalar(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /** @param array<string|int, mixed> $params */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
