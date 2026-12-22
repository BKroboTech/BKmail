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
use App\Services\CalendarStore;
use App\Services\CalendarSync;
use App\Services\GoogleCalendar;
use App\Services\CalendarException;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeGoogle;
use Tests\Support\FakeMailServerTester;
use Tests\Support\FakeMailStore;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/** Calendar screens and the sync with a fake Google (SPEC §9I). */
final class CalendarTest extends TestCase
{
    use TempDirs;

    private const NOW = 1_781_265_600; // Friday 12 June 2026, 12:00 UTC
    private const ME = 'info@ornek.com';

    private ?Database $db = null;
    private Kernel $kernel;
    private CookieJar $jar;
    private FakeGoogle $google;
    private FakeMailStore $mail;
    private CalendarStore $store;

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
        $this->mail = new FakeMailStore();
        App::setMailFactory(fn (): FakeMailStore => $this->mail);
        $this->google = new FakeGoogle();
        GoogleCalendar::setTransport(($this->google)(...));
        $router = new Router();
        (require dirname(__DIR__, 2) . '/app/routes.php')($router);
        $this->kernel = new Kernel($router);
        $this->jar = new CookieJar();
        $this->send('GET', '/login');
        $this->send('POST', '/login', ['email' => self::ME, 'password' => 'gizli']);
        $this->store = new CalendarStore($db);
    }

    protected function tearDown(): void
    {
        GoogleCalendar::setTransport(null);
        if ($this->db !== null) {
            TestDatabase::dropTables($this->db);
        }
        App::setMailFactory(null);
        App::setDb(null);
        $this->removeTempDirs();
    }

    public function testConnectingStoresSecretsEncryptedAndChecksState(): void
    {
        $this->send('POST', '/settings/calendar/client', ['client_id' => 'client-1234.apps.example.com', 'client_secret' => 'very-secret-value']);
        $redirect = $this->send('GET', '/settings/calendar/connect');
        $location = (string) $redirect->header('Location');
        self::assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        self::assertSame(GoogleCalendar::SCOPES, $query['scope']);

        $this->send('GET', '/calendar/google/finish?code=abc&state=wrong');
        self::assertFalse($this->store->account(self::ME)['connected'] ?? true);

        $this->send('GET', '/settings/calendar/connect');
        $location = (string) $this->send('GET', '/settings/calendar/connect')->header('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->send('GET', '/calendar/google/finish?code=abc&state=' . $query['state']);
        self::assertSame([self::ME], $this->store->connected());
        self::assertCount(1, $this->store->calendars(self::ME));

        $row = $this->db?->first('SELECT * FROM ' . $this->db->table('cal_accounts'));
        foreach (['very-secret-value', 'refresh-1', 'access-1'] as $plain) {
            self::assertStringNotContainsString($plain, implode(' ', array_map('strval', (array) $row)));
        }
        self::assertStringNotContainsString('very-secret-value', $this->send('GET', '/settings/calendar')->body());
    }

    public function testCallbackDoesNotStartASessionAndMovesOnWithinTheSite(): void
    {
        $response = $this->kernel->handle(new Request('GET', '/calendar/google/callback', ['code' => 'a"b', 'state' => 's'], [], ['HTTPS' => 'on'], []));
        self::assertSame(200, $response->status());
        self::assertSame([], $response->cookies());
        self::assertStringContainsString('url=/calendar/google/finish?code=a%22b', $response->body());
    }

    public function testMonthShowsEventsAndRecurringOnesAreReadOnly(): void
    {
        $this->connect();
        $this->google->put('one', ['summary' => 'Robotik atölye', 'start' => ['dateTime' => '2026-06-15T10:00:00+00:00'], 'end' => ['dateTime' => '2026-06-15T11:00:00+00:00']]);
        $this->google->put('rep_1', ['summary' => 'Haftalık ders', 'recurringEventId' => 'rep', 'start' => ['date' => '2026-06-16'], 'end' => ['date' => '2026-06-17']]);
        Clock::advance(120);
        $html = $this->send('GET', '/calendar?month=2026-06&day=2026-06-15')->body();
        self::assertStringContainsString('Robotik atölye', $html);
        self::assertStringContainsString('cal__day--today', $html);

        $html = $this->send('GET', '/calendar?month=2026-06&day=2026-06-16')->body();
        self::assertStringContainsString('Haftalık ders', $html);
        $id = $this->id('rep_1', 1);
        $page = $this->send('GET', '/calendar/event?id=' . $id)->body();
        self::assertStringContainsString(' disabled>', $page);
        self::assertStringNotContainsString('/calendar/delete?id=', $page);
        self::assertSame('/calendar', $this->send('POST', '/calendar/delete', ['id' => (string) $id])->header('Location'));
        self::assertArrayHasKey('rep_1', $this->google->events);
    }

    public function testAddEditAndDeleteGoToGoogleAndKeepUnknownFields(): void
    {
        $this->connect();
        $calendar = (string) array_key_first($this->store->calendars(self::ME));
        $form = ['title' => 'Toplantı', 'date' => '2026-06-20', 'end_date' => '2026-06-20', 'start' => '14:00', 'end' => '15:00', 'location' => '', 'description' => '', 'calendar' => $calendar];
        $this->send('POST', '/calendar/save', $form + ['id' => '0']);
        self::assertSame('Toplantı', $this->google->events['new1']['summary']);

        $this->google->events['new1']['attendees'] = [['email' => 'ayse@ornek.com']];
        $event = $this->store->event(self::ME, $this->id('new1'));
        $this->send('POST', '/calendar/save', ['title' => 'Yeni başlık', 'id' => (string) $event['id'], 'etag' => (string) $event['etag']] + $form);
        $patch = $this->last('PATCH');
        self::assertSame(['summary' => 'Yeni başlık'], json_decode($patch['body'], true));
        self::assertContains('If-Match: ' . $event['etag'], $patch['headers']);
        self::assertSame([['email' => 'ayse@ornek.com']], $this->google->events['new1']['attendees']);

        $this->google->put('keep', ['summary' => 'Kalsın', 'start' => ['date' => '2026-06-21'], 'end' => ['date' => '2026-06-22']]);
        (new CalendarSync($this->db ?? App::db()))->run(self::ME);
        $event = $this->store->event(self::ME, $this->id('new1'));
        self::assertStringContainsString('method="post" action="/calendar/delete"', $this->send('GET', '/calendar/delete?id=' . $event['id'])->body());
        self::assertArrayHasKey('new1', $this->google->events, 'Asking does not delete');
        $this->send('POST', '/calendar/delete', ['id' => (string) $event['id'], 'etag' => (string) $event['etag']]);
        self::assertSame(['keep'], array_keys($this->google->events));
        self::assertNotNull($this->store->event(self::ME, $this->id('keep')));
    }

    public function testAChangeAtGoogleIsNeverOverwrittenSilently(): void
    {
        $this->connect();
        $this->google->put('one', ['summary' => 'Eski', 'start' => ['date' => '2026-06-15'], 'end' => ['date' => '2026-06-16']]);
        (new CalendarSync(App::db()))->run(self::ME);
        $event = $this->store->event(self::ME, $this->id('one'));
        $this->google->put('one', ['summary' => 'Google tarafında']);

        $response = $this->send('POST', '/calendar/save', [
            'id' => (string) $event['id'], 'etag' => (string) $event['etag'], 'title' => 'Benim', 'all_day' => '1', 'date' => '2026-06-15',
            'end_date' => '2026-06-15', 'location' => '', 'description' => '', 'calendar' => (string) $event['calendar_id'],
        ]);
        self::assertSame(409, $response->status());
        self::assertStringContainsString('Google tarafında', $response->body());
        self::assertSame('Google tarafında', $this->google->events['one']['summary']);
    }

    public function testErrorsAndPartialAnswersDeleteNothing(): void
    {
        $this->connect();
        $this->google->put('one', ['summary' => 'Dursun', 'start' => ['date' => '2026-06-15'], 'end' => ['date' => '2026-06-16']]);
        $sync = new CalendarSync(App::db());
        $sync->run(self::ME);
        $answers = [
            [500, '{}'], [0, ''], [200, '{}'], [200, '{"items":[]}'], // the last one has no sync token: half an answer
            [200, '{"items":[],"nextSyncToken":"x"}'],
        ];
        foreach ($answers as $answer) {
            $this->google->fail = ['/calendars/test/events' => $answer];
            try {
                $sync->run(self::ME);
            } catch (CalendarException) {
            }
            self::assertNotNull($this->store->event(self::ME, $this->id('one')));
        }
        // An expired sync token and an empty full read keep the copy too.
        $this->google->fail = ['syncToken=' => [410, '{}'], 'singleEvents=false' => [200, '{"items":[],"nextSyncToken":"y"}']];
        $sync->run(self::ME);
        self::assertNotNull($this->store->event(self::ME, $this->id('one')));
        // Only an event that Google reports as cancelled leaves.
        $this->google->fail = [];
        $this->google->put('one', ['status' => 'cancelled']);
        $sync->run(self::ME);
        self::assertSame(0, $this->id('one'));
    }

    public function testAnExpiredGrantAsksToReconnect(): void
    {
        $this->connect();
        $this->store->saveToken(self::ME, ['access' => 'access-1', 'refresh' => '', 'expires' => 0]);
        $this->google->fail = ['oauth2.googleapis.com/token' => [400, '{"error":"invalid_grant"}']];
        $this->send('POST', '/settings/calendar/sync');
        self::assertTrue($this->store->account(self::ME)['needs_reconnect'] ?? false);
        self::assertStringContainsString('/settings/calendar/connect', $this->send('GET', '/settings/calendar')->body());
    }

    public function testDisconnectRemovesOnlyTheLocalCopyOfThisMailbox(): void
    {
        $this->connect();
        $this->connect('okul@ornek.com');
        $this->google->put('one', ['summary' => 'x', 'start' => ['date' => '2026-06-15'], 'end' => ['date' => '2026-06-16']]);
        (new CalendarSync(App::db()))->run(self::ME);
        self::assertSame([], $this->store->days('okul@ornek.com', '2026-06-01', '2026-06-30'));
        self::assertNull($this->store->event('okul@ornek.com', $this->id('one')));

        $before = count($this->google->requests);
        $this->send('POST', '/settings/calendar/disconnect');
        self::assertNull($this->store->account(self::ME));
        self::assertNotNull($this->store->account('okul@ornek.com'));
        self::assertCount($before, $this->google->requests, 'Nothing is sent to Google');
        self::assertArrayHasKey('one', $this->google->events);
    }

    public function testAnInvitationIsAddedOnce(): void
    {
        $this->connect();
        $ics = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:invite-1@ornek.com\r\nSUMMARY:Veli toplantısı\r\nDTSTART;TZID=Europe/Istanbul:20260618T140000\r\nDTEND;TZID=Europe/Istanbul:20260618T150000\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $raw = "From: okul@ornek.com\r\nTo: " . self::ME . "\r\nSubject: Davet\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=b\r\n\r\n--b\r\nContent-Type: text/plain\r\n\r\nDavet\r\n--b\r\nContent-Type: text/calendar; name=davet.ics\r\nContent-Disposition: attachment; filename=davet.ics\r\n\r\n{$ics}--b--\r\n";
        $uid = $this->mail->addRaw('INBOX', $raw, true, false, self::NOW);
        $calendar = (string) array_key_first($this->store->calendars(self::ME));
        $post = ['folder' => 'INBOX', 'uid' => (string) $uid, 'calendar' => $calendar];
        self::assertStringContainsString('action="/calendar/invite"', $this->send('GET', '/message?folder=INBOX&uid=' . $uid)->body());
        $this->send('POST', '/calendar/invite', $post);
        $this->send('POST', '/calendar/invite', $post);
        self::assertCount(1, $this->google->events);
        $event = reset($this->google->events);
        self::assertSame('2026-06-18T14:00:00+03:00', $event['start']['dateTime']);
    }

    public function testBottomMenuHasCalendarInsteadOfSettings(): void
    {
        $html = $this->send('GET', '/calendar')->body();
        preg_match('~<nav class="tabbar".*?</nav>~s', $html, $menu);
        self::assertStringContainsString('href="/calendar"', $menu[0]);
        self::assertStringNotContainsString('href="/settings"', $menu[0]);
    }

    private function connect(string $email = self::ME): void
    {
        $store = new CalendarStore(App::db());
        $store->saveClient($email, 'client-1234.apps.example.com', 'very-secret-value');
        $store->saveToken($email, ['access' => 'access-1', 'refresh' => 'refresh-1', 'expires' => 3600]);
        (new CalendarSync(App::db()))->run($email, true);
    }

    private function id(string $eventId, int $instance = 0): int
    {
        $row = App::db()->first('SELECT id FROM ' . App::db()->table('cal_events') . ' WHERE email = ? AND event_id = ? AND is_instance = ?', [self::ME, $eventId, $instance]);

        return (int) ($row['id'] ?? 0);
    }

    /** @return array{method: string, url: string, headers: list<string>, body: string} */
    private function last(string $method): array
    {
        $found = array_filter($this->google->requests, static fn (array $r): bool => $r['method'] === $method);

        return end($found) ?: ['method' => '', 'url' => '', 'headers' => [], 'body' => '{}'];
    }

    /** @param array<string, mixed> $post */
    private function send(string $method, string $path, array $post = []): Response
    {
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }
        if ($method === 'POST') {
            $post += ['_csrf' => Csrf::token()];
        }

        return $this->jar->take($this->kernel->handle(new Request($method, $path, $query, $post, ['HTTPS' => 'on'], $this->jar->cookies)));
    }
}
