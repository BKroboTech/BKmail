<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Database;
use App\Core\Migrator;
use App\Core\Paths;
use PHPUnit\Framework\TestCase;

final class MigratorTest extends TestCase
{
    public function testSplitsStatementsAndSkipsComments(): void
    {
        $sql = "-- comment\nCREATE TABLE a (\n id INT\n);\n\n-- another\nINSERT INTO a VALUES (1);\nSELECT 1";
        self::assertSame(["CREATE TABLE a (\n id INT\n)", 'INSERT INTO a VALUES (1)', 'SELECT 1'], Migrator::splitStatements($sql));
    }

    public function testPrefixPlaceholderIsReplaced(): void
    {
        self::assertSame('CREATE TABLE bkm_settings', Migrator::applyPrefix('CREATE TABLE {prefix}settings', 'bkm_'));
    }

    public function testPrefixValidation(): void
    {
        self::assertTrue(Database::isValidPrefix('bkm_'));
        self::assertTrue(Database::isValidPrefix('mail2_'));
        self::assertFalse(Database::isValidPrefix(''));
        self::assertFalse(Database::isValidPrefix('1bkm_'));
        self::assertFalse(Database::isValidPrefix('bkm-'));
        self::assertFalse(Database::isValidPrefix('bkm_; DROP'));
        self::assertFalse(Database::isValidPrefix(str_repeat('a', 17)));
    }

    public function testMigrationFilesFollowTheRules(): void
    {
        $files = glob(Paths::migrations() . '/*.sql') ?: [];
        self::assertNotEmpty($files);
        self::assertSame('001_init', basename($files[0], '.sql'));
        foreach ($files as $file) {
            self::assertMatchesRegularExpression(Migrator::NAME_PATTERN, basename($file, '.sql'));
            $statements = Migrator::splitStatements((string) file_get_contents($file));
            self::assertNotEmpty($statements);
            foreach ($statements as $statement) {
                if (preg_match('/^CREATE TABLE/i', $statement) === 1) {
                    self::assertMatchesRegularExpression('/^CREATE TABLE IF NOT EXISTS \{prefix\}[a-z_]+ /', $statement, 'Idempotent and prefixed: ' . basename($file));
                    self::assertStringContainsString('utf8mb4', $statement);
                }
            }
        }
    }

    public function testInitialSchemaHasTheSpecTables(): void
    {
        $sql = (string) file_get_contents(Paths::migrations() . '/001_init.sql');
        foreach (['settings', 'user_prefs', 'login_attempts', 'remember_tokens', 'audit_log'] as $table) {
            self::assertStringContainsString('{prefix}' . $table . ' (', $sql);
        }
    }
}
