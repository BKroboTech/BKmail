<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Kernel;
use App\Core\Migrator;
use App\Core\Paths;
use App\Core\Version;
use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Models\UserPrefs;
use App\Services\AuditLog;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeMailServerTester;
use Tests\Support\FakeMailStore;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * Settings screen (SPEC §8.6): preferences, image senders, devices and sign-out everywhere.
 */
final class SettingsTest extends TestCase
{
    use TempDirs;

    private const EMAIL = 'info@ornek.com';

    private ?Database $db = null;
    private Kernel $kernel;
    private CookieJar $jar;
    private FakeMailStore $store;

    protected function setUp(): void
    {
        $db = Database::connect(TestDatabase::configOrSkip($this));
        TestDatabase::dropTables($db);
        $this->db = $db;
        $this->useTempDirs();
        $this->installApp();
        (new Migrator($db, Paths::migrations()))->migrate();
        App::setDb($db);
        Clock::freeze(1_781_265_600);
        App::setMailTester(new FakeMailServerTester());
        $this->store = new FakeMailStore();
        App::setMailFactory(fn (): FakeMailStore => $this->store);
        $router = new Router();
        (require dirname(__DIR__, 2) . '/app/routes.php')($router);
        $this->kernel = new Kernel($router);
        $this->jar = $this->signIn();
    }

    protected function tearDown(): void
    {
        if ($this->db !== null) {
            TestDatabase::dropTables($this->db);
        }
        App::setDb(null);
        App::setMailFactory(null);
        Clock::freeze(null);
        $this->removeTempDirs();
    }

    private function signIn(bool $remember = false): CookieJar
    {
        $jar = new CookieJar();
        $_SESSION = [];
        $this->sendAs($jar, 'GET', '/login');
        $this->sendAs($jar, 'POST', '/login', ['email' => self::EMAIL, 'password' => 'x'] + ($remember ? ['remember' => '1'] : []));

        return $jar;
    }

    /** @param array<string, string> $post */
    private function sendAs(CookieJar $jar, string $method, string $path, array $post = []): Response
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }
        if ($method === 'POST') {
            $post += ['_csrf' => Csrf::token()];
        }

        return $jar->take($this->kernel->handle(new Request($method, $path, $query, $post, ['HTTPS' => 'on'], $jar->cookies)));
    }

    /** @param array<string, string> $post */
    private function send(string $method, string $path, array $post = []): Response
    {
        return $this->sendAs($this->jar, $method, $path, $post);
    }

    private function prefs(): UserPrefs
    {
        self::assertNotNull($this->db);

        return new UserPrefs($this->db);
    }

    private function events(string $event): int
    {
        self::assertNotNull($this->db);

        return count((new AuditLog($this->db))->recent(self::EMAIL, 100, [$event]));
    }

    public function testEveryPageRendersInAllLanguages(): void
    {
        foreach (['tr', 'en', 'de'] as $lang) {
            $this->send('GET', '/settings?lang=' . $lang);
            foreach (['', '/signature', '/images', '/security', '/about'] as $page) {
                $response = $this->send('GET', '/settings' . $page);
                self::assertSame(200, $response->status(), $page);
                self::assertDoesNotMatchRegularExpression('/>\s*(settings|desk|keys)\.[a-z_.]+/', $response->body(), $page);
            }
        }
        self::assertStringContainsString(Version::current(), $this->send('GET', '/settings/about')->body());
    }

    public function testPageSizeIsSavedAndUsedByTheList(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->store->add('INBOX', 'Ayşe', 'ayse@ornek.com', 'Konu ' . $i, Clock::now());
        }
        self::assertStringNotContainsString('data-more', $this->send('GET', '/')->body());

        $response = $this->send('POST', '/settings/mailbox', ['page_size' => '25']);
        self::assertSame(303, $response->status());
        self::assertSame(25, $this->prefs()->pageSize(self::EMAIL));
        self::assertStringContainsString('data-more', $this->send('GET', '/')->body());
        self::assertStringContainsString('value="25" aria-pressed="true"', $this->send('GET', '/settings')->body());
        self::assertSame(1, $this->events(AuditLog::SETTINGS_CHANGED));
    }

    public function testValuesThatAreNotOfferedAreRefused(): void
    {
        $this->send('POST', '/settings/mailbox', ['page_size' => '5000']);
        $this->send('POST', '/settings/mailbox', ['timeout' => '999999']);
        self::assertSame(50, $this->prefs()->pageSize(self::EMAIL));
        self::assertSame(1800, $this->prefs()->sessionState(self::EMAIL)['timeout']);
        self::assertSame(0, $this->events(AuditLog::SETTINGS_CHANGED));
    }

    public function testChoosingOneValueKeepsTheOther(): void
    {
        $this->send('POST', '/settings/mailbox', ['page_size' => '100']);
        $this->send('POST', '/settings/mailbox', ['timeout' => '60']);
        self::assertSame(100, $this->prefs()->pageSize(self::EMAIL));
        self::assertSame(3600, $this->prefs()->sessionState(self::EMAIL)['timeout']);
    }

    public function testLongerTimeoutKeepsTheSessionOpen(): void
    {
        $this->send('POST', '/settings/mailbox', ['timeout' => '60']);
        Clock::advance(50 * 60);
        self::assertSame(200, $this->send('GET', '/settings')->status());
        Clock::advance(61 * 60);
        self::assertSame('/login', $this->send('GET', '/settings')->header('Location'));
    }

    public function testShorterTimeoutAppliesToAnotherOpenSession(): void
    {
        $other = $this->signIn();
        $otherSession = $_SESSION;
        $this->jar = $this->signIn();
        $this->send('POST', '/settings/mailbox', ['timeout' => '15']);
        $_SESSION = $otherSession;
        Clock::advance(16 * 60);
        self::assertSame('/login', $this->sendAs($other, 'GET', '/settings')->header('Location'));
    }

    public function testSignatureIsKeptBetweenSessions(): void
    {
        $this->send('POST', '/settings/signature', ['signature' => 'Ayşe <b>Yılmaz</b>']);
        $this->jar = $this->signIn();
        self::assertStringContainsString('Ayşe &lt;b&gt;Yılmaz&lt;/b&gt;</textarea>', $this->send('GET', '/settings/signature')->body());
    }

    public function testImageSenderCanBeRemoved(): void
    {
        $this->prefs()->allowImagesFrom(self::EMAIL, 'bulten@ornek.com', ['lang' => 'tr', 'theme' => 'auto']);
        $this->prefs()->allowImagesFrom(self::EMAIL, 'haber@ornek.com', ['lang' => 'tr', 'theme' => 'auto']);
        self::assertStringContainsString('bulten@ornek.com', $this->send('GET', '/settings/images')->body());

        $this->send('POST', '/settings/images', ['sender' => 'bulten@ornek.com']);
        self::assertSame(['haber@ornek.com'], $this->prefs()->imageSenders(self::EMAIL));
    }

    public function testRememberedDeviceIsListedAsThisDevice(): void
    {
        $this->jar = $this->signIn(true);
        $html = $this->send('GET', '/settings/security')->body();
        self::assertStringContainsString('Bu cihaz', $html);
        self::assertStringContainsString('Giriş yapıldı', $html);
    }

    public function testRemovingADeviceEndsItsOpenSession(): void
    {
        $other = $this->signIn(true);
        $otherSession = $_SESSION;
        $this->jar = $this->signIn();
        self::assertNotNull($this->db);
        $id = (int) ($this->db->first('SELECT id FROM bkmt_remember_tokens')['id'] ?? 0);

        $this->send('POST', '/settings/devices', ['id' => (string) $id]);
        self::assertSame(1, $this->events(AuditLog::DEVICE_REMOVED));
        $_SESSION = $otherSession;
        self::assertSame('/login', $this->sendAs($other, 'GET', '/settings')->header('Location'));
    }

    public function testTrustedDeviceCanBeNamed(): void
    {
        $this->jar = $this->signIn(true);
        self::assertNotNull($this->db);
        $id = (int) ($this->db->first('SELECT id FROM bkmt_remember_tokens')['id'] ?? 0);

        $this->send('POST', '/settings/devices/rename', ['id' => (string) $id, 'name' => "  Is bilgisayari\x01 "]);
        self::assertSame('Is bilgisayari', $this->db->scalar('SELECT name FROM bkmt_remember_tokens'));
        self::assertStringContainsString('Is bilgisayari', $this->send('GET', '/settings/security')->body());

        $this->send('POST', '/settings/devices/rename', ['id' => (string) $id, 'name' => '']);
        self::assertNull($this->db->scalar('SELECT name FROM bkmt_remember_tokens'));
    }

    public function testDeviceOfAnotherMailboxCannotBeRenamed(): void
    {
        self::assertNotNull($this->db);
        $this->db->execute(
            'INSERT INTO bkmt_remember_tokens (email, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)',
            ['ali@ornek.com', str_repeat('b', 64), Clock::sql(Clock::now() + 3600), Clock::sql()]
        );
        $id = (int) ($this->db->first('SELECT id FROM bkmt_remember_tokens')['id'] ?? 0);

        $this->send('POST', '/settings/devices/rename', ['id' => (string) $id, 'name' => 'Ele gecirildi']);
        self::assertNull($this->db->scalar('SELECT name FROM bkmt_remember_tokens'));
    }

    public function testDeviceOfAnotherMailboxCannotBeRemoved(): void
    {
        self::assertNotNull($this->db);
        $this->db->execute(
            'INSERT INTO bkmt_remember_tokens (email, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)',
            ['ali@ornek.com', str_repeat('a', 64), Clock::sql(Clock::now() + 3600), Clock::sql()]
        );
        $id = (int) ($this->db->first('SELECT id FROM bkmt_remember_tokens')['id'] ?? 0);

        $this->send('POST', '/settings/devices', ['id' => (string) $id]);
        self::assertNotNull($this->db->first('SELECT id FROM bkmt_remember_tokens WHERE id = ?', [$id]));
    }

    public function testSignOutEverywhereNeedsConfirmation(): void
    {
        $this->send('POST', '/settings/sessions');
        self::assertSame(200, $this->send('GET', '/settings')->status());
        self::assertSame(0, $this->events(AuditLog::SESSIONS_CLOSED));
    }

    public function testSignOutEverywhereEndsEverySessionAndDevice(): void
    {
        $other = $this->signIn();
        $otherSession = $_SESSION;
        $this->jar = $this->signIn(true);

        $response = $this->send('POST', '/settings/sessions', ['confirm' => '1']);
        self::assertSame('/login', $response->header('Location'));
        self::assertSame('/login', $this->send('GET', '/settings')->header('Location'));
        self::assertNotNull($this->db);
        self::assertNull($this->db->first('SELECT id FROM bkmt_remember_tokens'));
        self::assertSame(1, $this->events(AuditLog::SESSIONS_CLOSED));

        $_SESSION = $otherSession;
        self::assertSame('/login', $this->sendAs($other, 'GET', '/settings')->header('Location'));

        // Signing in again works with the new epoch.
        $this->jar = $this->signIn();
        self::assertSame(200, $this->send('GET', '/settings')->status());
    }

    public function testSettingsFormsNeedACsrfToken(): void
    {
        foreach (['mailbox', 'signature', 'images', 'devices', 'sessions'] as $form) {
            $response = $this->send('POST', '/settings/' . $form, ['_csrf' => 'wrong', 'confirm' => '1']);
            self::assertSame(419, $response->status(), $form);
        }
    }
}
