<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Kernel;
use App\Core\Paths;
use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Setup\SetupController;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeMailServerTester;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * The whole wizard against a real MySQL database, through the kernel, with a fake
 * mail server: from an empty folder to an installed application.
 */
final class SetupFlowTest extends TestCase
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

    /** @param array<string, string> $post */
    private function send(Kernel $kernel, string $method, string $path, array $post = []): Response
    {
        if ($method === 'POST') {
            $post += ['_csrf' => Csrf::token()];
        }

        return $kernel->handle(new Request($method, $path, post: $post, server: ['HTTP_HOST' => 'mail.ornek.com', 'HTTPS' => 'on']));
    }

    public function testFromEmptyFolderToInstalledApp(): void
    {
        $cfg = TestDatabase::configOrSkip($this);
        $tester = new FakeMailServerTester();
        $router = new Router();
        $router->get('/', static fn (): Response => Response::html('home'));
        $kernel = new Kernel($router, static fn (): SetupController => new SetupController($tester));

        self::assertSame('/setup', $this->send($kernel, 'GET', '/')->header('Location'));
        self::assertSame('/setup/2', $this->send($kernel, 'POST', '/setup/1')->header('Location'));

        // Wrong password first: translated error, nothing created.
        $db = ['host' => $cfg['host'], 'port' => (string) $cfg['port'], 'name' => $cfg['name'], 'user' => $cfg['user'], 'prefix' => $cfg['prefix']];
        $this->send($kernel, 'POST', '/setup/2', $db + ['password' => $cfg['password'] . '-wrong']);
        self::assertSame('/setup/2', $this->send($kernel, 'GET', '/setup/3')->header('Location'));

        self::assertSame('/setup/3', $this->send($kernel, 'POST', '/setup/2', $db + ['password' => $cfg['password']])->header('Location'));
        self::assertSame(10, (int) $this->db()->scalar('SELECT COUNT(*) FROM bkmt_schema_migrations'));

        self::assertSame('/setup/4', $this->send($kernel, 'POST', '/setup/3', [
            'imap_host' => 'mail.ornek.com', 'imap_port' => '993', 'imap_encryption' => 'ssl',
            'smtp_host' => 'mail.ornek.com', 'smtp_port' => '465', 'smtp_encryption' => 'ssl',
            'allowed_domains' => 'ornek.com', 'test_email' => 'info@ornek.com', 'test_password' => 'mail-secret',
        ])->header('Location'));
        self::assertSame('/setup/5', $this->send($kernel, 'POST', '/setup/4', ['name' => 'BKmail', 'lang' => 'tr', 'timezone' => 'Europe/Istanbul'])->header('Location'));
        self::assertSame('/setup/6', $this->send($kernel, 'POST', '/setup/5')->header('Location'));
        self::assertSame('/', $this->send($kernel, 'POST', '/setup/6')->header('Location'));

        self::assertTrue(Paths::isInstalled());
        $config = require Paths::configFile();
        self::assertSame('https://mail.ornek.com', $config['app']['url']);
        self::assertSame($cfg['prefix'], $config['db']['prefix']);
        self::assertStringNotContainsString('mail-secret', (string) file_get_contents(Paths::configFile()));

        // Installed: the wizard is gone for good.
        self::assertSame(404, $this->send($kernel, 'GET', '/setup/1')->status());
        self::assertSame(404, $this->send($kernel, 'POST', '/setup/6')->status());
    }

    private function db(): Database
    {
        self::assertNotNull($this->db);

        return $this->db;
    }
}
