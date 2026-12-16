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
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeMailServerTester;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * App shell, theme and language preferences of a signed-in mailbox (SPEC §8.6, §10).
 */
final class ShellTest extends TestCase
{
    use TempDirs;

    private ?Database $db = null;
    private Kernel $kernel;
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
        Clock::freeze(1_781_265_600); // Friday 12 June 2026, 12:00 UTC
        App::setMailTester(new FakeMailServerTester());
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

    /** @return array<string, mixed>|null */
    private function prefs(): ?array
    {
        self::assertNotNull($this->db);

        return $this->db->first('SELECT lang, theme FROM bkmt_user_prefs WHERE email = ?', ['info@ornek.com']);
    }

    public function testInboxShellFollowsTheDesign(): void
    {
        $html = $this->send('GET', '/')->body();
        self::assertStringContainsString('Gelen kutusu', $html);
        self::assertStringContainsString('Cuma, 12 Haziran', $html);
        self::assertStringContainsString('class="tabbar"', $html);
        self::assertStringContainsString('<a class="tabbar__item" href="/" aria-current="page">', $html);
        foreach (['/folders', '/compose', '/starred', '/settings'] as $href) {
            self::assertStringContainsString('href="' . $href . '"', $html);
            self::assertSame(200, $this->send('GET', $href)->status());
        }
        self::assertStringContainsString('data-compose', $this->send('GET', '/compose')->body());
        self::assertStringNotContainsString('style="', $html);
        self::assertStringContainsString('/assets/css/fonts.css', $html);
    }

    public function testThemeIsSavedForTheMailbox(): void
    {
        self::assertNull($this->prefs());
        $this->send('POST', '/theme', ['theme' => 'dark', 'back' => '/settings']);
        self::assertSame(['lang' => 'tr', 'theme' => 'dark'], $this->prefs());

        $settings = $this->send('GET', '/settings')->body();
        self::assertStringContainsString('data-theme="dark"', $settings);
        self::assertStringContainsString('value="dark" aria-pressed="true"', $settings);

        // Another device without the theme cookie still gets the saved theme.
        unset($this->jar->cookies['__Host-bkm_theme']);
        self::assertStringContainsString('data-theme="dark"', $this->send('GET', '/')->body());

        $this->send('POST', '/theme', ['theme' => 'auto', 'back' => '/settings']);
        self::assertSame('auto', $this->prefs()['theme'] ?? null);
        self::assertStringNotContainsString('data-theme=', explode('<head>', $this->send('GET', '/')->body())[0]);
    }

    public function testLanguageIsSavedForTheMailbox(): void
    {
        $english = $this->send('GET', '/settings?lang=en')->body();
        self::assertStringContainsString('Appearance', $english);
        self::assertSame('en', $this->prefs()['lang'] ?? null);

        // Without the language cookie the saved language still applies.
        unset($this->jar->cookies['__Host-bkm_lang']);
        $html = $this->send('GET', '/')->body();
        self::assertStringContainsString('<html lang="en"', $html);
        self::assertStringContainsString('Friday, 12 June', $html);
    }
}
