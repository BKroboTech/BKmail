<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Clock;
use App\Http\Cookies;
use App\Http\Csrf;
use App\Http\Request;
use App\Services\Crypto;
use App\Services\SessionManager;
use PHPUnit\Framework\TestCase;

final class SessionManagerTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        Cookies::drain();
        Clock::freeze(1_800_000_000);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        Cookies::drain();
        Clock::freeze(null);
    }

    /** Signs in and returns the key cookie the browser would hold. */
    private function signIn(bool $https = true): string
    {
        SessionManager::login('info@ornek.com', 'gizli-şifre', $https);
        $cookies = Cookies::drain();
        self::assertCount(1, $cookies);
        self::assertSame($https ? '__Host-bkm_key' : 'bkm_key', $cookies[0]['name']);
        self::assertSame(0, $cookies[0]['expires'], 'Key cookie ends with the browser session');
        self::assertSame($https, $cookies[0]['secure']);
        SessionManager::resetRequest(); // the following calls stand for later requests

        return $cookies[0]['value'];
    }

    public function testTheLoginRequestItselfCanReadThePassword(): void
    {
        SessionManager::login('info@ornek.com', 'gizli-şifre', true);
        // The key cookie is only on its way to the browser, but the mailbox opens in this request too.
        self::assertSame('info@ornek.com', SessionManager::email(self::request(null)));
        self::assertSame('gizli-şifre', SessionManager::password(self::request(null)));
        SessionManager::resetRequest();
        self::assertNull(SessionManager::password(self::request(null)));
    }

    private static function request(?string $key, bool $https = true): Request
    {
        $cookies = $key === null ? [] : [Cookies::name(SessionManager::KEY_COOKIE, $https) => $key];

        return new Request('GET', '/', server: $https ? ['HTTPS' => 'on'] : [], cookies: $cookies);
    }

    public function testPasswordIsOnlyStoredEncrypted(): void
    {
        $key = $this->signIn();
        self::assertStringNotContainsString('gizli', serialize($_SESSION));
        self::assertStringNotContainsString($key, serialize($_SESSION));
        self::assertSame('info@ornek.com', SessionManager::email(self::request($key)));
        self::assertSame('gizli-şifre', SessionManager::password(self::request($key)));
    }

    public function testSessionFileAloneRevealsNothing(): void
    {
        $this->signIn();
        self::assertNull(SessionManager::password(self::request(null)));
        self::assertNull(SessionManager::password(self::request(Crypto::b64encode(Crypto::randomKey()))));
    }

    public function testMissingKeyCookieSignsOut(): void
    {
        $this->signIn();
        self::assertNull(SessionManager::email(self::request(null)));
        self::assertArrayNotHasKey('auth', $_SESSION);
    }

    public function testCookieAloneIsNotASession(): void
    {
        $key = $this->signIn();
        $_SESSION = [];
        self::assertNull(SessionManager::email(self::request($key)));
        self::assertNull(SessionManager::password(self::request($key)));
    }

    public function testIdleTimeoutAfterThirtyMinutes(): void
    {
        $key = $this->signIn();
        Clock::advance(SessionManager::TIMEOUT - 1);
        self::assertSame('info@ornek.com', SessionManager::email(self::request($key)), 'Activity refreshes the timer');
        Clock::advance(SessionManager::TIMEOUT);
        self::assertSame('info@ornek.com', SessionManager::email(self::request($key)));
        Clock::advance(SessionManager::TIMEOUT + 1);
        self::assertNull(SessionManager::email(self::request($key)));
        self::assertSame('info@ornek.com', SessionManager::takeTimedOut());
        self::assertNull(SessionManager::takeTimedOut());
        self::assertSame('bkm_key', ltrim(str_replace('__Host-', '', Cookies::drain()[0]['name'])));
    }

    public function testSignInRotatesCsrfTokenAndLogoutClearsEverything(): void
    {
        $before = Csrf::token();
        $key = $this->signIn();
        self::assertFalse(Csrf::verify($before));

        SessionManager::logout(true);
        self::assertNull(SessionManager::email(self::request($key)));
        $forget = Cookies::drain();
        self::assertSame('__Host-bkm_key', $forget[0]['name']);
        self::assertSame('', $forget[0]['value']);
        self::assertSame(1, $forget[0]['expires']);
    }

    public function testPlainHttpUsesCookieWithoutHostPrefix(): void
    {
        $key = $this->signIn(false);
        self::assertSame('info@ornek.com', SessionManager::email(self::request($key, false)));
    }
}
