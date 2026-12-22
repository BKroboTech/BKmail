<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Migrator;
use App\Core\Paths;
use App\Core\SchemaUpdater;
use PHPUnit\Framework\TestCase;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

final class MigratorIntegrationTest extends TestCase
{
    use TempDirs;

    private ?Database $db = null;

    protected function setUp(): void
    {
        $db = Database::connect(TestDatabase::configOrSkip($this));
        TestDatabase::dropTables($db);
        $this->db = $db;
        $this->useTempDirs();
    }

    protected function tearDown(): void
    {
        if ($this->db !== null) {
            TestDatabase::dropTables($this->db);
        }
        $this->removeTempDirs();
    }

    /** @return list<string> */
    private function tables(): array
    {
        $rows = $this->db()->all(
            'SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ? ORDER BY table_name',
            ['bkmt\\_%']
        );

        return array_map(static fn (array $r): string => (string) $r['t'], $rows);
    }

    public function testCreatesPrefixedTablesAndIsIdempotent(): void
    {
        $migrator = new Migrator($this->db(), Paths::migrations());
        self::assertSame(['001_init', '002_remember_secret', '003_session_settings', '004_background', '005_rules', '006_templates', '007_power', '008_device_name', '009_calendar', '010_icloud'], $migrator->migrate());
        self::assertSame([
            'bkmt_audit_log', 'bkmt_autoreply', 'bkmt_autoreply_log', 'bkmt_cal_accounts', 'bkmt_cal_events', 'bkmt_cal_objects', 'bkmt_calendars', 'bkmt_contacts', 'bkmt_icloud_accounts', 'bkmt_labels', 'bkmt_login_attempts', 'bkmt_outbox', 'bkmt_push_accounts', 'bkmt_push_subscriptions',
            'bkmt_remember_tokens', 'bkmt_rule_state', 'bkmt_rules', 'bkmt_schema_migrations', 'bkmt_settings', 'bkmt_snooze', 'bkmt_templates', 'bkmt_user_prefs',
        ], $this->tables());

        self::assertSame([], $migrator->migrate());
        self::assertSame([], $migrator->pending());
        self::assertSame(['001_init', '002_remember_secret', '003_session_settings', '004_background', '005_rules', '006_templates', '007_power', '008_device_name', '009_calendar', '010_icloud'], $migrator->applied());
    }

    public function testRememberTokensHaveASecretColumn(): void
    {
        (new Migrator($this->db(), Paths::migrations()))->migrate();
        $type = $this->db()->scalar(
            'SELECT data_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
            ['bkmt_remember_tokens', 'secret']
        );
        self::assertSame('text', strtolower((string) $type));
    }

    public function testTablesUseUtf8mb4AndStoreTurkishText(): void
    {
        (new Migrator($this->db(), Paths::migrations()))->migrate();
        $collation = $this->db()->scalar(
            'SELECT table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            ['bkmt_settings']
        );
        self::assertSame('utf8mb4_unicode_ci', $collation);

        $this->db()->execute('INSERT INTO ' . $this->db()->table('settings') . ' (name, value, updated_at) VALUES (?, ?, ?)', ['t', 'Çağrı ığüşöİ 📬', Database::now()]);
        self::assertSame('Çağrı ığüşöİ 📬', $this->db()->scalar('SELECT value FROM ' . $this->db()->table('settings') . ' WHERE name = ?', ['t']));
    }

    public function testSchemaUpdaterAppliesPendingMigrationsOnce(): void
    {
        SchemaUpdater::ensureCurrent($this->db());
        self::assertContains('bkmt_settings', $this->tables());
        self::assertSame('010_icloud', trim((string) file_get_contents(Paths::storage('cache/schema.version'))));

        // With the marker in place the database is not touched again.
        SchemaUpdater::ensureCurrent(static function (): Database {
            throw new \LogicException('must not connect');
        });
        $this->addToAssertionCount(1);
    }

    private function db(): Database
    {
        self::assertNotNull($this->db);

        return $this->db;
    }
}
