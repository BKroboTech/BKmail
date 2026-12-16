<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\AuthController;
use App\Core\App;
use App\Core\Kernel;
use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Services\SessionManager;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeMailServerTester;
use Tests\Support\TempDirs;

/**
 * Sign-in page and the sign-in gate without a database. The full flow against
 * MySQL is in tests/Integration/AuthFlowTest.php.
 */
final class AuthPageTest extends TestCase
{
    use TempDirs;

    private Kernel $kernel;
    private FakeMailServerTester $tester;

    protected function setUp(): void
    {
        $this->useTempDirs();
        $this->installApp();
        $this->tester = new FakeMailServerTester();
        App::setMailTester($this->tester);
        $router = new Router();
        (require dirname(__DIR__, 2) . '/app/routes.php')($router);
        $router->get('/private', static fn (): Response => Response::html('private'));
        $this->kernel = new Kernel($router);
    }

    protected function tearDown(): void
    {
        $this->removeTempDirs();
    }

    public function testPagesNeedASignedInUser(): void
    {
        self::assertSame('/login', $this->kernel->handle(new Request('GET', '/'))->header('Location'));
        self::assertSame('/login', $this->kernel->handle(new Request('GET', '/private'))->header('Location'));
        self::assertSame('/login', $this->kernel->handle(new Request('POST', '/logout', post: ['_csrf' => Csrf::token()]))->header('Location'));
    }

    public function testSignInPageFollowsTheDesign(): void
    {
        $response = $this->kernel->handle(new Request('GET', '/login'));
        self::assertSame(200, $response->status());
        $html = $response->body();
        self::assertStringContainsString('Tekrar hoş geldin', $html);
        self::assertStringContainsString('ornek.com posta kutun', $html);
        self::assertStringContainsString('name="_csrf"', $html);
        self::assertStringContainsString('autocomplete="current-password"', $html);
        self::assertStringContainsString('name="remember" value="1"', $html);
        self::assertStringNotContainsString('name="remember" value="1" checked', $html);
        self::assertStringContainsString('/assets/js/login.js', $html);
        self::assertStringNotContainsString('<script>', $html, 'No inline scripts (CSP)');
        self::assertStringNotContainsString('style="', $html, 'No inline styles (CSP)');
    }

    public function testEnglishSignInPage(): void
    {
        $response = $this->kernel->handle(new Request('GET', '/login', ['lang' => 'en']));
        self::assertStringContainsString('Welcome back', $response->body());
        self::assertSame('en', $response->cookie('bkm_lang'));
    }

    public function testEmptyFormIsRejectedWithoutContactingTheServer(): void
    {
        $this->kernel->handle(new Request('GET', '/login'));
        $response = $this->kernel->handle(new Request('POST', '/login', post: ['_csrf' => Csrf::token(), 'email' => ' ', 'password' => '']));
        self::assertSame(422, $response->status());
        self::assertStringContainsString('E-posta adresini ve şifreni gir.', $response->body());
        self::assertSame([], $this->tester->calls);
    }

    public function testSignInFormNeedsCsrfToken(): void
    {
        $response = $this->kernel->handle(new Request('POST', '/login', post: ['email' => 'info@ornek.com', 'password' => 'x']));
        self::assertSame(419, $response->status());
        self::assertSame([], $this->tester->calls);
    }

    public function testSignedInUserIsSentAwayFromTheSignInPage(): void
    {
        // An open session is checked against the mailbox's session state (SPEC §8.6).
        $db = \App\Core\Database::connect(\Tests\Support\TestDatabase::configOrSkip($this));
        \Tests\Support\TestDatabase::dropTables($db);
        (new \App\Core\Migrator($db, \App\Core\Paths::migrations()))->migrate();
        App::setDb($db);
        $this->kernel->handle(new Request('GET', '/login'));
        SessionManager::login('info@ornek.com', 'secret', false);
        $key = (string) \App\Http\Cookies::drain()[0]['value'];
        self::assertSame('/', $this->kernel->handle(new Request('GET', '/login', cookies: ['bkm_key' => $key]))->header('Location'));
        \Tests\Support\TestDatabase::dropTables($db);
        App::setDb(null);
    }

    public function testSignInPageHasAThemeButton(): void
    {
        $html = $this->kernel->handle(new Request('GET', '/login'))->body();
        self::assertStringContainsString('action="/theme"', $html);
        self::assertStringContainsString('name="back" value="/login"', $html);
        self::assertStringContainsString('Temayı değiştir', $html);
        self::assertStringNotContainsString('data-theme=', explode('<head>', $html)[0], 'Automatic theme by default');
    }

    public function testGuestThemeComesFromItsCookie(): void
    {
        $html = $this->kernel->handle(new Request('GET', '/login', cookies: ['bkm_theme' => 'dark']))->body();
        self::assertStringContainsString('<html lang="tr" data-theme="dark">', $html);
        $html = $this->kernel->handle(new Request('GET', '/login', cookies: ['bkm_theme' => 'evil"><script>']))->body();
        self::assertStringContainsString('<html lang="tr">', $html);
    }

    public function testGuestCanChangeTheme(): void
    {
        $this->kernel->handle(new Request('GET', '/login'));
        $response = $this->kernel->handle(new Request('POST', '/theme', post: ['_csrf' => Csrf::token(), 'theme' => 'light', 'back' => '/login']));
        self::assertSame('/login', $response->header('Location'));
        self::assertSame('light', $response->cookie('bkm_theme'));

        $bad = $this->kernel->handle(new Request('POST', '/theme', post: ['_csrf' => Csrf::token(), 'theme' => 'pink', 'back' => 'https://evil.example.com']));
        self::assertSame('/', $bad->header('Location'));
        self::assertNull($bad->cookie('bkm_theme'));
    }

    public function testDurationFormat(): void
    {
        self::assertSame('1:00', AuthController::duration(60));
        self::assertSame('4:05', AuthController::duration(245));
        self::assertSame('0:00', AuthController::duration(-3));
    }
}
