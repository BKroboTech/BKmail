<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Kernel;
use App\Core\Migrator;
use App\Core\Paths;
use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Services\AuditLog;
use App\Services\SessionManager;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeMailServerTester;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * Sign-in scenarios against MySQL with a fake mail server (SPEC §14 v0.2.0):
 * right and wrong password, lockout, idle timeout, "keep me signed in", sign-out.
 */
final class AuthFlowTest extends TestCase
{
    use TempDirs;

    private const PASSWORD = 'doğru-şifre';
    private const IP = '192.0.2.10';

    private ?Database $db = null;
    private Kernel $kernel;
    private FakeMailServerTester $tester;
    private CookieJar $jar;

    protected function setUp(): void
    {
        $db = Database::connect(TestDatabase::configOrSkip($this));
        TestDatabase::dropTables($db);
        $this->db = $db;
        $this->useTempDirs();
        $this->installApp();
        (new Migrator($db, Paths::migrations()))->migrate();
        App::setDb($db);
        Clock::freeze(1_800_000_000);

        $this->tester = new FakeMailServerTester();
        App::setMailTester($this->tester);
        $router = new Router();
        (require dirname(__DIR__, 2) . '/app/routes.php')($router);
        $this->kernel = new Kernel($router);
        $this->jar = new CookieJar();
        $this->send('GET', '/login');
    }

    protected function tearDown(): void
    {
        if ($this->db !== null) {
            TestDatabase::dropTables($this->db);
        }
        App::setDb(null);
        $this->removeTempDirs();
    }

    private function db(): Database
    {
        self::assertNotNull($this->db);

        return $this->db;
    }

    /** @param array<string, string> $post */
    private function send(string $method, string $path, array $post = [], string $ip = self::IP): Response
    {
        if ($method === 'POST') {
            $post += ['_csrf' => Csrf::token()];
        }
        $request = new Request($method, $path, post: $post, server: [
            'HTTPS' => 'on', 'HTTP_HOST' => 'mail.ornek.com', 'REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => 'PHPUnit Browser',
        ], cookies: $this->jar->cookies);

        return $this->jar->take($this->kernel->handle($request));
    }

    private function signIn(string $password = self::PASSWORD, bool $remember = false, string $email = 'Info@Ornek.com', string $ip = self::IP): Response
    {
        $this->tester->imapResult = $password === self::PASSWORD ? 'ok' : 'auth';
        $post = ['email' => $email, 'password' => $password];
        if ($remember) {
            $post['remember'] = '1';
        }

        return $this->send('POST', '/login', $post, $ip);
    }

    /** A new browser window: the session and the session-only key cookie are gone. */
    private function reopenBrowser(): void
    {
        self::endSession();
        $this->jar->forgetSessionCookies('__Host-bkm_key');
    }

    /** @return list<string> */
    private function events(): array
    {
        $rows = $this->db()->all('SELECT event FROM bkmt_audit_log ORDER BY id');

        return array_map(static fn (array $r): string => (string) $r['event'], $rows);
    }

    private function rows(string $table): int
    {
        return (int) $this->db()->scalar('SELECT COUNT(*) FROM bkmt_' . $table);
    }

    public function testCorrectPasswordSignsIn(): void
    {
        $response = $this->signIn();
        self::assertSame('/', $response->header('Location'));
        self::assertSame('info@ornek.com', $this->tester->calls[0]['email'], 'Address is normalized');
        self::assertSame(['host' => 'mail.ornek.com', 'port' => 993, 'encryption' => 'ssl', 'verify_tls' => true], $this->tester->calls[0]['server']);
        self::assertArrayHasKey('__Host-bkm_key', $this->jar->cookies);
        self::assertArrayNotHasKey('__Host-bkm_remember', $this->jar->cookies);

        $home = $this->send('GET', '/');
        self::assertSame(200, $home->status());
        self::assertStringContainsString('Gelen kutusu', $home->body());
        self::assertStringContainsString('info@ornek.com', $this->send('GET', '/settings')->body());
        self::assertSame([AuditLog::LOGIN_OK], $this->events());
        $audit = $this->db()->first('SELECT email, ip, user_agent FROM bkmt_audit_log');
        self::assertSame(['email' => 'info@ornek.com', 'ip' => self::IP, 'user_agent' => 'PHPUnit Browser'], $audit);
        self::assertStringNotContainsString(self::PASSWORD, serialize($_SESSION));
    }

    public function testSecondAccountCanBeAddedSwitchedAndSignedOut(): void
    {
        $this->signIn();
        $this->tester->imapResult = 'ok';
        $form = $this->send('GET', '/account/add');
        self::assertSame(200, $form->status());
        self::assertStringContainsString('data-password-toggle', $form->body());
        self::assertStringContainsString('/assets/js/password-toggle.js', $form->body());

        $added = $this->send('POST', '/account/add', ['email' => 'Satis@Ornek.com', 'password' => 'baska-sifre']);
        self::assertSame('/', $added->header('Location'));
        self::assertSame(['satis@ornek.com', 'info@ornek.com'], SessionManager::accounts());
        self::assertStringContainsString('satis@ornek.com', $this->send('GET', '/settings')->body());
        self::assertStringNotContainsString('baska-sifre', serialize($_SESSION));

        $this->send('POST', '/account/switch', ['email' => 'info@ornek.com']);
        self::assertSame(['info@ornek.com', 'satis@ornek.com'], SessionManager::accounts());
        self::assertStringContainsString('info@ornek.com', $this->send('GET', '/settings')->body());

        $this->send('POST', '/account/switch', ['email' => 'baskasi@ornek.com']);
        self::assertSame(['info@ornek.com', 'satis@ornek.com'], SessionManager::accounts(), 'Unknown account is ignored');

        $out = $this->send('POST', '/logout');
        self::assertSame('/', $out->header('Location'), 'Another account takes over');
        self::assertSame(['satis@ornek.com'], SessionManager::accounts());
        self::assertSame('/login', $this->send('POST', '/logout')->header('Location'));
        self::assertSame([], SessionManager::accounts());
    }

    public function testAddingAnAccountWithAWrongPasswordFails(): void
    {
        $this->signIn();
        $this->tester->imapResult = 'auth';
        $response = $this->send('POST', '/account/add', ['email' => 'satis@ornek.com', 'password' => 'yanlis']);
        self::assertSame(422, $response->status());
        self::assertSame(['info@ornek.com'], SessionManager::accounts());
    }

    public function testAccountLimitIsEnforced(): void
    {
        $this->signIn();
        $this->tester->imapResult = 'ok';
        for ($i = 2; $i <= SessionManager::MAX_ACCOUNTS; $i++) {
            $this->send('POST', '/account/add', ['email' => "hesap{$i}@ornek.com", 'password' => 'x']);
        }
        self::assertCount(SessionManager::MAX_ACCOUNTS, SessionManager::accounts());
        $over = $this->send('POST', '/account/add', ['email' => 'fazla@ornek.com', 'password' => 'x']);
        self::assertSame(422, $over->status());
        self::assertCount(SessionManager::MAX_ACCOUNTS, SessionManager::accounts());
    }

    public function testWrongPasswordGivesAGenericError(): void
    {
        $response = $this->signIn('yanlış');
        self::assertSame(422, $response->status());
        self::assertStringContainsString('E-posta veya şifre hatalı.', $response->body());
        self::assertStringContainsString('value="Info@Ornek.com"', $response->body(), 'Address stays in the form');
        self::assertStringNotContainsString('yanlış', $response->body());
        self::assertSame('/login', $this->send('GET', '/')->header('Location'));
        self::assertSame([AuditLog::LOGIN_FAILED], $this->events());
        self::assertSame(1, $this->rows('login_attempts'));
    }

    public function testAddressesOutsideTheAllowedDomainsNeverReachTheServer(): void
    {
        $response = $this->signIn(self::PASSWORD, false, 'ali@example.com');
        self::assertSame(422, $response->status());
        self::assertStringContainsString('E-posta veya şifre hatalı.', $response->body());
        self::assertSame([], $this->tester->calls);
        self::assertSame([AuditLog::LOGIN_FAILED], $this->events());
    }

    public function testUnreachableServerIsNotCountedAsAFailure(): void
    {
        $this->tester->imapResult = 'connect';
        $response = $this->send('POST', '/login', ['email' => 'info@ornek.com', 'password' => self::PASSWORD]);
        self::assertSame(503, $response->status());
        self::assertStringContainsString('Mail sunucusuna şu an ulaşılamıyor', $response->body());
        self::assertSame(0, $this->rows('login_attempts'));
    }

    public function testLockoutGrowsOneFiveFifteenMinutes(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            self::assertSame(422, $this->signIn('yanlış')->status());
        }
        $locked = $this->signIn('yanlış');
        self::assertSame(429, $locked->status());
        self::assertStringContainsString('data-countdown="60"', $locked->body());
        self::assertStringContainsString('1:00', $locked->body());

        // While locked even the right password is not tried against the server.
        $calls = count($this->tester->calls);
        Clock::advance(30);
        $stillLocked = $this->signIn();
        self::assertSame(429, $stillLocked->status());
        self::assertStringContainsString('data-countdown="30"', $stillLocked->body());
        self::assertCount($calls, $this->tester->calls);
        self::assertContains(AuditLog::LOGIN_LOCKED, $this->events());

        Clock::advance(31);
        self::assertStringContainsString('data-countdown="300"', $this->signIn('yanlış')->body());
        Clock::advance(301);
        self::assertStringContainsString('data-countdown="900"', $this->signIn('yanlış')->body());
        Clock::advance(899);
        self::assertSame(429, $this->signIn()->status());
        Clock::advance(2);
        self::assertSame('/', $this->signIn()->header('Location'));
    }

    public function testAfterTheLongestWaitCountingStartsOver(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            $this->signIn('yanlış');
            Clock::advance(900);
        }
        self::assertSame(422, $this->signIn('yanlış')->status());
    }

    public function testLockoutAppliesPerAddressAcrossIps(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->signIn('yanlış', false, 'info@ornek.com', '198.51.100.' . $i);
        }
        self::assertSame(429, $this->signIn(self::PASSWORD, false, 'info@ornek.com', '203.0.113.9')->status());
        // Another mailbox from a fresh address is not affected.
        self::assertSame('/', $this->signIn(self::PASSWORD, false, 'satis@ornek.com', '203.0.113.9')->header('Location'));
    }

    public function testLockoutAppliesPerIpAcrossAddresses(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->signIn('yanlış', false, 'kisi' . $i . '@ornek.com');
        }
        self::assertSame(429, $this->signIn(self::PASSWORD, false, 'info@ornek.com')->status());
    }

    public function testSuccessResetsTheCounter(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->signIn('yanlış');
        }
        Clock::advance(1);
        self::assertSame('/', $this->signIn()->header('Location'));
        $this->send('POST', '/logout');
        Clock::advance(1);
        self::assertSame(422, $this->signIn('yanlış')->status(), 'Counting starts again after a success');
    }

    public function testFailuresOlderThanFifteenMinutesAreForgotten(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->signIn('yanlış');
        }
        Clock::advance(901);
        self::assertSame(422, $this->signIn('yanlış')->status());
    }

    public function testIdleSessionTimesOut(): void
    {
        $this->signIn();
        Clock::advance(SessionManager::TIMEOUT - 10);
        self::assertSame(200, $this->send('GET', '/')->status());
        Clock::advance(SessionManager::TIMEOUT + 1);

        self::assertSame('/login', $this->send('GET', '/')->header('Location'));
        self::assertStringContainsString('Uzun süre işlem yapılmadığı için', $this->send('GET', '/login')->body());
        self::assertSame([AuditLog::LOGIN_OK, AuditLog::TIMEOUT], $this->events());
        self::assertArrayNotHasKey('__Host-bkm_key', $this->jar->cookies);
    }

    public function testSignOut(): void
    {
        $this->signIn();
        $response = $this->send('POST', '/logout');
        self::assertSame('/login', $response->header('Location'));
        self::assertStringContainsString('Çıkış yaptın.', $this->send('GET', '/login')->body());
        self::assertSame('/login', $this->send('GET', '/')->header('Location'));
        self::assertSame([AuditLog::LOGIN_OK, AuditLog::LOGOUT], $this->events());
    }

    public function testKeepMeSignedIn(): void
    {
        $this->signIn(self::PASSWORD, true);
        $first = $this->jar->cookies['__Host-bkm_remember'] ?? '';
        self::assertNotSame('', $first);
        $row = $this->db()->first('SELECT email, token_hash, secret, device_label, expires_at FROM bkmt_remember_tokens');
        self::assertNotNull($row);
        self::assertSame('info@ornek.com', $row['email']);
        self::assertSame(hash('sha256', (string) \App\Services\Crypto::b64decode($first)), $row['token_hash']);
        self::assertStringNotContainsString(self::PASSWORD, (string) $row['secret']);
        self::assertSame('PHPUnit Browser', $row['device_label']);
        self::assertSame(Clock::sql(Clock::now() + 30 * 86400), $row['expires_at']);

        // Next day, new browser session: signed in again; the mail server checked the password.
        Clock::advance(86400);
        $calls = count($this->tester->calls);
        $this->reopenBrowser();
        $home = $this->send('GET', '/');
        self::assertSame(200, $home->status());
        self::assertCount($calls + 1, $this->tester->calls);
        self::assertSame(self::PASSWORD, end($this->tester->calls)['password']);
        self::assertSame(AuditLog::LOGIN_REMEMBERED, $this->events()[2]);

        // The token was replaced; the old one is worthless, the 30 days start over.
        $second = $this->jar->cookies['__Host-bkm_remember'] ?? '';
        self::assertNotSame($first, $second);
        self::assertSame(1, $this->rows('remember_tokens'));
        self::assertSame(Clock::sql(Clock::now() + 30 * 86400), $this->db()->scalar('SELECT expires_at FROM bkmt_remember_tokens'));
        self::assertSame([AuditLog::DEVICE_ADDED, AuditLog::LOGIN_OK, AuditLog::LOGIN_REMEMBERED], $this->events());
        $this->reopenBrowser();
        $this->jar->cookies['__Host-bkm_remember'] = $first;
        self::assertSame('/login', $this->send('GET', '/')->header('Location'));
        self::assertArrayNotHasKey('__Host-bkm_remember', $this->jar->cookies);
    }

    public function testTrustedDeviceStaysWhileItIsUsed(): void
    {
        $this->signIn(self::PASSWORD, true);
        foreach ([20, 20, 20] as $days) {
            Clock::advance($days * 86400);
            $this->reopenBrowser();
            self::assertSame(200, $this->send('GET', '/')->status());
        }
        self::assertSame(1, $this->rows('remember_tokens'));
    }

    public function testRememberedDeviceExpiresAfterThirtyDays(): void
    {
        $this->signIn(self::PASSWORD, true);
        Clock::advance(30 * 86400 + 1);
        $this->reopenBrowser();
        self::assertSame('/login', $this->send('GET', '/')->header('Location'));
        self::assertSame(0, $this->rows('remember_tokens'));
    }

    public function testChangedMailPasswordEndsRememberedDevice(): void
    {
        $this->signIn(self::PASSWORD, true);
        $this->reopenBrowser();
        $this->tester->imapResult = 'auth';
        self::assertSame('/login', $this->send('GET', '/')->header('Location'));
        self::assertSame(0, $this->rows('remember_tokens'));
        self::assertArrayNotHasKey('__Host-bkm_remember', $this->jar->cookies);
    }

    public function testStolenDatabaseRowAloneCannotSignIn(): void
    {
        $this->signIn(self::PASSWORD, true);
        $this->reopenBrowser();
        // An attacker who copies the database row guesses a cookie: nothing matches.
        $this->jar->cookies['__Host-bkm_remember'] = \App\Services\Crypto::b64encode(random_bytes(32));
        self::assertSame('/login', $this->send('GET', '/')->header('Location'));
        self::assertSame(1, $this->rows('remember_tokens'));
    }

    public function testSignOutForgetsThisDevice(): void
    {
        $this->signIn(self::PASSWORD, true);
        $this->send('POST', '/logout');
        self::assertSame(0, $this->rows('remember_tokens'));
        self::assertArrayNotHasKey('__Host-bkm_remember', $this->jar->cookies);
        $this->reopenBrowser();
        self::assertSame('/login', $this->send('GET', '/')->header('Location'));
    }
}
