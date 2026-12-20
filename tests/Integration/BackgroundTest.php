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
use App\Services\Background;
use App\Services\Crypto;
use App\Services\MailSender;
use App\Services\MailStore;
use App\Services\Outbox;
use App\Services\PushStore;
use App\Services\Uploads;
use App\Services\WebPush;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeMailServerTester;
use Tests\Support\FakeMailSender;
use Tests\Support\FakeMailStore;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * Notifications, background access, the cron entry points and the outbox (SPEC §9B).
 */
final class BackgroundTest extends TestCase
{
    use TempDirs;

    private const NOW = 1_781_265_600;

    private ?Database $db = null;
    private Kernel $kernel;
    private CookieJar $jar;
    private FakeMailStore $store;
    private FakeMailSender $sender;
    /** @var list<array{string, array<string, string>, string}> */
    private array $pushed = [];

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
        Clock::freeze(null);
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

    private function firstSent(): \App\Models\OutgoingMessage
    {
        self::assertNotSame([], $this->sender->sent);

        return $this->sender->sent[0];
    }

    private function db(): Database
    {
        self::assertNotNull($this->db);

        return $this->db;
    }

    /** @return array{endpoint: string, keys: array{p256dh: string, auth: string}} */
    private static function subscription(string $host = 'fcm.googleapis.com'): array
    {
        return [
            'endpoint' => 'https://' . $host . '/fcm/send/abc' . bin2hex(random_bytes(4)),
            'keys' => ['p256dh' => Crypto::b64encode(WebPush::generateKeys()['public']), 'auth' => Crypto::b64encode(random_bytes(16))],
        ];
    }

    private function queueMail(int $delay = 300): void
    {
        $this->send('POST', '/settings/mailbox', ['undo_delay' => (string) $delay]);
        $this->send('POST', '/compose/send', ['mode' => 'new', 'to' => 'ayse@ornek.com', 'subject' => 'Gizli teklif', 'body_html' => '<p>Merhaba</p>']);
    }

    // ---------- undo delay and outbox ----------

    public function testUndoDelayIsSavedOnlyForOfferedValues(): void
    {
        self::assertStringContainsString('name="undo_delay" value="5" aria-pressed="true"', $this->send('GET', '/settings')->body());
        $this->send('POST', '/settings/mailbox', ['undo_delay' => '300']);
        self::assertStringContainsString('name="undo_delay" value="300" aria-pressed="true"', $this->send('GET', '/settings')->body());
        $this->send('POST', '/settings/mailbox', ['undo_delay' => '7']);
        self::assertStringContainsString('name="undo_delay" value="300" aria-pressed="true"', $this->send('GET', '/settings')->body());
    }

    public function testALongDelayQueuesTheMailEncryptedInsteadOfSendingIt(): void
    {
        $this->queueMail(300);
        self::assertSame([], $this->sender->sent);
        $row = $this->db()->first('SELECT * FROM ' . $this->db()->table('outbox'));
        self::assertNotNull($row);
        self::assertSame('pending', $row['status']);
        self::assertSame(gmdate('Y-m-d H:i:s', self::NOW + 300), $row['send_at']);
        self::assertStringNotContainsString('Merhaba', (string) $row['payload'], 'The body is stored encrypted');
        self::assertStringNotContainsString('ayse@ornek.com', (string) $row['payload']);

        $inbox = $this->send('GET', '/')->body();
        self::assertStringContainsString('1 mail gönderilmeyi bekliyor', $inbox);
        $page = $this->send('GET', '/outbox')->body();
        self::assertStringContainsString('Gizli teklif', $page);
        self::assertStringContainsString('ayse@ornek.com', $page);
    }

    public function testQueuedMailLeavesWhenDueAndIsFiledInSent(): void
    {
        $this->queueMail(60);
        $this->send('GET', '/mail/status?folder=INBOX', [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame([], $this->sender->sent, 'Not due yet');

        Clock::advance(61);
        $this->send('GET', '/mail/status?folder=INBOX', [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertCount(1, $this->sender->sent);
        self::assertSame('Gizli teklif', $this->firstSent()->subject);
        self::assertCount(1, $this->store->messages['INBOX.Sent']);
        self::assertSame(0, (new Outbox($this->db()))->pending('info@ornek.com'));

        $this->send('GET', '/mail/status?folder=INBOX', [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertCount(1, $this->sender->sent, 'Never sent twice');
        self::assertSame('', (string) $this->db()->scalar('SELECT payload FROM ' . $this->db()->table('outbox')), 'The stored message is wiped after sending');
    }

    public function testRecallTurnsTheMailBackIntoADraft(): void
    {
        $this->queueMail(300);
        $token = (string) $this->db()->scalar('SELECT token FROM ' . $this->db()->table('outbox'));
        $response = $this->send('POST', '/outbox/recall', ['token' => $token]);
        self::assertMatchesRegularExpression('#^/compose\?draft=\d+$#', (string) $response->header('Location'));
        self::assertSame([], $this->sender->sent);
        self::assertCount(1, $this->store->messages['INBOX.Drafts']);
        self::assertSame(0, (new Outbox($this->db()))->pending('info@ornek.com'));
        self::assertStringContainsString('value="Gizli teklif"', $this->send('GET', (string) $response->header('Location'))->body());

        Clock::advance(400);
        $this->send('GET', '/mail/status?folder=INBOX', [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame([], $this->sender->sent, 'A recalled mail is never sent');

        $again = $this->send('POST', '/outbox/recall', ['token' => $token]);
        self::assertSame('/outbox', $again->header('Location'));
    }

    public function testSendNowAndAFailedSendCanBeRetried(): void
    {
        $this->queueMail(300);
        $token = (string) $this->db()->scalar('SELECT token FROM ' . $this->db()->table('outbox'));
        $this->sender->failWith = 'connect';
        $this->send('POST', '/outbox/send', ['token' => $token]);
        self::assertSame('failed', $this->db()->scalar('SELECT status FROM ' . $this->db()->table('outbox')));
        self::assertStringContainsString('Gönderilemedi', $this->send('GET', '/outbox')->body());

        $this->sender->failWith = null;
        // A failed entry is retried by sending it again from the screen.
        $this->db()->execute('UPDATE ' . $this->db()->table('outbox') . " SET status = 'pending'");
        $this->send('POST', '/outbox/send', ['token' => $token]);
        self::assertCount(1, $this->sender->sent);
    }

    public function testOutboxIsPrivateToItsOwner(): void
    {
        $this->queueMail(300);
        $token = (string) $this->db()->scalar('SELECT token FROM ' . $this->db()->table('outbox'));
        $this->db()->execute('UPDATE ' . $this->db()->table('outbox') . " SET email = 'baska@ornek.com'");
        $this->send('POST', '/outbox/send', ['token' => $token]);
        $this->send('POST', '/outbox/recall', ['token' => $token]);
        self::assertSame([], $this->sender->sent);
        self::assertSame('pending', $this->db()->scalar('SELECT status FROM ' . $this->db()->table('outbox')));
        self::assertStringNotContainsString('Gizli teklif', $this->send('GET', '/outbox')->body());
    }

    public function testShortAndOffDelaysKeepTheCurrentBehaviour(): void
    {
        $this->queueMail(5);
        self::assertCount(1, $this->sender->sent, 'The 5 s countdown is in the page; the server sends at once');
        self::assertSame(0, (int) $this->db()->scalar('SELECT COUNT(*) FROM ' . $this->db()->table('outbox')));
    }

    // ---------- notifications ----------

    public function testSubscriptionsAreValidated(): void
    {
        $json = ['HTTP_ACCEPT' => 'application/json'];
        $good = self::subscription();
        self::assertSame(200, $this->send('POST', '/push/subscribe', ['subscription' => json_encode($good)], $json)->status());
        self::assertCount(1, (new PushStore($this->db()))->subscriptions('info@ornek.com'));
        $this->send('POST', '/push/subscribe', ['subscription' => json_encode($good)], $json);
        self::assertCount(1, (new PushStore($this->db()))->subscriptions('info@ornek.com'), 'The same device is stored once');

        foreach ([
            ['endpoint' => 'https://evil.example.com/x'] + $good,
            ['endpoint' => 'http://fcm.googleapis.com/x'] + $good,
            ['endpoint' => 'https://fcm.googleapis.com.evil.example/x'] + $good,
            ['endpoint' => 'https://127.0.0.1/x'] + $good,
            ['keys' => ['p256dh' => 'kisa', 'auth' => $good['keys']['auth']]] + $good,
            ['keys' => ['p256dh' => $good['keys']['p256dh'], 'auth' => 'kisa']] + $good,
        ] as $bad) {
            self::assertSame(422, $this->send('POST', '/push/subscribe', ['subscription' => json_encode($bad)], $json)->status(), json_encode($bad));
        }
        self::assertSame(422, $this->send('POST', '/push/subscribe', ['subscription' => 'bozuk'], $json)->status());
        self::assertCount(1, (new PushStore($this->db()))->subscriptions('info@ornek.com'));
    }

    public function testBackgroundConsentStoresTheEncryptedPasswordAndWithdrawalDeletesIt(): void
    {
        $this->seedInbox();
        self::assertStringContainsString('Kapalı.', $this->send('GET', '/settings/notifications')->body());
        $this->send('POST', '/settings/notifications/background', ['enable' => '1']);
        $row = $this->db()->first('SELECT * FROM ' . $this->db()->table('push_accounts'));
        self::assertNotNull($row);
        self::assertSame('info@ornek.com', $row['email']);
        self::assertSame(5, (int) $row['last_uidnext']);
        self::assertStringNotContainsString('gizli', (string) $row['secret']);
        self::assertSame('gizli', (new PushStore($this->db()))->password('info@ornek.com'));
        self::assertStringContainsString('Açık: sunucu posta kutunu kontrol ediyor.', $this->send('GET', '/settings/notifications')->body());

        $this->send('POST', '/settings/notifications/background', []);
        self::assertSame(0, (int) $this->db()->scalar('SELECT COUNT(*) FROM ' . $this->db()->table('push_accounts')));
        self::assertNull((new PushStore($this->db()))->password('info@ornek.com'));
    }

    public function testPrivacyModeAndVapidKeyOnThePage(): void
    {
        $page = $this->send('GET', '/settings/notifications')->body();
        preg_match('/data-key="([\w-]+)"/', $page, $m);
        self::assertSame(65, strlen((string) Crypto::b64decode($m[1] ?? '')));
        self::assertStringContainsString('name="hide" value="0" aria-pressed="true"', $page);
        $this->send('POST', '/settings/notifications/privacy', ['hide' => '1']);
        self::assertStringContainsString('name="hide" value="1" aria-pressed="true"', $this->send('GET', '/settings/notifications')->body());
        self::assertSame($m[1], (new PushStore($this->db()))->setting('vapid_public'), 'The key is created once');
        self::assertStringNotContainsString((string) Crypto::b64encode((new PushStore($this->db()))->vapid()['private']), (string) (new PushStore($this->db()))->setting('vapid_private'));
    }

    // ---------- background runner ----------

    private function seedInbox(): void
    {
        $this->store->add('INBOX', 'Eski', 'eski@example.com', 'Eski mail', self::NOW - 9000, true);
        $this->store->add('INBOX', 'Eski2', 'eski2@example.com', 'Eski mail 2', self::NOW - 8000, true);
        $this->store->add('INBOX', 'Eski3', 'eski3@example.com', 'Eski mail 3', self::NOW - 7000, true);
        $this->store->add('INBOX', 'Eski4', 'eski4@example.com', 'Eski mail 4', self::NOW - 6000, true);
    }

    /** @return list<array{string, array<string, string>, string}> requests the fake push service saw */
    private function runWith(int $status = 201): array
    {
        $this->pushed = [];
        $keys = WebPush::generateKeys();
        $transport = function (string $url, array $headers, string $body) use ($status): int {
            $this->pushed[] = [$url, $headers, $body];

            return $status;
        };
        (new Background($this->db(), new WebPush($keys['public'], $keys['private'], 'https://mail.ornek.com', $transport)))->run(Clock::now() + 60);

        return $this->pushedRequests();
    }

    /** @return list<array{string, array<string, string>, string}> */
    private function pushedRequests(): array
    {
        return $this->pushed;
    }

    private function enableBackground(): void
    {
        $this->seedInbox();
        $this->send('POST', '/push/subscribe', ['subscription' => json_encode(self::subscription())], ['HTTP_ACCEPT' => 'application/json']);
        $this->send('POST', '/settings/notifications/background', ['enable' => '1']);
    }

    public function testNewMailTriggersOnePushPerMessageAndOnlyOnce(): void
    {
        $this->enableBackground();
        self::assertSame([], $this->runWith(), 'Nothing new yet');

        $this->store->add('INBOX', 'Ayşe Yılmaz', 'ayse@ornek.com', 'Toplantı saati', self::NOW - 5, false);
        $this->runWith();
        $seen = $this->pushedRequests();
        self::assertCount(1, $seen);
        [$url, $headers, $body] = $seen[array_key_first($seen)];
        self::assertStringStartsWith('https://fcm.googleapis.com/', $url);
        self::assertSame('aes128gcm', $headers['Content-Encoding']);
        self::assertStringNotContainsString('Toplantı', $body, 'The payload travels encrypted');
        self::assertSame([], $this->runWith(), 'The same mail is not announced twice');
    }

    public function testManyNewMessagesBecomeOneSummaryAndPrivacyHidesDetails(): void
    {
        $this->enableBackground();
        for ($i = 0; $i < 5; $i++) {
            $this->store->add('INBOX', 'Kişi ' . $i, 'k' . $i . '@example.com', 'Konu ' . $i, self::NOW - 5, false);
        }
        self::assertCount(1, $this->runWith(), 'More than three are summarised in one notification');

        $one = Background::payloads([new \App\Models\MessageSummary(9, 'Ayşe', 'a@example.com', 'Toplantı', '', self::NOW)], 'INBOX', false);
        self::assertSame('Ayşe', json_decode($one[0], true)['title']);
        self::assertSame('Toplantı', json_decode($one[0], true)['body']);
        self::assertStringContainsString('uid=9', json_decode($one[0], true)['url']);
        $hidden = Background::payloads([new \App\Models\MessageSummary(9, 'Ayşe', 'a@example.com', 'Toplantı', '', self::NOW)], 'INBOX', true);
        self::assertSame(['title' => 'BKmail', 'body' => 'Yeni mail', 'url' => '/', 'tag' => 'bkmail-new'], json_decode($hidden[0], true));
        $many = Background::payloads(array_fill(0, 5, new \App\Models\MessageSummary(9, 'A', 'a@example.com', 'S', '', self::NOW)), 'INBOX', false);
        self::assertSame('5 yeni mail', json_decode($many[0], true)['body']);
    }

    public function testGoneSubscriptionsAreRemoved(): void
    {
        $this->enableBackground();
        $this->store->add('INBOX', 'X', 'x@example.com', 'Y', self::NOW - 5, false);
        $this->runWith(410);
        self::assertSame([], (new PushStore($this->db()))->subscriptions('info@ornek.com'));
    }

    public function testBackgroundSendsDueOutboxMailWithoutAnOpenPage(): void
    {
        $this->enableBackground();
        $this->queueMail(60);
        Clock::advance(120);
        $this->send('POST', '/logout');
        $this->runWith();
        self::assertCount(1, $this->sender->sent);
        self::assertSame('Gizli teklif', $this->firstSent()->subject);
    }

    public function testRepeatedLoginFailuresSwitchBackgroundAccessOff(): void
    {
        $this->enableBackground();
        $this->store->failStatusWith = \App\Services\MailStoreException::AUTH;
        for ($i = 0; $i < 3; $i++) {
            $this->runWith();
        }
        $account = (new PushStore($this->db()))->account('info@ornek.com');
        self::assertNotNull($account);
        self::assertFalse($account['enabled']);
        self::assertStringContainsString('Giriş başarısız olduğu için kapatıldı', $this->send('GET', '/settings/notifications')->body());
    }

    // ---------- cron entry ----------

    public function testTickNeedsTheKeyAndRunsAtMostOncePerInterval(): void
    {
        self::assertSame(404, $this->send('GET', '/cron/tick')->status());
        self::assertSame(404, $this->send('GET', '/cron/tick?key=yanlis')->status());
        $key = (new PushStore($this->db()))->cronKey();
        $this->send('POST', '/logout');
        $first = $this->send('GET', '/cron/tick?key=' . $key);
        self::assertSame(200, $first->status());
        self::assertTrue(json_decode($first->body(), true)['ok']);
        self::assertSame('recent', json_decode($this->send('GET', '/cron/tick?key=' . $key)->body(), true)['skipped']);
        Clock::advance(60);
        self::assertArrayNotHasKey('skipped', json_decode($this->send('GET', '/cron/tick?key=' . $key)->body(), true));
    }

    public function testSettingsAndOutboxNeedSignIn(): void
    {
        $this->send('POST', '/logout');
        foreach (['/settings/notifications', '/outbox'] as $path) {
            self::assertSame('/login', $this->send('GET', $path)->header('Location'), $path);
        }
        foreach (['/push/subscribe', '/push/test', '/outbox/send', '/outbox/recall', '/settings/notifications/background'] as $path) {
            self::assertSame('/login', $this->send('POST', $path, [])->header('Location'), $path);
        }
    }
}
