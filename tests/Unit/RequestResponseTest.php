<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Request;
use App\Http\Response;
use PHPUnit\Framework\TestCase;

final class RequestResponseTest extends TestCase
{
    public function testPathIsNormalized(): void
    {
        self::assertSame('/', Request::normalizePath(''));
        self::assertSame('/setup/1', Request::normalizePath('/setup/1/'));
        self::assertSame('/setup', Request::normalizePath('//setup//'));
        self::assertSame('/app', Request::normalizePath('/public/../app'));
        self::assertSame('/', Request::normalizePath('/../../'));
    }

    public function testHttpsDetection(): void
    {
        self::assertFalse((new Request('GET', '/', server: []))->isHttps());
        self::assertTrue((new Request('GET', '/', server: ['HTTPS' => 'on']))->isHttps());
        self::assertFalse((new Request('GET', '/', server: ['HTTPS' => 'off']))->isHttps());
        self::assertTrue((new Request('GET', '/', server: ['SERVER_PORT' => 443]))->isHttps());
        self::assertTrue((new Request('GET', '/', server: ['HTTP_X_FORWARDED_PROTO' => 'https']))->isHttps());
    }

    public function testHostHeaderIsSanitized(): void
    {
        self::assertSame('mail.ornek.com', (new Request('GET', '/', server: ['HTTP_HOST' => 'Mail.Ornek.com']))->host());
        self::assertSame('localhost:8080', (new Request('GET', '/', server: ['HTTP_HOST' => 'localhost:8080']))->host());
        self::assertSame('localhost', (new Request('GET', '/', server: ['HTTP_HOST' => 'evil.com/<script>']))->host());
        self::assertSame('localhost', (new Request('GET', '/', server: ['HTTP_HOST' => "a\r\nb"]))->host());
    }

    public function testOnlyStringInputIsReturned(): void
    {
        $r = new Request('POST', '/', ['q' => ['x']], ['a' => 'b', 'arr' => ['c']]);
        self::assertNull($r->query('q'));
        self::assertSame('b', $r->input('a'));
        self::assertSame('d', $r->input('arr', 'd'));
    }

    public function testRedirectsStayOnThisSite(): void
    {
        self::assertSame('/setup/2', Response::redirect('/setup/2')->header('Location'));
        self::assertSame('/', Response::redirect('https://evil.example.com')->header('Location'));
        self::assertSame('/', Response::redirect('//evil.example.com')->header('Location'));
        self::assertSame('/', Response::redirect('/\\evil.example.com')->header('Location'));
        self::assertSame(303, Response::redirect('/')->status());
    }

    public function testRedirectTargetsWithControlCharactersAreRefused(): void
    {
        foreach (["/\r/evil.example.com", "/\n/evil.example.com", "/\r\n/evil.example.com", "/\t/evil.example.com", "/\0/evil.example.com"] as $target) {
            self::assertSame('/', Response::redirect($target)->header('Location'), bin2hex($target));
            self::assertSame('/', \App\Controllers\MailboxController::localPath($target), bin2hex($target));
        }
        self::assertSame('/?folder=INBOX.Sent', \App\Controllers\MailboxController::localPath('/?folder=INBOX.Sent'));
    }

    public function testResponsesDropThePhpVersionHeader(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Http/Response.php');
        self::assertStringContainsString("header_remove('X-Powered-By')", $source);
    }

    public function testHeaderValuesCannotInjectNewLines(): void
    {
        $r = (new Response())->withHeader('X-Test', "a\r\nSet-Cookie: x=1");
        self::assertSame('aSet-Cookie: x=1', $r->header('X-Test'));
    }
}
