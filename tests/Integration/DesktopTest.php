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
use App\Models\Folder;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeMailServerTester;
use Tests\Support\FakeMailStore;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * Server side of the desktop layout and the shortcuts (SPEC §8.2, §8.8).
 */
final class DesktopTest extends TestCase
{
    use TempDirs;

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
        $this->store->add('INBOX', 'Ayşe Yılmaz', 'ayse@ornek.com', 'Kurs kaydı', Clock::now());
        App::setMailFactory(fn (): FakeMailStore => $this->store);
        $router = new Router();
        (require dirname(__DIR__, 2) . '/app/routes.php')($router);
        $this->kernel = new Kernel($router);
        $this->jar = new CookieJar();
        $this->send('GET', '/login');
        $this->send('POST', '/login', ['email' => 'info@ornek.com', 'password' => 'x']);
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

    /** @param array<string, string> $post */
    private function send(string $method, string $path, array $post = []): Response
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }
        if ($method === 'POST') {
            $post += ['_csrf' => Csrf::token()];
        }

        return $this->jar->take($this->kernel->handle(new Request($method, $path, $query, $post, ['HTTPS' => 'on'], $this->jar->cookies)));
    }

    public function testOfflinePageIsPublicAndHoldsNoMailboxData(): void
    {
        $this->jar = new CookieJar();
        $_SESSION = [];
        $response = $this->send('GET', '/offline');
        self::assertSame(200, $response->status());
        self::assertStringContainsString('Bağlantı yok', $response->body());
        self::assertStringNotContainsString('info@ornek.com', $response->body());
        self::assertStringNotContainsString('name="_csrf"', $response->body());
    }

    public function testShortcutsCanBeTurnedOff(): void
    {
        self::assertStringContainsString('data-shortcuts-enabled', $this->send('GET', '/')->body());
        self::assertStringContainsString('data-shortcuts-open', $this->send('GET', '/settings')->body());
    }

    public function testListScreensHaveAReadingPane(): void
    {
        foreach (['/', '/starred', '/?folder=INBOX.Sent', '/search?q=kurs'] as $path) {
            $html = $this->send('GET', $path)->body();
            self::assertStringContainsString('data-reading-pane', $html, $path);
            self::assertStringContainsString('data-sidebar', $html, $path);
        }
        self::assertStringNotContainsString('data-reading-pane', $this->send('GET', '/settings')->body());
    }

    public function testMessagePartialIsAFragment(): void
    {
        $response = $this->send('GET', '/message?folder=INBOX&uid=1&partial=pane');
        self::assertSame(200, $response->status());
        self::assertStringContainsString('Kurs kaydı', $response->body());
        self::assertStringContainsString('reader-actions', $response->body());
        self::assertStringNotContainsString('<html', $response->body());
        self::assertStringNotContainsString('data-sidebar', $response->body());
    }

    public function testMessagePartialNeedsASession(): void
    {
        $this->jar = new CookieJar();
        $_SESSION = [];
        $response = $this->send('GET', '/message?folder=INBOX&uid=1&partial=pane');
        self::assertSame('/login', $response->header('Location'));
    }

    public function testSidebarListsFoldersWithUnreadCounts(): void
    {
        $html = $this->send('GET', '/mail/sidebar')->body();
        // The loaded folder list replaces the static one, so it must keep the calendar link.
        self::assertStringContainsString('href="/calendar"', $html);
        self::assertStringContainsString('Gelen kutusu', $html);
        self::assertStringContainsString('href="/starred"', $html);
        self::assertStringContainsString('<span class="sidebar__count">1', $html);
        self::assertStringContainsString('Robotik', $html);
        self::assertStringNotContainsString('data-quota', $html);
    }

    public function testSidebarShowsTheQuotaWhenTheServerReportsOne(): void
    {
        $this->store->quota = ['used' => 421_888, 'limit' => 3_145_728];
        self::assertStringContainsString('data-quota>Kota:', $this->send('GET', '/mail/sidebar')->body());
    }

    public function testSidebarEscapesFolderNames(): void
    {
        $this->store = new FakeMailStore([new Folder('INBOX', 'INBOX', 'inbox'), new Folder('INBOX.x', '<img src=x>')]);
        $html = $this->send('GET', '/mail/sidebar')->body();
        self::assertStringNotContainsString('<img src=x>', $html);
        self::assertStringContainsString('&lt;img src=x&gt;', $html);
    }

    public function testListPagesDoNotAskForTheQuota(): void
    {
        $this->send('GET', '/');
        self::assertNotContains('quota', $this->store->calls);
    }

    public function testShortcutHelpListsEveryKey(): void
    {
        $html = $this->send('GET', '/')->body();
        self::assertStringContainsString('data-shortcuts', $html);
        foreach (['c', 'r', 'a', 'f', 'e', 'Del', 'j', 'k', '/', '?'] as $key) {
            self::assertStringContainsString('<kbd>' . $key . '</kbd>', $html);
        }
    }

    public function testReaderMarksTheShortcutTargets(): void
    {
        $html = $this->send('GET', '/message?folder=INBOX&uid=1')->body();
        foreach (['data-key="r"', 'data-key="a"', 'data-key="f"', 'reader-bar__delete'] as $target) {
            self::assertStringContainsString($target, $html);
        }
    }
}
