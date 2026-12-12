<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Database;
use PHPUnit\Framework\TestCase;

/**
 * MySQL test database from BKM_TEST_DB_* environment variables (SPEC §12).
 * Tables with the test prefix are dropped before and after each test.
 */
final class TestDatabase
{
    public const PREFIX = 'bkmt_';

    /** @return array{host: string, port: int, name: string, user: string, password: string, prefix: string}|null */
    public static function config(): ?array
    {
        $name = getenv('BKM_TEST_DB_NAME');
        if (!is_string($name) || $name === '') {
            return null;
        }

        return [
            'host' => (string) (getenv('BKM_TEST_DB_HOST') ?: '127.0.0.1'),
            'port' => (int) (getenv('BKM_TEST_DB_PORT') ?: 3306),
            'name' => $name,
            'user' => (string) (getenv('BKM_TEST_DB_USER') ?: 'root'),
            'password' => (string) (getenv('BKM_TEST_DB_PASS') ?: ''),
            'prefix' => self::PREFIX,
        ];
    }

    /** @return array{host: string, port: int, name: string, user: string, password: string, prefix: string} */
    public static function configOrSkip(TestCase $test): array
    {
        $cfg = self::config();
        if ($cfg === null) {
            $test->markTestSkipped('BKM_TEST_DB_NAME is not set; MySQL integration tests are skipped.');
        }

        return $cfg;
    }

    public static function dropTables(Database $db): void
    {
        $rows = $db->all(
            'SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ?',
            [str_replace('_', '\\_', self::PREFIX) . '%']
        );
        foreach ($rows as $row) {
            $db->pdo()->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', (string) $row['t']) . '`');
        }
    }
}
