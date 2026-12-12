<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Applies database/migrations/NNN_name.sql files in order and records them in
 * {prefix}schema_migrations (SPEC §7). Table names are written as "{prefix}name"
 * in the files. MySQL DDL auto-commits, so each file is recorded right after it
 * succeeds; a failing file stops the run and can be retried. Migrations must be
 * idempotent (CREATE TABLE IF NOT EXISTS …).
 */
final class Migrator
{
    public const NAME_PATTERN = '/^\d{3}_[a-z0-9_]+$/';

    public function __construct(private Database $db, private string $dir)
    {
    }

    /** @return list<string> migration names, sorted */
    public function available(): array
    {
        $names = [];
        foreach (glob($this->dir . '/*.sql') ?: [] as $file) {
            $name = basename($file, '.sql');
            if (preg_match(self::NAME_PATTERN, $name) === 1) {
                $names[] = $name;
            }
        }
        sort($names, SORT_STRING);

        return $names;
    }

    /** @return list<string> */
    public function applied(): array
    {
        $this->ensureTable();
        $rows = $this->db->all('SELECT migration FROM ' . $this->db->table('schema_migrations') . ' ORDER BY migration');

        return array_map(static fn (array $r): string => (string) $r['migration'], $rows);
    }

    /** @return list<string> */
    public function pending(): array
    {
        return array_values(array_diff($this->available(), $this->applied()));
    }

    /** @return list<string> names of the migrations applied by this call */
    public function migrate(): array
    {
        $done = [];
        foreach ($this->pending() as $name) {
            $sql = (string) file_get_contents($this->dir . '/' . $name . '.sql');
            foreach (self::splitStatements(self::applyPrefix($sql, $this->db->prefix())) as $statement) {
                $this->db->pdo()->exec($statement);
            }
            $this->db->execute(
                'INSERT INTO ' . $this->db->table('schema_migrations') . ' (migration, applied_at) VALUES (?, ?)',
                [$name, Database::now()]
            );
            $done[] = $name;
        }

        return $done;
    }

    public static function applyPrefix(string $sql, string $prefix): string
    {
        return str_replace('{prefix}', $prefix, $sql);
    }

    private function ensureTable(): void
    {
        $this->db->pdo()->exec(
            'CREATE TABLE IF NOT EXISTS ' . $this->db->table('schema_migrations') . ' ('
            . ' migration VARCHAR(191) NOT NULL PRIMARY KEY,'
            . ' applied_at DATETIME NOT NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /**
     * Splits an SQL file into statements on ";" at the end of a line. Lines that
     * start with "--" are comments. No stored procedures or triggers (no DELIMITER).
     *
     * @return list<string>
     */
    public static function splitStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        foreach (preg_split('/\R/', $sql) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                continue;
            }
            $buffer .= $line . "\n";
            if (str_ends_with($trimmed, ';')) {
                $statement = trim(substr(trim($buffer), 0, -1));
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';
            }
        }
        if (trim($buffer) !== '') {
            $statements[] = trim($buffer);
        }

        return $statements;
    }
}
