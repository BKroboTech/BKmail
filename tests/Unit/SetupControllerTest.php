<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Database;
use App\Core\Paths;
use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Setup\SetupController;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\FakeMailServerTester;
use Tests\Support\TempDirs;

/**
 * Setup wizard without a database: the database step is covered against MySQL
 * in tests/Integration/SetupFlowTest.php.
 */
final class SetupControllerTest extends TestCase
{
    use TempDirs;

    private FakeMailServerTester $tester;

    protected function setUp(): void
    {
        $this->useTempDirs();
        $this->tester = new FakeMailServerTester();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirs();
    }

    private function controller(?\Closure $connect = null): SetupController
    {
        return new SetupController($this->tester, $connect ?? static function (): Database {
            throw new RuntimeException('No database in unit tests');
        });
    }

    private function get(int $step): Response
    {
        return $this->controller()->handle(new Request('GET', '/setup/' . $step));
    }

    /** @param array<string, string> $data */
    private function post(int $step, array $data, ?\Closure $connect = null): Response
    {
        return $this->controller($connect)->handle(new Request('POST', '/setup/' . $step, post: $data + ['_csrf' => Csrf::token()]));
    }

    /** Pretends steps 1–2 (database) are done. */
    private function databaseDone(): void
    {
        $_SESSION['setup'] = [
            'done' => 2,
            'db' => ['host' => '127.0.0.1', 'port' => 3306, 'name' => 'bkmail', 'user' => 'bkmail', 'password' => 'db-secret', 'prefix' => 'bkm_'],
        ];
    }

    /**
     * @param array<string, string> $override
     * @return array<string, string>
     */
    private static function mailForm(array $override = []): array
    {
        return $override + [
            'imap_host' => 'mail.ornek.com', 'imap_port' => '993', 'imap_encryption' => 'ssl',
            'smtp_host' => 'mail.ornek.com', 'smtp_port' => '587', 'smtp_encryption' => 'starttls',
            'allowed_domains' => 'ornek.com', 'test_email' => 'info@ornek.com', 'test_password' => 'mail-secret',
        ];
    }

    public function testStepsCannotBeSkipped(): void
    {
        self::assertSame('/setup/1', $this->get(4)->header('Location'));
        self::assertSame('/setup/1', $this->get(9)->header('Location'));
        self::assertSame('/setup/1', $this->controller()->handle(new Request('GET', '/setup/x'))->header('Location'));
        self::assertSame(200, $this->get(1)->status());
    }

    public function testPostWithoutCsrfDoesNothing(): void
    {
        $response = $this->controller()->handle(new Request('POST', '/setup/1'));
        self::assertSame('/setup/1', $response->header('Location'));
        self::assertSame(0, $_SESSION['setup']['done'] ?? 0);
    }

    public function testRequirementsStepAdvances(): void
    {
        self::assertSame('/setup/2', $this->post(1, [])->header('Location'));
        self::assertSame(1, $_SESSION['setup']['done']);
    }

    public function testDatabaseErrorsAreTranslated(): void
    {
        $_SESSION['setup'] = ['done' => 1];
        $connect = static function (): Database {
            $e = new PDOException('SQLSTATE[HY000] [1045] Access denied');
            $e->errorInfo = ['HY000', 1045, 'Access denied'];
            throw $e;
        };
        $response = $this->post(2, ['host' => 'localhost', 'port' => '3306', 'name' => 'x', 'user' => 'u', 'password' => 'p', 'prefix' => 'bkm_'], $connect);
        self::assertSame('/setup/2', $response->header('Location'));
        self::assertStringContainsString('şifresi hatalı', (string) ($_SESSION['_flash']['error'] ?? ''));
        // The form is refilled, and the typed password is kept for "leave empty".
        self::assertSame('x', $_SESSION['setup']['db']['name']);
        self::assertStringContainsString('name="keep_password"', $this->get(2)->body());
    }

    public function testDatabaseInputIsValidatedBeforeConnecting(): void
    {
        $_SESSION['setup'] = ['done' => 1];
        $this->post(2, ['host' => '', 'port' => '3306', 'name' => 'x', 'user' => 'u']);
        self::assertStringContainsString('zorunlu', (string) ($_SESSION['_flash']['error'] ?? ''));
        $this->post(2, ['host' => 'localhost', 'port' => '3306', 'name' => 'x', 'user' => 'u', 'prefix' => 'x;drop']);
        self::assertStringContainsString('öneki', (string) ($_SESSION['_flash']['error'] ?? ''));
    }

    public function testMailStepValidatesInput(): void
    {
        $this->databaseDone();
        $this->post(3, self::mailForm(['imap_host' => 'not a host', 'smtp_port' => '0', 'allowed_domains' => '', 'test_password' => '']));
        $error = (string) ($_SESSION['_flash']['error'] ?? '');
        self::assertStringContainsString('IMAP sunucu adı', $error);
        self::assertStringContainsString('SMTP portu', $error);
        self::assertStringContainsString('alan adı', $error);
        self::assertStringContainsString('şifresini', $error);
        self::assertSame([], $this->tester->calls, 'No connection with invalid input');
    }

    public function testMailTestAddressMustBeOnAnAllowedDomain(): void
    {
        $this->databaseDone();
        $this->post(3, self::mailForm(['test_email' => 'someone@example.com']));
        self::assertStringContainsString('izin verilen alan', (string) ($_SESSION['_flash']['error'] ?? ''));
        self::assertSame([], $this->tester->calls);
    }

    public function testMailConnectionFailuresAreReportedPerProtocol(): void
    {
        $this->databaseDone();
        $this->tester->imapResult = 'auth';
        $this->tester->smtpResult = 'connect';
        $response = $this->post(3, self::mailForm());
        self::assertSame('/setup/3', $response->header('Location'));
        $error = (string) ($_SESSION['_flash']['error'] ?? '');
        self::assertStringContainsString('IMAP girişi reddedildi', $error);
        self::assertStringContainsString('SMTP sunucusuna bağlanılamadı', $error);
        self::assertSame(2, $_SESSION['setup']['done']);
    }

    public function testSelfSignedTurnsOffCertificateChecks(): void
    {
        $this->databaseDone();
        $this->post(3, self::mailForm(['self_signed' => '1']));
        self::assertFalse($this->tester->calls[0]['server']['verify_tls']);
        self::assertFalse($this->tester->calls[1]['server']['verify_tls']);
    }

    public function testFullWizardAfterDatabaseStep(): void
    {
        $this->databaseDone();

        $response = $this->post(3, self::mailForm(['allowed_domains' => 'Ornek.com, example.org']));
        self::assertSame('/setup/4', $response->header('Location'));
        self::assertCount(2, $this->tester->calls);
        self::assertSame(['host' => 'mail.ornek.com', 'port' => 993, 'encryption' => 'ssl', 'verify_tls' => true], $this->tester->calls[0]['server']);
        self::assertSame('starttls', $this->tester->calls[1]['server']['encryption']);
        self::assertStringNotContainsString('mail-secret', serialize($_SESSION), 'The test password is never stored');

        self::assertSame('/setup/4', $this->post(4, ['name' => '', 'lang' => 'tr', 'timezone' => 'Europe/Istanbul'])->header('Location'));
        self::assertSame('/setup/4', $this->post(4, ['name' => 'BKmail', 'lang' => 'xx', 'timezone' => 'Europe/Istanbul'])->header('Location'));
        self::assertSame('/setup/5', $this->post(4, ['name' => 'Ofis Postası', 'lang' => 'en', 'timezone' => 'Europe/Berlin'])->header('Location'));

        $summary = $this->get(5)->body();
        self::assertStringContainsString('Ofis Postası', $summary);
        self::assertStringNotContainsString('db-secret', $summary);

        self::assertSame('/setup/6', $this->post(5, [])->header('Location'));
        self::assertFileExists(Paths::configFile());
        self::assertFileDoesNotExist(Paths::installLock());
        $config = require Paths::configFile();
        self::assertIsArray($config);
        self::assertSame('Ofis Postası', $config['app']['name']);
        self::assertSame('en', $config['app']['lang']);
        self::assertSame('Europe/Berlin', $config['app']['timezone']);
        self::assertFalse($config['app']['debug']);
        self::assertSame(SODIUM_CRYPTO_SECRETBOX_KEYBYTES, strlen((string) base64_decode($config['app']['key'], true)));
        self::assertSame('db-secret', $config['db']['password']);
        self::assertSame('bkm_', $config['db']['prefix']);
        self::assertSame(['ornek.com', 'example.org'], $config['mail']['allowed_domains']);
        self::assertTrue($config['mail']['imap']['verify_tls']);
        self::assertStringNotContainsString('mail-secret', (string) file_get_contents(Paths::configFile()));
        self::assertStringNotContainsString('info@ornek.com', (string) file_get_contents(Paths::configFile()));

        $response = $this->post(6, []);
        self::assertSame('/', $response->header('Location'));
        self::assertFileExists(Paths::installLock());
        self::assertTrue(Paths::isInstalled());
        self::assertArrayNotHasKey('setup', $_SESSION);
    }

    public function testEditingAnEarlierStepResetsLaterProgress(): void
    {
        $this->databaseDone();
        $this->post(3, self::mailForm());
        $this->post(4, ['name' => 'BKmail', 'lang' => 'tr', 'timezone' => 'Europe/Istanbul']);
        self::assertSame(4, $_SESSION['setup']['done']);

        // A failed resubmission of step 3 must not leave steps 4–6 reachable.
        $this->tester->imapResult = 'auth';
        $this->post(3, self::mailForm());
        self::assertSame(2, $_SESSION['setup']['done']);
        self::assertSame('/setup/3', $this->get(5)->header('Location'));
    }

    public function testLockNeedsTheConfigFile(): void
    {
        $_SESSION['setup'] = ['done' => 5];
        $this->post(6, []);
        self::assertFileDoesNotExist(Paths::installLock());
        self::assertStringContainsString('tamamlanmadı', (string) ($_SESSION['_flash']['error'] ?? ''));
    }
}
