<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Http\SecurityHeaders;
use App\Http\Session;
use PHPUnit\Framework\TestCase;

final class SecurityTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testCsrfTokenIsStableAndVerified(): void
    {
        $token = Csrf::token();
        self::assertSame(64, strlen($token));
        self::assertSame($token, Csrf::token());
        self::assertTrue(Csrf::verify($token));
        self::assertFalse(Csrf::verify(null));
        self::assertFalse(Csrf::verify(''));
        self::assertFalse(Csrf::verify(str_repeat('0', 64)));
    }

    public function testCsrfFromFormFieldOrHeader(): void
    {
        $token = Csrf::token();
        self::assertTrue(Csrf::verifyRequest(new Request('POST', '/', post: ['_csrf' => $token])));
        self::assertTrue(Csrf::verifyRequest(new Request('POST', '/', server: ['HTTP_X_CSRF_TOKEN' => $token])));
        self::assertFalse(Csrf::verifyRequest(new Request('POST', '/')));
    }

    public function testRotationInvalidatesTheOldToken(): void
    {
        $token = Csrf::token();
        Csrf::rotate();
        self::assertFalse(Csrf::verify($token));
    }

    public function testNoTokenWithoutSession(): void
    {
        self::assertFalse(Csrf::verify('abc'));
    }

    public function testSecurityHeaders(): void
    {
        $r = SecurityHeaders::apply(Response::html('x'), true);
        $csp = (string) $r->header('Content-Security-Policy');
        self::assertStringContainsString("script-src 'self'", $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertStringContainsString("object-src 'none'", $csp);
        self::assertStringNotContainsString('unsafe-inline', $csp);
        self::assertStringNotContainsString('http', $csp);
        self::assertSame('DENY', $r->header('X-Frame-Options'));
        self::assertSame('nosniff', $r->header('X-Content-Type-Options'));
        self::assertSame('no-referrer', $r->header('Referrer-Policy'));
        self::assertNotNull($r->header('Permissions-Policy'));
        self::assertStringContainsString('max-age=', (string) $r->header('Strict-Transport-Security'));
        self::assertSame('no-store, private', $r->header('Cache-Control'));
    }

    public function testNoHstsOverPlainHttp(): void
    {
        self::assertNull(SecurityHeaders::apply(Response::html('x'), false)->header('Strict-Transport-Security'));
    }

    public function testSessionCookieUsesHostPrefixOnlyOverHttps(): void
    {
        self::assertSame('__Host-bkm_session', Session::name(true));
        self::assertSame('bkm_session', Session::name(false));
    }

    public function testFlashMessagesAreReadOnce(): void
    {
        Session::flash('notice', 'hello');
        self::assertSame('hello', Session::flash('notice'));
        self::assertNull(Session::flash('notice'));
    }
}
