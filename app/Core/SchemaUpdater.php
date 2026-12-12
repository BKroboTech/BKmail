<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Applies pending migrations after an update (SPEC §7, §11). A marker file in
 * storage/cache remembers the newest applied migration, so a normal request only
 * lists the migration folder. A file lock keeps parallel requests from racing.
 */
final class SchemaUpdater
{
    /** Name of the newest migration file, e.g. "002_remember_secret". */
    public static function latest(): ?string
    {
        $files = glob(Paths::migrations() . '/*.sql') ?: [];
        if ($files === []) {
            return null;
        }
        sort($files, SORT_STRING);

        return basename((string) end($files), '.sql');
    }

    /** @param Database|callable(): Database $db */
    public static function ensureCurrent(Database|callable $db): void
    {
        $latest = self::latest();
        if ($latest === null) {
            return;
        }
        $marker = Paths::storage('cache/schema.version');
        if (is_file($marker) && trim((string) file_get_contents($marker)) === $latest) {
            return;
        }

        $cacheDir = Paths::storage('cache');
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0750, true);
        }
        $lock = @fopen($cacheDir . '/schema.lock', 'c');
        if ($lock === false) {
            Logger::warning('Schema update skipped: cannot open lock file');

            return;
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                return;
            }
            $database = $db instanceof Database ? $db : $db();
            $applied = (new Migrator($database, Paths::migrations()))->migrate();
            if ($applied !== []) {
                Logger::info('Database updated: ' . implode(', ', $applied));
            }
            @file_put_contents($marker, $latest, LOCK_EX);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
