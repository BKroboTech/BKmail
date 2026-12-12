<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testMatchesStaticAndParameterRoutes(): void
    {
        $r = new Router();
        $r->get('/', static fn () => null);
        $r->get('/mail/{folder}/{uid}', static fn () => null, ['csrf' => false]);

        self::assertSame(200, $r->match('GET', '/')['status']);
        $m = $r->match('GET', '/mail/INBOX/42');
        self::assertSame(200, $m['status']);
        self::assertSame(['folder' => 'INBOX', 'uid' => '42'], $m['params'] ?? null);
        self::assertFalse(($m['options'] ?? [])['csrf']);
    }

    public function testCsrfIsOnByDefault(): void
    {
        $r = new Router();
        $r->post('/x', static fn () => null);
        self::assertTrue(($r->match('POST', '/x')['options'] ?? [])['csrf']);
    }

    public function testUnknownPathIs404AndWrongMethodIs405(): void
    {
        $r = new Router();
        $r->get('/settings', static fn () => null);

        self::assertSame(404, $r->match('GET', '/nope')['status']);
        $m = $r->match('POST', '/settings');
        self::assertSame(405, $m['status']);
        self::assertSame(['GET'], $m['allow'] ?? null);
    }

    public function testHeadIsServedByGetRoutes(): void
    {
        $r = new Router();
        $r->get('/', static fn () => null);
        self::assertSame(200, $r->match('HEAD', '/')['status']);
    }

    public function testParametersDoNotCrossSegmentsOrUseRegexFromPattern(): void
    {
        $r = new Router();
        $r->get('/a.b/{id}', static fn () => null);
        self::assertSame(404, $r->match('GET', '/aXb/1')['status']);
        self::assertSame(404, $r->match('GET', '/a.b/1/2')['status']);
        self::assertSame(200, $r->match('GET', '/a.b/1')['status']);
    }
}
