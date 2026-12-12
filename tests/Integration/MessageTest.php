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
use App\Services\MailStore;
use App\Services\MailStoreException;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeMailServerTester;
use Tests\Support\FakeMailStore;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * Reading a message against an in-memory mailbox (SPEC §6, §8.3).
 */
final class MessageTest extends TestCase
{
    use TempDirs;

    private const NOW = 1_781_265_600; // Friday 12 June 2026, 12:00 UTC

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
        Clock::freeze(self::NOW);
        App::setMailTester(new FakeMailServerTester());
        $this->store = new FakeMailStore();
        App::setMailFactory(fn (): MailStore => $this->store);
        $router = new Router();
        (require dirname(__DIR__, 2) . '/app/routes.php')($router);
        $this->kernel = new Kernel($router);
        $this->jar = new CookieJar();
        $this->send('GET', '/login');
        $this->send('POST', '/login', ['email' => 'info@ornek.com', 'password' => 'gizli']);
    }

    protected function tearDown(): void
    {
        if ($this->db !== null) {
            TestDatabase::dropTables($this->db);
        }
        App::setMailFactory(null);
        App::setDb(null);
        $this->removeTempDirs();
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, string> $server
     */
    private function send(string $method, string $path, array $post = [], array $server = []): Response
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }
        if ($method === 'POST') {
            $post += ['_csrf' => Csrf::token()];
        }

        return $this->jar->take($this->kernel->handle(new Request($method, $path, $query, $post, ['HTTPS' => 'on'] + $server, $this->jar->cookies)));
    }

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private function seedRich(string $folder = 'INBOX', bool $seen = false): int
    {
        $raw = str_replace("\n", "\r\n", <<<MAIL
From: =?UTF-8?B?QXnFn2UgWcSxbG1heg==?= <ayse@ornek.com>
To: info@ornek.com
Cc: Can <can@ornek.com>
Subject: =?UTF-8?Q?Arduino_kursu_kayd=C4=B1?=
Date: Fri, 12 Jun 2026 11:50:00 +0000
MIME-Version: 1.0
Content-Type: multipart/mixed; boundary="mix"

--mix
Content-Type: multipart/alternative; boundary="alt"

--alt
Content-Type: text/plain; charset=utf-8

Merhaba Hocam, <b>oğlum</b> için kayıt: https://ornek.com/kurs
--alt
Content-Type: multipart/related; boundary="rel"

--rel
Content-Type: text/html; charset=utf-8

<p onclick="alert(1)">Merhaba Hocam, oğlum Can için kayıt.</p><script>alert(2)</script><img src="cid:logo@x" alt="logo"><img src="https://izleme.example.com/p.gif" alt="piksel">
--rel
Content-Type: image/png
Content-ID: <logo@x>
Content-Transfer-Encoding: base64

{$this->png()}
--rel--
--alt--
--mix
Content-Type: application/pdf; name="kayit.pdf"
Content-Disposition: attachment; filename*=UTF-8''Kay%C4%B1t%20formu.pdf
Content-Transfer-Encoding: base64

JVBERi0xLjQK
--mix
Content-Type: text/html; name="../../sayfa.html"
Content-Disposition: attachment; filename="../../sayfa.html"

<script>alert(3)</script>
--mix--
MAIL);

        return $this->store->addRaw($folder, $raw, $seen, false, self::NOW - 600);
    }

    private function png(): string
    {
        return self::PNG;
    }

    public function testMessagePageShowsHeadersBodyFrameAndAttachments(): void
    {
        $uid = $this->seedRich();
        $response = $this->send('GET', '/message?folder=INBOX&uid=' . $uid);
        $html = $response->body();

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Arduino kursu kaydı', $html);
        self::assertStringContainsString('Ayşe Yılmaz', $html);
        self::assertStringContainsString('ayse@ornek.com', $html);
        self::assertStringContainsString('Can &lt;can@ornek.com&gt;', $html);
        self::assertStringContainsString('sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"', $html);
        self::assertStringContainsString('src="/message/body?folder=INBOX&amp;uid=' . $uid . '"', $html);
        self::assertStringNotContainsString('alert(', $html, 'Mail HTML never reaches the page itself');
        self::assertStringContainsString('Dış resimler engellendi', $html);
        self::assertStringContainsString('Kayıt formu.pdf', $html);
        self::assertStringContainsString('sayfa.html', $html);
        self::assertSame(2, substr_count($html, 'class="attachment"'), 'The cid logo is not listed as an attachment');
        self::assertStringContainsString('part=2&amp;view=1', $html, 'PDF can be previewed');
        self::assertStringNotContainsString('part=3&amp;view=1', $html, 'HTML attachments cannot');
        self::assertStringNotContainsString('class="tabbar"', $html, 'The reply bar replaces the menu');
        self::assertStringContainsString('/compose?reply=1&amp;folder=INBOX&amp;uid=' . $uid, $html);
        self::assertContains('flag INBOX seen + ' . $uid, $this->store->calls, 'Opening marks the message read');
        self::assertTrue($this->store->messages['INBOX'][$uid]->seen);
        self::assertSame([], array_values(array_filter($this->store->calls, static fn (string $c): bool => str_starts_with($c, 'flag') && str_contains($c, 'flagged'))));

        $again = $this->send('GET', '/message?folder=INBOX&uid=' . $uid);
        self::assertSame(1, count(array_filter($this->store->calls, static fn (string $c): bool => str_starts_with($c, 'flag'))), 'A read message is not flagged again');
        self::assertSame(200, $again->status());
    }

    public function testBodyFrameIsCleanAndLockedDown(): void
    {
        $uid = $this->seedRich();
        $response = $this->send('GET', '/message/body?folder=INBOX&uid=' . $uid);
        $html = $response->body();
        $csp = (string) $response->header('Content-Security-Policy');

        self::assertSame(200, $response->status());
        self::assertStringContainsString("default-src 'none'", $csp);
        self::assertStringContainsString('sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox', $csp);
        self::assertStringContainsString('img-src data:;', $csp, 'No remote images');
        self::assertStringNotContainsString('script-src', $csp);
        self::assertStringContainsString("frame-ancestors 'self'", $csp);
        self::assertSame('SAMEORIGIN', $response->header('X-Frame-Options'));
        self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('izleme.example.com', $html);
        self::assertStringContainsString('Merhaba Hocam, oğlum Can için kayıt.', $html);
        self::assertStringContainsString('src="data:image/png;base64,', $html);
        self::assertStringContainsString('mail-frame.css', $html);
        self::assertFalse($this->store->messages['INBOX'][$uid]->seen, 'Only the page marks it read');

        $shown = $this->send('GET', '/message/body?folder=INBOX&uid=' . $uid . '&images=1');
        self::assertStringContainsString('img-src data: https: http:;', (string) $shown->header('Content-Security-Policy'));
        self::assertStringContainsString('src="https://izleme.example.com/p.gif"', $shown->body());
    }

    public function testAlwaysShowImagesFromASender(): void
    {
        $uid = $this->seedRich();
        $response = $this->send('POST', '/message/images', ['folder' => 'INBOX', 'uid' => (string) $uid, 'sender' => 'Ayse@Ornek.com']);
        self::assertSame('/message?folder=INBOX&uid=' . $uid, $response->header('Location'));
        $row = $this->db?->first('SELECT show_images_senders FROM ' . $this->db->table('user_prefs') . ' WHERE email = ?', ['info@ornek.com']);
        self::assertSame(['ayse@ornek.com'], json_decode((string) ($row['show_images_senders'] ?? ''), true));

        $page = $this->send('GET', '/message?folder=INBOX&uid=' . $uid)->body();
        self::assertStringNotContainsString('Dış resimler engellendi', $page);
        self::assertStringContainsString('uid=' . $uid . '&amp;images=1', $page);
        self::assertStringContainsString('https:', (string) $this->send('GET', '/message/body?folder=INBOX&uid=' . $uid)->header('Content-Security-Policy'));

        $this->send('POST', '/message/images', ['folder' => 'INBOX', 'uid' => (string) $uid, 'sender' => 'ayse@ornek.com']);
        $this->send('POST', '/message/images', ['folder' => 'INBOX', 'uid' => (string) $uid, 'sender' => 'not an address']);
        $row = $this->db?->first('SELECT show_images_senders FROM ' . $this->db->table('user_prefs') . ' WHERE email = ?', ['info@ornek.com']);
        self::assertSame(['ayse@ornek.com'], json_decode((string) ($row['show_images_senders'] ?? ''), true));
    }

    public function testPlainTextView(): void
    {
        $uid = $this->seedRich();
        $html = $this->send('GET', '/message?folder=INBOX&uid=' . $uid . '&view=text')->body();
        self::assertStringNotContainsString('<iframe', $html);
        self::assertStringContainsString('Merhaba Hocam, &lt;b&gt;oğlum&lt;/b&gt; için kayıt:', $html);
        self::assertStringContainsString('<a href="https://ornek.com/kurs" target="_blank" rel="noopener noreferrer">', $html);
        self::assertStringContainsString('aria-current="true">Düz metin', $html);

        $plain = $this->store->addRaw('INBOX', "From: a@ornek.com\r\nSubject: Sade\r\nContent-Type: text/plain; charset=ISO-8859-9\r\n\r\nI\xFEte \xFEubat \xE7izelgesi", true);
        $page = $this->send('GET', '/message?folder=INBOX&uid=' . $plain)->body();
        self::assertStringContainsString('Işte şubat çizelgesi', $page);
        self::assertStringNotContainsString('Düz metin', $page, 'No switch with a single body');
        self::assertSame(404, $this->send('GET', '/message/body?folder=INBOX&uid=' . $plain)->status());
    }

    public function testAttachmentsDownloadSafely(): void
    {
        $uid = $this->seedRich();
        $pdf = $this->send('GET', '/message/attachment?folder=INBOX&uid=' . $uid . '&part=2');
        self::assertSame(200, $pdf->status());
        self::assertSame("%PDF-1.4\n", $pdf->body());
        self::assertSame('application/octet-stream', $pdf->header('Content-Type'));
        self::assertSame("attachment; filename=\"Kayit formu.pdf\"; filename*=UTF-8''Kay%C4%B1t%20formu.pdf", $pdf->header('Content-Disposition'));
        self::assertSame('nosniff', $pdf->header('X-Content-Type-Options'));
        self::assertStringContainsString("default-src 'none'", (string) $pdf->header('Content-Security-Policy'));

        $preview = $this->send('GET', '/message/attachment?folder=INBOX&uid=' . $uid . '&part=2&view=1');
        self::assertSame('application/pdf', $preview->header('Content-Type'));
        self::assertStringStartsWith('inline;', (string) $preview->header('Content-Disposition'));

        $page = $this->send('GET', '/message/attachment?folder=INBOX&uid=' . $uid . '&part=3&view=1');
        self::assertSame('application/octet-stream', $page->header('Content-Type'), 'HTML is never shown inline');
        self::assertStringStartsWith('attachment; filename="sayfa.html"', (string) $page->header('Content-Disposition'));

        foreach (['1.2', '9', '../1', '2;x', ''] as $part) {
            self::assertSame(404, $this->send('GET', '/message/attachment?folder=INBOX&uid=' . $uid . '&part=' . rawurlencode($part))->status(), $part);
        }
    }

    public function testSourceIsPlainText(): void
    {
        $uid = $this->seedRich();
        $response = $this->send('GET', '/message/source?folder=INBOX&uid=' . $uid);
        self::assertSame('text/plain; charset=utf-8', $response->header('Content-Type'));
        self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
        self::assertStringContainsString('Content-Type: multipart/mixed; boundary="mix"', $response->body());
        self::assertStringContainsString('<script>alert(3)</script>', $response->body(), 'Shown as text, never as HTML');
    }

    public function testMissingMessageAndFolder(): void
    {
        $missing = $this->send('GET', '/message?folder=INBOX&uid=99');
        self::assertSame(404, $missing->status());
        self::assertStringContainsString('Mail bulunamadı', $missing->body());
        self::assertSame(404, $this->send('GET', '/message?folder=Yok&uid=1')->status());
        self::assertSame(404, $this->send('GET', '/message?folder=INBOX&uid=abc')->status());
        self::assertSame(404, $this->send('GET', '/message/source?folder=INBOX&uid=99')->status());
        self::assertSame(404, $this->send('GET', '/message/attachment?folder=INBOX&uid=99&part=2')->status());

        $this->store->failWith = MailStoreException::CONNECT;
        self::assertSame(503, $this->send('GET', '/message?folder=INBOX&uid=1')->status());
    }

    public function testActionsFromTheReader(): void
    {
        $uid = $this->seedRich();
        $url = '/message?folder=INBOX&uid=' . $uid;
        $star = $this->send('POST', '/mail/action', ['action' => 'star', 'folder' => 'INBOX', 'uids' => [(string) $uid], 'back' => $url]);
        self::assertSame($url, $star->header('Location'));
        $page = $this->send('GET', $url)->body();
        self::assertStringContainsString('1 maile yıldız eklendi.', $page);
        self::assertStringContainsString('value="unstar"', $page);

        $delete = $this->send('POST', '/mail/action', ['action' => 'delete', 'folder' => 'INBOX', 'uids' => [(string) $uid], 'back' => '/']);
        self::assertSame('/', $delete->header('Location'));
        self::assertSame([], $this->store->messages['INBOX']);
        $trashed = (int) array_key_first($this->store->messages['INBOX.Trash']);
        $trash = $this->send('GET', '/message?folder=INBOX.Trash&uid=' . $trashed)->body();
        self::assertStringContainsString('data-confirm-field', $trash, 'Deleting from Trash asks first');
        self::assertStringContainsString('Arduino kursu kaydı', $trash, 'The source moved along');
    }

    public function testGuestsCannotReadMessages(): void
    {
        $uid = $this->seedRich();
        $this->send('POST', '/logout');
        foreach (['/message', '/message/body', '/message/attachment', '/message/source'] as $path) {
            self::assertSame('/login', $this->send('GET', $path . '?folder=INBOX&uid=' . $uid . '&part=2')->header('Location'), $path);
        }
        self::assertSame([], array_values(array_filter($this->store->calls, static fn (string $c): bool => str_starts_with($c, 'raw'))));
    }
}
