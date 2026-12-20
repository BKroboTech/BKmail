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
 * Inbox, folders, starred list and list actions against an in-memory mailbox (SPEC §8.2).
 */
final class MailboxTest extends TestCase
{
    use TempDirs;

    private const NOW = 1_781_265_600; // Friday 12 June 2026, 12:00 UTC

    private ?Database $db = null;
    private Kernel $kernel;
    private CookieJar $jar;
    private FakeMailStore $store;
    /** @var list<array{string, string}> */
    private array $logins = [];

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
        App::setMailFactory(function (string $email, string $password): MailStore {
            $this->logins[] = [$email, $password];

            return $this->store;
        });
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

    private function seedInbox(): void
    {
        $this->store->add('INBOX', 'Hosting Bilgi', 'destek@example.com', 'Hizmet bilgilendirmesi', self::NOW - 10 * 86400, true);
        $this->store->add('INBOX', 'Udemy', 'kurs@example.com', 'Kursun yayında', self::NOW - 86400, false, true, 'Scratch kursun onaylandı.');
        $this->store->add('INBOX', 'Bilim Ortaokulu', 'okul@ornek.com', 'Robotik atölye teklifi', self::NOW - 3 * 3600, false, false, '', true);
        $this->store->add('INBOX', 'Ayşe Yılmaz', 'ayse@ornek.com', 'Arduino kursu kaydı', self::NOW - 600, false, false, 'Merhaba Hocam, oğlum Can için kayıt…');
    }

    public function testInboxListsMessagesInGroupsWithTheUnreadCard(): void
    {
        $this->seedInbox();
        $response = $this->send('GET', '/');
        $html = $response->body();
        self::assertSame(200, $response->status());
        self::assertSame([['info@ornek.com', 'gizli']], $this->logins, 'The session password opens the mailbox');
        self::assertGreaterThan(0, $this->store->closed, 'The IMAP connection is closed at the end of the request');

        self::assertStringContainsString('3 yeni', $html);
        self::assertStringContainsString('OKUNMAMIŞ', $html);
        self::assertStringContainsString('Son kontrol 12:00', $html);
        self::assertStringContainsString('En son: Ayşe Yılmaz · Arduino kursu kaydı', $html);
        self::assertStringContainsString('href="/?filter=unread"', $html);
        self::assertStringContainsString('value="read_all"', $html);

        // Groups in order with "unread / total".
        $positions = array_map(static fn (string $label): int|false => strpos($html, '>' . $label . '</h2>'), ['Bugün', 'Dün', 'Daha eski']);
        self::assertSame($positions, array_filter($positions));
        self::assertSame([$positions[0], $positions[1], $positions[2]], [min($positions), $positions[1], max($positions)]);
        self::assertStringContainsString('2 / 2 okunmadı', $html);
        self::assertStringContainsString('0 / 1 okunmadı', $html);

        // Rows: newest first, unread, star, attachment, preview, time.
        self::assertLessThan(strpos($html, 'Robotik atölye teklifi'), strpos($html, 'Arduino kursu kaydı'));
        self::assertMatchesRegularExpression('#<li class="mail-item is-unread" data-uid="4"#', $html);
        self::assertStringContainsString('class="mail-item is-unread is-flagged" data-uid="2"', $html);
        self::assertStringContainsString('<span class="avatar" aria-hidden="true">AY</span>', $html);
        self::assertStringContainsString('Merhaba Hocam, oğlum Can için kayıt…', $html);
        self::assertStringContainsString('>11:50</time>', $html);
        self::assertStringContainsString('>2 Haz</time>', $html);
        self::assertStringContainsString('<span class="sr-only">Ekli</span>', $html);
        self::assertStringContainsString('href="/message?folder=INBOX&amp;uid=4"', $html);
        self::assertStringContainsString('<a class="tabbar__item" href="/" aria-current="page">', $html);
        self::assertStringContainsString('/assets/js/mailbox.js', $html);
        self::assertStringNotContainsString('style="', $html);
    }

    public function testEscapesEverythingFromTheMailbox(): void
    {
        $this->store->add('INBOX', '<script>alert(1)</script>', 'x@example.com', '"><img src=x onerror=alert(2)>', self::NOW, false, false, '<b>kalın</b>');
        $html = $this->send('GET', '/')->body();
        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringContainsString('&lt;b&gt;kalın&lt;/b&gt;', $html);
    }

    public function testEmptyFolderAndNoUnreadCard(): void
    {
        $html = $this->send('GET', '/')->body();
        self::assertStringContainsString('Bu klasör boş', $html);
        self::assertStringNotContainsString('OKUNMAMIŞ', $html);
        self::assertStringNotContainsString('data-select-toggle', $html);
    }

    public function testPaginationAndPartialRowsForInfiniteScroll(): void
    {
        for ($i = 1; $i <= 120; $i++) {
            $this->store->add('INBOX', 'Gönderen ' . $i, 'g' . $i . '@example.com', 'Konu ' . $i, self::NOW - $i * 3600, true);
        }
        $html = $this->send('GET', '/')->body();
        self::assertSame(50, substr_count($html, '<li class="mail-item'));
        self::assertStringContainsString('Konu 120', $html);
        self::assertStringNotContainsString('>Konu 70<', $html);
        self::assertStringContainsString('href="/?page=2" data-more', $html);
        self::assertStringContainsString('120 mail', $html);

        $rows = $this->send('GET', '/?page=3&partial=rows')->body();
        self::assertSame(20, substr_count($rows, '<li class="mail-item'));
        self::assertStringNotContainsString('<html', $rows);
        self::assertStringNotContainsString('data-more', $rows);
        self::assertStringContainsString('Konu 1<', $rows);

        $region = $this->send('GET', '/?partial=region')->body();
        self::assertStringContainsString('data-mail-list', $region);
        self::assertStringNotContainsString('class="tabbar"', $region);

        $this->db?->execute('INSERT INTO bkmt_user_prefs (email, lang, theme, page_size, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)', ['info@ornek.com', 'tr', 'auto', 20, Clock::sql(), Clock::sql()]);
        self::assertSame(20, substr_count($this->send('GET', '/')->body(), '<li class="mail-item'));
    }

    public function testUnreadFilterStarredTabAndOtherFolders(): void
    {
        $this->seedInbox();
        $this->store->add('INBOX.Projeler.Robotik', 'Ali', 'ali@ornek.com', 'Sensör listesi', self::NOW - 7200, true, true);

        $unread = $this->send('GET', '/?filter=unread')->body();
        self::assertSame(3, substr_count($unread, '<li class="mail-item'));
        self::assertStringContainsString('href="/">Tümü</a>', $unread);

        $starred = $this->send('GET', '/starred')->body();
        self::assertSame(1, substr_count($starred, '<li class="mail-item'));
        self::assertStringContainsString('Kursun yayında', $starred);
        self::assertStringContainsString('<a class="tabbar__item" href="/starred" aria-current="page">', $starred);
        self::assertStringNotContainsString('Sensör listesi', $starred, 'Starred shows the Inbox only');

        $folder = $this->send('GET', '/?folder=INBOX.Projeler.Robotik')->body();
        self::assertStringContainsString('<h1 class="app-header__title">Robotik</h1>', $folder);
        self::assertStringContainsString('Sensör listesi', $folder);
        self::assertStringContainsString('<a class="tabbar__item" href="/folders" aria-current="page">', $folder);
        self::assertStringNotContainsString('OKUNMAMIŞ', $folder);

        self::assertSame('/', $this->send('GET', '/?folder=NoSuchFolder')->header('Location'));
        $this->store->messages['INBOX'][2]->flagged = false;
        self::assertStringContainsString('Yıldızlı mail yok', $this->send('GET', '/starred')->body());
    }

    public function testFolderPageShowsSpecialFoldersFirstWithCounts(): void
    {
        $this->seedInbox();
        $this->store->add('INBOX.Junk', 'Spam', 'spam@example.com', 'Kazandınız', self::NOW, false);
        $html = $this->send('GET', '/folders')->body();
        $order = array_map(static fn (string $name): int => (int) strpos($html, '<span class="folder-row__name">' . $name . '</span>'), ['Gelen kutusu', 'Taslaklar', 'Giden', 'Spam', 'Çöp', 'Projeler', 'Robotik']);
        $sorted = $order;
        sort($sorted);
        self::assertSame($sorted, $order);
        self::assertNotContains(0, $order);
        self::assertStringContainsString('<span class="chip chip--count">3<', $html);
        self::assertStringContainsString('class="folder-row folder-row--d1"', $html);
        self::assertStringContainsString('href="/?folder=INBOX.Projeler.Robotik"', $html);
    }

    public function testFolderNamesAreCachedInTheSession(): void
    {
        $this->send('GET', '/');
        $this->send('GET', '/starred');
        self::assertSame(1, count(array_filter($this->store->calls, static fn (string $c): bool => $c === 'folders')));
        Clock::freeze(self::NOW + 301);
        $this->send('GET', '/');
        self::assertSame(2, count(array_filter($this->store->calls, static fn (string $c): bool => $c === 'folders')));
    }

    public function testBulkActionsWithoutJavaScript(): void
    {
        $this->seedInbox();
        $read = $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'read', 'uids' => ['3', '4'], 'back' => '/?filter=unread']);
        self::assertSame('/?filter=unread', $read->header('Location'));
        self::assertTrue($this->store->messages['INBOX'][3]->seen);
        self::assertTrue($this->store->messages['INBOX'][4]->seen);
        self::assertStringContainsString('2 mail okundu olarak işaretlendi.', $this->send('GET', '/')->body());

        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'star', 'uids' => ['1']]);
        self::assertTrue($this->store->messages['INBOX'][1]->flagged);
        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'unread', 'uids' => ['1']]);
        self::assertFalse($this->store->messages['INBOX'][1]->seen);

        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'move', 'target' => 'INBOX.Projeler', 'uids' => ['1']]);
        self::assertArrayNotHasKey(1, $this->store->messages['INBOX']);
        self::assertCount(1, $this->store->messages['INBOX.Projeler']);

        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'spam', 'uids' => ['2']]);
        self::assertCount(1, $this->store->messages['INBOX.Junk']);
        $junk = $this->send('GET', '/?folder=INBOX.Junk')->body();
        self::assertStringContainsString('value="notspam"', $junk);
        $this->send('POST', '/mail/action', ['folder' => 'INBOX.Junk', 'action' => 'notspam', 'uids' => ['1']]);
        self::assertCount(0, $this->store->messages['INBOX.Junk']);

        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'read_all']);
        self::assertSame(0, $this->store->status('INBOX')['unread']);
    }

    public function testDeleteMovesToTrashAndPurgesOnlyWithConfirmation(): void
    {
        $this->seedInbox();
        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'delete', 'uids' => ['4']]);
        self::assertArrayNotHasKey(4, $this->store->messages['INBOX']);
        self::assertCount(1, $this->store->messages['INBOX.Trash']);
        self::assertStringContainsString('1 mail Çöp&#039;e taşındı.', $this->send('GET', '/')->body());

        $trash = $this->send('GET', '/?folder=INBOX.Trash')->body();
        self::assertStringContainsString('data-confirm="Seçili mailler kalıcı olarak silinecek.', $trash);

        $refused = $this->send('POST', '/mail/action', ['folder' => 'INBOX.Trash', 'action' => 'delete', 'uids' => ['1']], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(409, $refused->status());
        self::assertCount(1, $this->store->messages['INBOX.Trash']);

        $this->send('POST', '/mail/action', ['folder' => 'INBOX.Trash', 'action' => 'delete', 'confirm' => '1', 'uids' => ['1']]);
        self::assertCount(0, $this->store->messages['INBOX.Trash']);
        self::assertContains('expunge INBOX.Trash 1', $this->store->calls);
    }

    public function testEmptyTrashAndSpamNeedConfirmationAndOnlyWorkThere(): void
    {
        $this->seedInbox();
        $this->store->add('INBOX.Trash', 'A', 'a@example.com', 'Eski bir', self::NOW - 5000, true);
        $this->store->add('INBOX.Trash', 'B', 'b@example.com', 'Eski iki', self::NOW - 4000, true);
        $this->store->add('INBOX.Junk', 'C', 'c@example.com', 'Reklam', self::NOW - 3000, false);
        $json = ['HTTP_ACCEPT' => 'application/json'];

        $page = $this->send('GET', '/?folder=INBOX.Trash')->body();
        self::assertStringContainsString('value="empty"', $page);
        self::assertStringContainsString('Çöp kutusunu boşalt', $page);
        self::assertStringNotContainsString('value="empty"', $this->send('GET', '/')->body(), 'No empty button in the inbox');

        $refused = $this->send('POST', '/mail/action', ['folder' => 'INBOX.Trash', 'action' => 'empty'], $json);
        self::assertSame(409, $refused->status());
        self::assertCount(2, $this->store->messages['INBOX.Trash']);

        $inbox = $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'empty', 'confirm' => '1'], $json);
        self::assertSame(422, $inbox->status(), 'The inbox can never be emptied');
        self::assertCount(4, $this->store->messages['INBOX']);

        $done = $this->send('POST', '/mail/action', ['folder' => 'INBOX.Trash', 'action' => 'empty', 'confirm' => '1'], $json);
        self::assertSame(['ok' => true, 'result' => 'empty', 'count' => 2], json_decode($done->body(), true));
        self::assertCount(0, $this->store->messages['INBOX.Trash']);

        $this->send('POST', '/mail/action', ['folder' => 'INBOX.Junk', 'action' => 'empty', 'confirm' => '1']);
        self::assertCount(0, $this->store->messages['INBOX.Junk']);
    }

    public function testSelectAllScopeActsOnTheWholeFolderNotJustTheLoadedPage(): void
    {
        $this->seedInbox();
        for ($i = 0; $i < 30; $i++) {
            $this->store->add('INBOX.Projeler', 'X', 'x@example.com', 'Konu ' . $i, self::NOW - 100 * $i, false);
        }
        $this->send('POST', '/mail/action', ['folder' => 'INBOX.Projeler', 'action' => 'read', 'scope' => 'all', 'uids' => ['1']]);
        self::assertSame(0, $this->store->status('INBOX.Projeler')['unread']);

        $this->send('POST', '/mail/action', ['folder' => 'INBOX.Projeler', 'action' => 'move', 'target' => 'INBOX', 'scope' => 'all']);
        self::assertCount(0, $this->store->messages['INBOX.Projeler']);
        self::assertCount(34, $this->store->messages['INBOX']);

        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'read', 'scope' => 'all', 'filter' => 'flagged']);
        $unread = array_filter($this->store->messages['INBOX'], static fn ($m): bool => !$m->seen);
        self::assertCount(2, $unread, 'Everything was read first; the starred message is then read: 2 unread left');
    }

    public function testSearchResultsSupportBulkActionsAcrossFolders(): void
    {
        $this->seedInbox();
        $this->store->add('INBOX.Projeler', 'P', 'p@example.com', 'Arduino projesi', self::NOW - 50, false);
        $page = $this->send('GET', '/search?folder=INBOX&q=Arduino&scope=all&select=1')->body();
        self::assertStringContainsString('name="items[]" value="INBOX|4"', $page);
        self::assertStringContainsString('name="items[]" value="INBOX.Projeler|1"', $page);
        self::assertStringContainsString('data-select-all', $page);

        $this->send('POST', '/mail/action', ['action' => 'star', 'items' => ['INBOX|4', 'INBOX.Projeler|1']]);
        self::assertTrue($this->store->messages['INBOX'][4]->flagged);
        self::assertTrue($this->store->messages['INBOX.Projeler'][1]->flagged);
    }

    public function testFolderCreateRenameAndDelete(): void
    {
        $this->seedInbox();
        $edit = $this->send('GET', '/folders?edit=1')->body();
        self::assertStringContainsString('action="/folders/create"', $edit);
        self::assertStringContainsString('action="/folders/rename"', $edit);
        self::assertStringNotContainsString('/folders/delete" data-confirm-form', $this->send('GET', '/folders')->body());

        $this->send('POST', '/folders/create', ['name' => 'Müşteriler', 'parent' => '']);
        self::assertContains('create INBOX.' . mb_convert_encoding('Müşteriler', 'UTF7-IMAP', 'UTF-8'), $this->store->calls);

        $this->send('POST', '/folders/create', ['name' => 'Alt', 'parent' => 'INBOX.Projeler']);
        self::assertArrayHasKey('INBOX.Projeler.Alt', $this->store->messages);

        $dup = $this->send('POST', '/folders/create', ['name' => 'alt', 'parent' => 'INBOX.Projeler']);
        self::assertStringContainsString('Bu adda bir klasör zaten var', $this->send('GET', $dup->header('Location') ?? '/folders')->body());

        $this->send('POST', '/folders/rename', ['folder' => 'INBOX.Projeler', 'name' => 'Isler']);
        self::assertArrayNotHasKey('INBOX.Projeler', $this->store->messages);
        self::assertArrayHasKey('INBOX.Isler', $this->store->messages);
        self::assertArrayHasKey('INBOX.Isler.Alt', $this->store->messages, 'Subfolders follow the rename');
    }

    public function testFolderNamesAreValidatedAndSystemFoldersAreProtected(): void
    {
        $this->seedInbox();
        foreach (['', 'a/b', 'a.b', 'a%b', 'a*b', 'a&b', 'a#b', 'a\\b', str_repeat('x', 61), "tab\tname"] as $bad) {
            $before = count($this->store->messages);
            $this->send('POST', '/folders/create', ['name' => $bad]);
            self::assertCount($before, $this->store->messages, 'Rejected: ' . json_encode($bad));
        }
        $this->send('POST', '/folders/rename', ['folder' => 'INBOX.Trash', 'name' => 'Baska']);
        $this->send('POST', '/folders/rename', ['folder' => 'INBOX', 'name' => 'Baska']);
        $this->send('POST', '/folders/delete', ['folder' => 'INBOX.Trash', 'confirm' => '1']);
        $this->send('POST', '/folders/delete', ['folder' => 'INBOX.Sent', 'confirm' => '1']);
        $this->send('POST', '/folders/delete', ['folder' => 'INBOX', 'confirm' => '1']);
        self::assertArrayHasKey('INBOX.Trash', $this->store->messages);
        self::assertArrayHasKey('INBOX', $this->store->messages);
        self::assertSame([], array_filter($this->store->calls, static fn (string $c): bool => str_starts_with($c, 'rename') || str_starts_with($c, 'delete-folder')));

        $this->send('POST', '/folders/delete', ['folder' => 'INBOX.Projeler']);
        self::assertArrayHasKey('INBOX.Projeler', $this->store->messages, 'Deleting needs confirm=1');
        $this->send('POST', '/folders/delete', ['folder' => 'INBOX.Projeler', 'confirm' => '1']);
        self::assertArrayNotHasKey('INBOX.Projeler', $this->store->messages);
    }

    public function testFolderPostsNeedCsrfAndLogin(): void
    {
        $guest = new Request('POST', '/folders/create', [], ['name' => 'X'], ['HTTPS' => 'on'], []);
        self::assertContains($this->kernel->handle($guest)->status(), [302, 403, 419]);
        $noToken = $this->kernel->handle(new Request('POST', '/folders/create', [], ['name' => 'X'], ['HTTPS' => 'on'], $this->jar->cookies));
        self::assertContains($noToken->status(), [302, 403, 419]);
        self::assertArrayNotHasKey('INBOX.X', $this->store->messages);
    }

    public function testJsonActionsForSwipeAndStatusForPolling(): void
    {
        $this->seedInbox();
        $json = ['HTTP_ACCEPT' => 'application/json'];
        $response = $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'read', 'uids' => ['4']], $json);
        self::assertSame(200, $response->status());
        self::assertSame(['ok' => true, 'result' => 'read', 'count' => 1], json_decode($response->body(), true));

        $status = json_decode($this->send('GET', '/mail/status?folder=INBOX', [], $json)->body(), true);
        self::assertSame(['unread' => 2, 'total' => 4, 'uidnext' => 5, 'checked' => '12:00'], $status);
        self::assertSame(404, $this->send('GET', '/mail/status?folder=Yok', [], $json)->status());
    }

    public function testInvalidActionsChangeNothing(): void
    {
        $this->seedInbox();
        $json = ['HTTP_ACCEPT' => 'application/json'];
        foreach ([
            ['folder' => 'INBOX', 'action' => 'explode', 'uids' => ['1']],
            ['folder' => 'INBOX', 'action' => 'read', 'uids' => ['abc', '-3']],
            ['folder' => 'Yok', 'action' => 'read', 'uids' => ['1']],
            ['folder' => 'INBOX', 'action' => 'move', 'target' => 'INBOX', 'uids' => ['1']],
            ['folder' => 'INBOX', 'action' => 'move', 'target' => 'Yok', 'uids' => ['1']],
            ['folder' => 'INBOX', 'action' => 'notspam', 'uids' => ['1']],
        ] as $post) {
            self::assertSame(422, $this->send('POST', '/mail/action', $post, $json)->status(), json_encode($post) ?: '');
        }
        self::assertSame([], array_values(array_filter($this->store->calls, static fn (string $c): bool => preg_match('/^(flag|move|expunge)/', $c) === 1)));

        $noCsrf = $this->kernel->handle(new Request('POST', '/mail/action', [], ['folder' => 'INBOX', 'action' => 'read', 'uids' => ['1']], ['HTTPS' => 'on'], $this->jar->cookies));
        self::assertSame(419, $noCsrf->status());
        self::assertSame('/', $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'read', 'uids' => ['1'], 'back' => 'https://evil.example.com'])->header('Location'));
    }

    public function testUnreachableServerShowsAnErrorPage(): void
    {
        $this->store->failWith = MailStoreException::CONNECT;
        $response = $this->send('GET', '/');
        self::assertSame(503, $response->status());
        self::assertStringContainsString('Posta sunucusuna ulaşılamadı.', $response->body());
        self::assertStringContainsString('class="tabbar"', $response->body());
        self::assertSame(503, $this->send('GET', '/mail/status', [], ['HTTP_ACCEPT' => 'application/json'])->status());
    }

    public function testRejectedPasswordSignsOut(): void
    {
        $this->store->failWith = MailStoreException::AUTH;
        self::assertSame('/login', $this->send('GET', '/')->header('Location'));
        $this->store->failWith = null;
        self::assertSame('/login', $this->send('GET', '/')->header('Location'), 'Signed out');
        self::assertStringContainsString('Posta sunucusu şifreni artık kabul etmiyor.', $this->send('GET', '/login')->body());
    }

    public function testGuestsAreRedirected(): void
    {
        $this->send('POST', '/logout');
        foreach (['/', '/folders', '/starred', '/mail/status'] as $path) {
            self::assertSame('/login', $this->send('GET', $path)->header('Location'), $path);
        }
        self::assertSame([], array_values(array_filter($this->store->calls, static fn (string $c): bool => str_starts_with($c, 'messages'))));
    }
}
