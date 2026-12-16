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
use App\Services\Draft;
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
 * Saving, reopening, sending and discarding drafts (SPEC §8.4).
 */
final class DraftTest extends TestCase
{
    use TempDirs;

    private const DRAFTS = 'INBOX.Drafts';
    private const JSON = ['HTTP_ACCEPT' => 'application/json'];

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
        Clock::freeze(1_781_265_600);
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
        $parts = explode('?', $path, 2);
        if (isset($parts[1])) {
            parse_str($parts[1], $query);
        }
        if ($method === 'POST' && !isset($post[Csrf::FIELD])) {
            $post[Csrf::FIELD] = Csrf::token();
        }

        return $this->jar->take($this->kernel->handle(new Request($method, $parts[0], $query, $post, ['HTTPS' => 'on'] + $server, $this->jar->cookies, $files)));
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $files
     * @return array<string, mixed>
     */
    private function save(array $fields, array $files = []): array
    {
        $response = $this->send('POST', '/compose/draft', $fields, self::JSON, $files);
        self::assertSame(200, $response->status(), $response->body());

        return (array) json_decode($response->body(), true);
    }

    /** @return array<string, mixed> */
    private function file(string $name, string $bytes): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'bkm');
        file_put_contents($path, $bytes);

        return ['files' => ['name' => [$name], 'type' => ['text/plain'], 'tmp_name' => [$path], 'size' => [strlen($bytes)], 'error' => [UPLOAD_ERR_OK]]];
    }

    private function onlyDraft(): Message
    {
        $uids = array_keys($this->store->messages[self::DRAFTS]);
        self::assertCount(1, $uids);

        return Message::fromRaw($uids[0], $this->store->raws[self::DRAFTS][$uids[0]], true, false, 0);
    }

    public function testBuiltDraftReadsBack(): void
    {
        $key = Draft::newKey();
        $form = ['to' => 'Ayşe Yılmaz <ayse@ornek.com>, yar', 'cc' => '', 'bcc' => 'can@ornek.com', 'subject' => 'Toplantı notları ve gelecek haftanın uzun planı', 'quote' => false, 'forward_parts' => ['2']];
        $raw = Draft::build($key, 'info@ornek.com', $form, ['mode' => 'forward', 'folder' => 'INBOX', 'uid' => 7], '<b>Merhaba</b>', 'Merhaba', [['name' => 'çizim.txt', 'type' => 'text/plain', 'bytes' => 'abc']], 1_781_265_600);
        $message = Message::fromRaw(1, $raw, true, false, 0);
        self::assertSame($key, Draft::key($message));
        self::assertSame($form['subject'], $message->subject);
        self::assertSame('Ayşe Yılmaz', $message->to[0]['name']);
        self::assertSame('<b>Merhaba</b>', trim((string) $message->html));
        self::assertSame('çizim.txt', $message->attachments[0]->name);
        self::assertSame(
            ['mode' => 'forward', 'folder' => 'INBOX', 'uid' => 7, 'to' => $form['to'], 'cc' => '', 'bcc' => 'can@ornek.com', 'quote' => false, 'forward_parts' => ['2']],
            Draft::state($message)
        );
    }

    public function testNewVersionReplacesTheOldOne(): void
    {
        $first = $this->save(['subject' => 'İlk hali', 'body_html' => '<p>bir</p>']);
        self::assertTrue($first['ok']);
        $this->save(['draft_key' => $first['key'], 'subject' => 'Son hali', 'body_html' => '<p>iki</p>']);
        self::assertSame('Son hali', $this->onlyDraft()->subject);
        self::assertContains('append ' . self::DRAFTS . ' draft', $this->store->calls);
    }

    public function testDraftReopensWhereItWasLeft(): void
    {
        $this->save(['to' => 'ayse@ornek.com, yar', 'subject' => 'Yarım', 'body_html' => '<p>devam <b>edecek</b><script>x()</script></p>']);
        $uid = $this->onlyDraft()->uid;
        $opened = $this->send('GET', '/message?folder=INBOX.Drafts&uid=' . $uid);
        self::assertSame(303, $opened->status());
        self::assertSame('/compose?draft=' . $uid, $opened->header('Location'));
        $html = $this->send('GET', '/compose?draft=' . $uid)->body();
        self::assertStringContainsString('value="ayse@ornek.com, yar"', $html);
        self::assertStringContainsString('value="Yarım"', $html);
        self::assertStringContainsString(e('<b>edecek</b>'), $html);
        self::assertStringNotContainsString('x()', $html);
    }

    public function testReplyDraftKeepsItsOriginal(): void
    {
        $original = $this->store->add('INBOX', 'Ayşe', 'ayse@ornek.com', 'Soru', 1_781_000_000);
        $this->save(['mode' => 'reply', 'folder' => 'INBOX', 'uid' => (string) $original, 'to' => 'ayse@ornek.com', 'subject' => 'Ynt: Soru', 'body_html' => '<p>Evet</p>', 'quote' => '1']);
        $html = $this->send('GET', '/compose?draft=' . $this->onlyDraft()->uid)->body();
        self::assertStringContainsString('name="mode" value="reply"', $html);
        self::assertStringContainsString('name="uid" value="' . $original . '"', $html);
    }

    public function testDraftOfAnotherProgramIsReplaced(): void
    {
        $uid = $this->store->addRaw(self::DRAFTS, "From: info@ornek.com\r\nTo: can@ornek.com\r\nSubject: Telefondan\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nMerhaba\r\n", true);
        self::assertStringContainsString('value="can@ornek.com"', $this->send('GET', '/compose?draft=' . $uid)->body());
        $this->save(['draft_uid' => (string) $uid, 'subject' => 'Bilgisayardan']);
        self::assertSame('Bilgisayardan', $this->onlyDraft()->subject);
    }

    public function testAUidOfAnotherDraftIsNotTouched(): void
    {
        $this->save(['subject' => 'Birinci']);
        $uid = $this->onlyDraft()->uid;
        $this->save(['draft_key' => Draft::newKey(), 'draft_uid' => (string) $uid, 'subject' => 'İkinci']);
        self::assertCount(2, $this->store->messages[self::DRAFTS]);
    }

    public function testAttachmentsStayInTheDraftAndAreSent(): void
    {
        $first = $this->save(['subject' => 'Ekli'], $this->file('not.txt', 'icerik'));
        self::assertSame('not.txt', $first['attachments'][0]['name']);
        $second = $this->save(['draft_key' => $first['key'], 'subject' => 'Ekli 2', 'keep' => [$first['attachments'][0]['part']]]);
        self::assertSame('not.txt', $second['attachments'][0]['name']);
        $html = $this->send('GET', '/compose?draft=' . $this->onlyDraft()->uid)->body();
        self::assertStringContainsString('name="keep[]"', $html);

        $response = $this->send('POST', '/compose/send', ['draft_key' => $first['key'], 'to' => 'ayse@ornek.com', 'subject' => 'Ekli 2', 'keep' => [$second['attachments'][0]['part']]], self::JSON);
        self::assertSame(200, $response->status(), $response->body());
        self::assertSame('icerik', $this->sender->sent[0]->attachments[0]['bytes'] ?? null);
        self::assertSame([], $this->store->messages[self::DRAFTS]);
    }

    public function testMissingDraftAttachmentStopsTheSend(): void
    {
        $response = $this->send('POST', '/compose/send', ['draft_key' => Draft::newKey(), 'to' => 'ayse@ornek.com', 'keep' => ['2']], self::JSON);
        self::assertSame(422, $response->status());
        self::assertSame([], $this->sender->sent);
    }

    public function testFailedSendKeepsTheDraft(): void
    {
        $saved = $this->save(['subject' => 'Kalacak']);
        $this->sender->failWith = MailSendException::CONNECT;
        $response = $this->send('POST', '/compose/send', ['draft_key' => $saved['key'], 'to' => 'ayse@ornek.com'], self::JSON);
        self::assertSame(422, $response->status());
        self::assertSame('Kalacak', $this->onlyDraft()->subject);
    }

    public function testDiscardDeletesTheDraft(): void
    {
        $saved = $this->save(['subject' => 'Silinecek']);
        $response = $this->send('POST', '/compose/discard', ['draft_key' => $saved['key']]);
        self::assertSame(303, $response->status());
        self::assertSame([], $this->store->messages[self::DRAFTS]);
        self::assertSame([], $this->store->messages['INBOX.Trash']);
    }

    public function testSaveWithoutJavaScriptRedirectsToTheDraft(): void
    {
        $response = $this->send('POST', '/compose/draft', ['subject' => 'Betiksiz', 'body_text' => 'düz']);
        self::assertSame(303, $response->status());
        self::assertSame('/compose?draft=' . $this->onlyDraft()->uid, $response->header('Location'));
    }

    public function testSavingNeedsTheCsrfToken(): void
    {
        $response = $this->send('POST', '/compose/draft', [Csrf::FIELD => 'yanlis', 'subject' => 'x']);
        self::assertSame(419, $response->status());
    }

    public function testGuestsCannotSave(): void
    {
        $this->jar = new CookieJar();
        $this->send('GET', '/login');
        $this->send('POST', '/compose/draft', ['subject' => 'x']);
        self::assertSame([], $this->store->messages[self::DRAFTS]);
    }

    public function testMissingDraftsFolderIsReported(): void
    {
        $this->store->folderList = array_values(array_filter($this->store->folderList, static fn ($f): bool => $f->role !== 'drafts'));
        unset($_SESSION['mail_folders']);
        $response = $this->send('POST', '/compose/draft', ['subject' => 'x'], self::JSON);
        self::assertSame(422, $response->status());
    }
}
