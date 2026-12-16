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
use App\Models\Message;
use App\Services\MailSender;
use App\Services\MailSendException;
use App\Services\MailStore;
use App\Services\Uploads;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeMailSender;
use Tests\Support\FakeMailServerTester;
use Tests\Support\FakeMailStore;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * Writing, replying, forwarding and sending against an in-memory mailbox and a
 * recording sender (SPEC §6, §8.4).
 */
final class ComposeTest extends TestCase
{
    use TempDirs;

    private const NOW = 1_781_265_600; // Friday 12 June 2026, 12:00 UTC

    private ?Database $db = null;
    private Kernel $kernel;
    private CookieJar $jar;
    private FakeMailStore $store;
    private FakeMailSender $sender;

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
        $this->sender = new FakeMailSender();
        App::setMailFactory(fn (): MailStore => $this->store);
        App::setSenderFactory(fn (): MailSender => $this->sender);
        Uploads::acceptPlainFiles(true);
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
        Uploads::acceptPlainFiles(false);
        App::setMailFactory(null);
        App::setSenderFactory(null);
        App::setDb(null);
        $this->removeTempDirs();
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, string> $server
     * @param array<string, mixed> $files
     */
    private function send(string $method, string $path, array $post = [], array $server = [], array $files = []): Response
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }
        if ($method === 'POST') {
            $post += ['_csrf' => Csrf::token()];
        }

        return $this->jar->take($this->kernel->handle(new Request($method, $path, $query, $post, ['HTTPS' => 'on'] + $server, $this->jar->cookies, $files)));
    }

    private function seedOriginal(): int
    {
        $raw = str_replace("\n", "\r\n", <<<'MAIL'
From: =?UTF-8?B?QXnFn2UgWcSxbG1heg==?= <ayse@ornek.com>
To: info@ornek.com, Can <can@ornek.com>
Cc: Ece <ece@ornek.com>
Subject: =?UTF-8?Q?Arduino_kursu_kayd=C4=B1?=
Message-ID: <kayit-1@ornek.com>
References: <eski-1@ornek.com>
Date: Fri, 12 Jun 2026 11:50:00 +0000
MIME-Version: 1.0
Content-Type: multipart/mixed; boundary="mix"

--mix
Content-Type: text/html; charset=utf-8

<p onclick="alert(1)">Merhaba Hocam, oğlum için kayıt.</p><script>alert(2)</script>
--mix
Content-Type: application/pdf; name="kayit.pdf"
Content-Disposition: attachment; filename="kayit.pdf"
Content-Transfer-Encoding: base64

JVBERi0xLjQK
--mix--
MAIL);

        return $this->store->addRaw('INBOX', $raw, true, false, self::NOW - 600);
    }

    public function testGuestsAreRedirected(): void
    {
        $this->send('POST', '/logout');
        self::assertSame('/login', $this->send('GET', '/compose')->header('Location'));
        self::assertSame('/login', $this->send('POST', '/compose/send', ['to' => 'a@ornek.com'])->header('Location'));
        self::assertSame([], $this->sender->sent);
    }

    public function testNewMessageFormFollowsTheDesign(): void
    {
        $response = $this->send('GET', '/compose');
        self::assertSame(200, $response->status());
        $html = $response->body();
        self::assertStringContainsString('Yeni mail', $html);
        self::assertStringContainsString('info@ornek.com', $html);
        self::assertStringContainsString('name="to"', $html);
        self::assertStringContainsString('name="bcc"', $html);
        self::assertStringContainsString('enctype="multipart/form-data"', $html);
        self::assertStringContainsString('name="_csrf"', $html);
        self::assertStringContainsString('aria-label="Kalın"', $html);
        self::assertStringNotContainsString('style="', $html);
        self::assertStringNotContainsString('class="tabbar"', $html);
    }

    public function testSendingANewMessageSavesItToSent(): void
    {
        $response = $this->send('POST', '/compose/send', [
            'mode' => 'new',
            'to' => 'Ayşe Yılmaz <ayse@ornek.com>, can@ornek.com',
            'cc' => '',
            'bcc' => 'gizli@ornek.com',
            'subject' => 'Kurs programı',
            'body_html' => '<p>Merhaba <b>Ayşe</b> Hanım,</p><script>alert(1)</script><p onclick="x()">Program <a href="https://ornek.com/kurs">burada</a>.</p><img src="https://izleme.example.com/p.gif">',
        ]);
        self::assertSame(303, $response->status());
        self::assertSame('/', $response->header('Location'));
        self::assertCount(1, $this->sender->sent);
        $mail = $this->sender->sent[0];
        self::assertSame('info@ornek.com', $mail->from);
        self::assertSame([['name' => 'Ayşe Yılmaz', 'email' => 'ayse@ornek.com'], ['name' => '', 'email' => 'can@ornek.com']], $mail->to);
        self::assertSame([['name' => '', 'email' => 'gizli@ornek.com']], $mail->bcc);
        self::assertSame('Kurs programı', $mail->subject);
        self::assertStringContainsString('<b>Ayşe</b>', $mail->html);
        self::assertStringContainsString('href="https://ornek.com/kurs"', $mail->html);
        foreach (['<script', 'onclick', '<img', 'izleme.example.com'] as $bad) {
            self::assertStringNotContainsString($bad, $mail->html);
        }
        self::assertStringContainsString('Merhaba Ayşe Hanım,', $mail->text);
        self::assertStringContainsString('burada (https://ornek.com/kurs)', $mail->text);
        self::assertNull($mail->inReplyTo);

        self::assertContains('append INBOX.Sent', $this->store->calls);
        self::assertCount(1, $this->store->messages['INBOX.Sent']);
        self::assertTrue(array_values($this->store->messages['INBOX.Sent'])[0]->seen);
        self::assertStringContainsString('Mail gönderildi.', $this->send('GET', '/')->body());
    }

    public function testPlainTextBodyWithoutJavaScript(): void
    {
        $this->send('POST', '/compose/send', [
            'to' => 'ayse@ornek.com',
            'subject' => 'Düz',
            'body_text' => "Satır 1\r\n<b>etiket değil</b>",
        ]);
        $mail = $this->sender->sent[0];
        self::assertSame("Satır 1\n<b>etiket değil</b>", $mail->text);
        self::assertStringContainsString('Satır 1<br>', $mail->html);
        self::assertStringContainsString('&lt;b&gt;etiket değil&lt;/b&gt;', $mail->html);
    }

    public function testInvalidAddressesShowTheFormAgain(): void
    {
        $response = $this->send('POST', '/compose/send', [
            'to' => 'ayse@ornek.com, bozuk-adres, x@y',
            'subject' => 'Kalsın',
            'body_text' => 'Yazdıklarım kaybolmasın',
        ]);
        self::assertSame(422, $response->status());
        self::assertStringContainsString('geçerli değil', $response->body());
        self::assertStringContainsString('bozuk-adres', $response->body());
        self::assertStringContainsString('value="Kalsın"', $response->body());
        self::assertStringContainsString('Yazdıklarım kaybolmasın', $response->body());
        self::assertSame([], $this->sender->sent);

        $empty = $this->send('POST', '/compose/send', ['to' => ' ', 'subject' => 'x'], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(422, $empty->status());
        self::assertSame(['ok' => false, 'errors' => ['En az bir alıcı yazın.']], json_decode($empty->body(), true));
    }

    public function testTooManyRecipientsAreRefused(): void
    {
        $list = implode(', ', array_map(static fn (int $i): string => "k{$i}@ornek.com", range(1, 101)));
        self::assertSame(422, $this->send('POST', '/compose/send', ['to' => $list])->status());
        self::assertSame([], $this->sender->sent);
    }

    public function testHeaderInjectionIsImpossible(): void
    {
        $refused = $this->send('POST', '/compose/send', [
            'to' => "ayse@ornek.com\r\nBcc: kurban@example.com",
            'body_text' => 'x',
        ]);
        self::assertSame(422, $refused->status());
        self::assertCount(0, $this->sender->sent);

        $this->send('POST', '/compose/send', [
            'to' => 'ayse@ornek.com',
            'subject' => "Konu\r\nBcc: kurban@example.com",
            'body_text' => 'x',
        ]);
        self::assertCount(1, $this->sender->sent);
        $mail = $this->sender->sent[0];
        self::assertStringNotContainsString("\n", $mail->subject);
        self::assertStringNotContainsString("\r", $mail->subject);
        foreach ([...$mail->to, ...$mail->cc, ...$mail->bcc] as $address) {
            self::assertDoesNotMatchRegularExpression('/[\r\n]/', $address['name'] . $address['email']);
        }
        self::assertSame([], $mail->bcc);
    }

    public function testSendNeedsTheCsrfToken(): void
    {
        $response = $this->jar->take($this->kernel->handle(new Request('POST', '/compose/send', [], ['to' => 'ayse@ornek.com', '_csrf' => 'yanlis'], ['HTTPS' => 'on'], $this->jar->cookies)));
        self::assertSame(419, $response->status());
        self::assertSame([], $this->sender->sent);
    }

    public function testReplyPrefillsAndThreads(): void
    {
        $uid = $this->seedOriginal();
        $html = $this->send('GET', '/compose?reply=1&folder=INBOX&uid=' . $uid)->body();
        self::assertStringContainsString('Cevap yaz', $html);
        self::assertStringContainsString('value="Ayşe Yılmaz &lt;ayse@ornek.com&gt;"', $html);
        self::assertStringContainsString('value="Ynt: Arduino kursu kaydı"', $html);
        self::assertStringContainsString('Ayşe Yılmaz &lt;ayse@ornek.com&gt; yazdı:', $html);
        self::assertStringNotContainsString('<script>alert(2)', $html);

        $response = $this->send('POST', '/compose/send', [
            'mode' => 'reply', 'folder' => 'INBOX', 'uid' => (string) $uid,
            'to' => 'ayse@ornek.com', 'subject' => 'Ynt: Arduino kursu kaydı',
            'body_html' => '<p>Yer var.</p>', 'quote' => '1',
        ]);
        self::assertSame('/message?folder=INBOX&uid=' . $uid, $response->header('Location'));
        $mail = $this->sender->sent[0];
        self::assertSame('<kayit-1@ornek.com>', $mail->inReplyTo);
        self::assertSame(['<eski-1@ornek.com>', '<kayit-1@ornek.com>'], $mail->references);
        self::assertStringContainsString('<blockquote', $mail->html);
        self::assertStringContainsString('Merhaba Hocam, oğlum için kayıt.', $mail->html);
        self::assertStringNotContainsString('<script', $mail->html);
        self::assertStringNotContainsString('onclick', $mail->html);
        self::assertStringContainsString('> Merhaba Hocam, oğlum için kayıt.', $mail->text);
        self::assertSame([], $mail->attachments);
        self::assertContains('flag INBOX answered + ' . $uid, $this->store->calls);
    }

    public function testReplyWithoutQuote(): void
    {
        $uid = $this->seedOriginal();
        $this->send('POST', '/compose/send', [
            'mode' => 'reply', 'folder' => 'INBOX', 'uid' => (string) $uid,
            'to' => 'ayse@ornek.com', 'subject' => 'Ynt', 'body_text' => 'Kısa',
        ]);
        self::assertSame('Kısa', $this->sender->sent[0]->text);
    }

    public function testReplyAllCopiesEveryoneButMe(): void
    {
        $uid = $this->seedOriginal();
        $html = $this->send('GET', '/compose?reply_all=1&folder=INBOX&uid=' . $uid)->body();
        self::assertStringContainsString('value="Ayşe Yılmaz &lt;ayse@ornek.com&gt;"', $html);
        self::assertStringContainsString('value="Can &lt;can@ornek.com&gt;, Ece &lt;ece@ornek.com&gt;"', $html);
        self::assertStringNotContainsString('value="info@ornek.com', $html);
    }

    public function testForwardKeepsChosenAttachments(): void
    {
        $uid = $this->seedOriginal();
        $html = $this->send('GET', '/compose?forward=1&folder=INBOX&uid=' . $uid)->body();
        self::assertStringContainsString('value="İlt: Arduino kursu kaydı"', $html);
        self::assertMatchesRegularExpression('/name="forward_parts\[\]" value="2" checked/', $html);
        self::assertStringContainsString('name="to" type="text" inputmode="email" autocomplete="off" spellcheck="false" value=""', $html);

        $this->send('POST', '/compose/send', [
            'mode' => 'forward', 'folder' => 'INBOX', 'uid' => (string) $uid,
            'to' => 'mert@ornek.com', 'subject' => 'İlt: Arduino kursu kaydı', 'body_text' => 'Bilgine.',
            'quote' => '1', 'forward_parts' => ['2', '../9'],
        ]);
        $mail = $this->sender->sent[0];
        self::assertNull($mail->inReplyTo);
        self::assertStringContainsString('İletilen mail', $mail->text);
        self::assertStringContainsString('Kimden: Ayşe Yılmaz <ayse@ornek.com>', $mail->text);
        self::assertSame([['name' => 'kayit.pdf', 'type' => 'application/pdf', 'bytes' => "%PDF-1.4\n"]], $this->sender->files);
        self::assertNotContains('flag INBOX answered + ' . $uid, $this->store->calls);
    }

    public function testUploadedFilesAreAttachedAndRemoved(): void
    {
        $tmp = Paths::storage('tmp-upload-src');
        @mkdir($tmp, 0775, true);
        file_put_contents($tmp . '/a', "%PDF-1.4\nprogram");
        file_put_contents($tmp . '/b', 'düz metin');
        $files = ['files' => [
            'name' => ['Program 2026.pdf', '../../notlar.txt'],
            'type' => ['application/x-yanlis', 'text/html'],
            'tmp_name' => [$tmp . '/a', $tmp . '/b'],
            'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
            'size' => [16, 10],
        ]];
        $response = $this->send('POST', '/compose/send', ['to' => 'ayse@ornek.com', 'body_text' => 'Ekler'], ['HTTP_ACCEPT' => 'application/json'], $files);
        self::assertSame(['ok' => true, 'redirect' => '/'], json_decode($response->body(), true));
        self::assertSame('Program 2026.pdf', $this->sender->files[0]['name']);
        self::assertSame('application/pdf', $this->sender->files[0]['type']);
        self::assertSame('notlar.txt', $this->sender->files[1]['name']);
        self::assertSame('text/plain', $this->sender->files[1]['type']);
        self::assertSame('düz metin', $this->sender->files[1]['bytes']);
        self::assertSame([], glob(Paths::storage('tmp') . '/upload-*') ?: []);
    }

    public function testOversizedUploadIsReported(): void
    {
        $files = ['files' => ['name' => ['buyuk.zip'], 'type' => ['application/zip'], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_INI_SIZE], 'size' => [0]]];
        $response = $this->send('POST', '/compose/send', ['to' => 'ayse@ornek.com'], [], $files);
        self::assertSame(422, $response->status());
        self::assertStringContainsString('Ekler çok büyük', $response->body());
        self::assertSame([], $this->sender->sent);
    }

    public function testSmtpErrorsKeepTheForm(): void
    {
        $this->sender->failWith = MailSendException::AUTH;
        $response = $this->send('POST', '/compose/send', ['to' => 'ayse@ornek.com', 'subject' => 'Bekleyen', 'body_text' => 'metin']);
        self::assertSame(422, $response->status());
        self::assertStringContainsString('girişi reddetti', $response->body());
        self::assertStringContainsString('value="Bekleyen"', $response->body());
        self::assertSame([], $this->store->messages['INBOX.Sent']);
    }

    public function testMissingSentFolderStillSends(): void
    {
        $this->store->folderList = array_values(array_filter($this->store->folderList, static fn ($f): bool => $f->role !== 'sent'));
        unset($_SESSION['mail_folders']);
        $this->send('POST', '/compose/send', ['to' => 'ayse@ornek.com', 'body_text' => 'x']);
        self::assertCount(1, $this->sender->sent);
        self::assertStringContainsString('Giden klasörüne kaydedilemedi', $this->send('GET', '/')->body());
    }

    public function testContactsComeFromTheSentFolder(): void
    {
        $this->send('POST', '/compose/send', ['to' => 'Ayşe Yılmaz <ayse@ornek.com>', 'body_text' => 'x']);
        $this->send('POST', '/compose/send', ['to' => 'can@ornek.com', 'body_text' => 'y']);
        $response = $this->send('GET', '/compose/contacts', [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
        $emails = array_column(json_decode($response->body(), true)['contacts'], 'email');
        self::assertSame(['can@ornek.com', 'ayse@ornek.com'], $emails);
    }

    public function testSignatureIsAddedToNewMessages(): void
    {
        $this->send('POST', '/settings/signature', ['signature' => "Ayşe Yılmaz\nKurum <Unvan>"]);
        $settings = $this->send('GET', '/settings/signature')->body();
        self::assertStringContainsString("Ayşe Yılmaz\nKurum &lt;Unvan&gt;</textarea>", $settings);
        self::assertStringContainsString('Kaydedildi.', $settings);

        $html = $this->send('GET', '/compose')->body();
        self::assertStringContainsString("-- \nAyşe Yılmaz\nKurum &lt;Unvan&gt;", $html);
        self::assertStringContainsString('Kurum &amp;lt;Unvan&amp;gt;', $html); // HTML version, escaped twice inside value=""
    }

    public function testMessageIsParsedForTheSentCopy(): void
    {
        $this->send('POST', '/compose/send', ['to' => 'ayse@ornek.com', 'subject' => 'Kopya', 'body_text' => 'Giden kopyası']);
        $copy = $this->store->raws['INBOX.Sent'][1];
        self::assertSame('Kopya', Message::fromRaw(1, $copy, true, false, 0)->subject);
    }
}
