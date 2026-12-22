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
use App\Services\CalendarException;
use App\Services\CalendarStore;
use App\Services\CalendarSync;
use App\Services\ICloudCalendar;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeICloud;
use Tests\Support\FakeMailServerTester;
use Tests\Support\FakeMailStore;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/** iCloud over a fake CalDAV server (SPEC §9I). */
final class ICloudTest extends TestCase
{
    use TempDirs;

    private const NOW = 1_781_265_600; // Friday 12 June 2026, 12:00 UTC
    private const ME = 'info@ornek.com';
    private const PASSWORD = 'abcd-efgh-ijkl-mnop';

    private ?Database $db = null;
    private Kernel $kernel;
    private CookieJar $jar;
    private FakeICloud $icloud;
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
        $this->icloud = new FakeICloud();
        ICloudCalendar::setTransport(($this->icloud)(...));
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
        ICloudCalendar::setTransport(null);
        if ($this->db !== null) {
            TestDatabase::dropTables($this->db);
        }
        App::setMailFactory(null);
        App::setDb(null);
        $this->removeTempDirs();
    }

    public function testOnlyAnAppSpecificPasswordIsTakenAndItIsStoredEncrypted(): void
    {
        self::assertSame(422, $this->send('POST', '/settings/calendar/icloud', ['apple_id' => 'kisi@example.com', 'app_password' => 'NormalPassword1'])->status());
        self::assertSame([], $this->icloud->requests, 'Nothing is sent to Apple');
        $this->connect();
        self::assertSame('kisi@example.com', $this->store->icloud(self::ME)['apple_id'] ?? '');
        self::assertSame(['BKmail Test'], array_column($this->store->calendars(self::ME), 'name'));
        $row = implode(' ', array_map('strval', (array) App::db()->first('SELECT * FROM ' . App::db()->table('icloud_accounts'))));
        self::assertStringNotContainsString(self::PASSWORD, $row);
        self::assertStringNotContainsString('kisi@example.com', $row);
        self::assertStringNotContainsString(self::PASSWORD, $this->send('GET', '/settings/calendar')->body());
    }

    public function testCredentialsNeverLeaveIcloud(): void
    {
        self::assertFalse(ICloudCalendar::allowed('http://caldav.icloud.com/'));
        self::assertFalse(ICloudCalendar::allowed('https://caldav.icloud.com.example.com/'));
        self::assertFalse(ICloudCalendar::allowed('https://example.com/?.icloud.com/'));
        $this->icloud->fail = ['current-user-principal' => [207, '<D:multistatus xmlns:D="DAV:"><D:response><D:propstat><D:prop><D:current-user-principal><D:href>https://example.com/p/</D:href></D:current-user-principal></D:prop></D:propstat></D:response></D:multistatus>']];
        $this->send('POST', '/settings/calendar/icloud', ['apple_id' => 'kisi@example.com', 'app_password' => self::PASSWORD]);
        foreach ($this->icloud->requests as $request) {
            self::assertStringStartsWith('https://caldav.icloud.com/', $request['url']);
        }
        self::assertNull($this->store->icloud(self::ME));
    }

    public function testEventsAreShownAndRepeatingOnesKeepTheHourAcrossSummerTime(): void
    {
        $this->icloud->put('one.ics', FakeICloud::ics('UID:one', 'SUMMARY:Robotik atölye', 'DTSTART:20260615T100000Z', 'DTEND:20260615T110000Z'));
        $this->icloud->put('weekly.ics', FakeICloud::ics('UID:w', 'SUMMARY:Haftalık ders', 'DTSTART;TZID=Europe/Berlin:20261019T090000', 'DURATION:PT1H', 'RRULE:FREQ=WEEKLY;COUNT=4', 'EXDATE;TZID=Europe/Berlin:20261102T090000'));
        $this->connect();
        self::assertStringContainsString('Robotik atölye', $this->send('GET', '/calendar?month=2026-06&day=2026-06-15')->body());

        $sync = new CalendarSync(App::db());
        $sync->expand(self::ME, '2026-10-01', '2026-11-30');
        $days = $this->store->days(self::ME, '2026-10-01', '2026-11-30');
        self::assertSame(['2026-10-19', '2026-10-26', '2026-11-09'], array_keys($days));
        self::assertSame('07:00', gmdate('H:i', (int) $days['2026-10-19'][0]['start_ts']));
        self::assertSame('08:00', gmdate('H:i', (int) $days['2026-10-26'][0]['start_ts']), 'Winter time: still 09:00 in Berlin');
        $id = (string) $days['2026-10-19'][0]['id'];
        self::assertStringContainsString(' disabled>', $this->send('GET', '/calendar/event?id=' . $id)->body());
    }

    public function testEditingChangesOnlyThoseLines(): void
    {
        $this->icloud->put('one.ics', FakeICloud::ics('UID:one', 'SUMMARY:Eski', 'DTSTART:20260615T100000Z', 'DTEND:20260615T110000Z', 'ATTENDEE:mailto:ayse@ornek.com', 'X-APPLE-THING:1', 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:Hatırlatma', 'TRIGGER:-PT15M', 'END:VALARM'));
        $this->connect();
        $event = $this->first('2026-06-15');
        $form = ['id' => (string) $event['id'], 'etag' => (string) $event['etag'], 'title' => 'Yeni; başlık', 'date' => '2026-06-15', 'end_date' => '2026-06-15', 'start' => '10:00', 'end' => '11:00', 'location' => '', 'description' => '', 'calendar' => (string) $event['calendar_id']];
        self::assertSame(303, $this->send('POST', '/calendar/save', $form)->status());
        $ics = $this->icloud->objects['one.ics']['ics'];
        foreach (['SUMMARY:Yeni\\; başlık', 'DTSTART:20260615T100000Z', 'ATTENDEE:mailto:ayse@ornek.com', 'X-APPLE-THING:1', 'TRIGGER:-PT15M', 'DESCRIPTION:Hatırlatma'] as $line) {
            self::assertStringContainsString($line . "\r\n", $ics);
        }
        self::assertStringNotContainsString('Eski', $ics);

        // Changed elsewhere meanwhile: nothing is overwritten.
        $this->icloud->put('one.ics', str_replace('Yeni\\; başlık', 'Telefonda', $ics));
        $event = $this->first('2026-06-15');
        $response = $this->send('POST', '/calendar/save', ['etag' => (string) $event['etag'], 'title' => 'Benim'] + $form);
        self::assertSame(409, $response->status());
        self::assertStringContainsString('Telefonda', $response->body());
        self::assertStringContainsString('Telefonda', $this->icloud->objects['one.ics']['ics']);
    }

    public function testAddAndDeleteTouchOneEvent(): void
    {
        $this->icloud->put('keep.ics', FakeICloud::ics('UID:keep', 'SUMMARY:Kalsın', 'DTSTART;VALUE=DATE:20260621'));
        $this->connect();
        $calendar = (string) array_key_first($this->store->calendars(self::ME));
        $this->send('POST', '/calendar/save', ['id' => '0', 'title' => 'Toplantı', 'all_day' => '1', 'date' => '2026-06-20', 'end_date' => '2026-06-20', 'calendar' => $calendar]);
        self::assertCount(2, $this->icloud->objects);
        $event = $this->first('2026-06-20');
        $this->send('POST', '/calendar/delete', ['id' => (string) $event['id'], 'etag' => (string) $event['etag']]);
        self::assertSame(['keep.ics'], array_keys($this->icloud->objects));
        self::assertSame('Kalsın', $this->first('2026-06-21')['title']);
    }

    public function testBrokenOrEmptyAnswersDeleteNothing(): void
    {
        $this->icloud->put('one.ics', FakeICloud::ics('UID:one', 'SUMMARY:Dursun', 'DTSTART;VALUE=DATE:20260615'));
        $this->connect();
        $this->icloud->put('one.ics', FakeICloud::ics('UID:one', 'SUMMARY:Yeni hali', 'DTSTART;VALUE=DATE:20260615'));
        $sync = new CalendarSync(App::db());
        $empty = '<D:multistatus xmlns:D="DAV:"/>';
        foreach (['sync-collection' => [[500, ''], [0, ''], [207, $empty], [207, 'not xml']], 'calendar-multiget' => [[207, $empty], [503, '']]] as $needle => $answers) {
            foreach ($answers as $answer) {
                $this->icloud->fail = [$needle => $answer];
                try {
                    $sync->run(self::ME);
                    self::fail('A broken answer is an error');
                } catch (CalendarException) {
                }
                self::assertSame('Dursun', $this->first('2026-06-15')['title']);
            }
        }
        // Expired token, then an empty full read: the copy stays.
        $this->icloud->fail = ['<D:sync-token>1<' => [403, '<D:error xmlns:D="DAV:"><D:valid-sync-token/></D:error>'], '<D:sync-token></D:sync-token>' => [207, '<D:multistatus xmlns:D="DAV:"><D:sync-token>9</D:sync-token></D:multistatus>']];
        $sync->run(self::ME);
        self::assertSame('Dursun', $this->first('2026-06-15')['title']);
        // Only an event reported as deleted leaves.
        $this->icloud->fail = [];
        App::db()->execute('UPDATE ' . App::db()->table('calendars') . " SET sync_token = '1'");
        $this->icloud->remove('one.ics');
        $sync->run(self::ME);
        self::assertSame([], $this->store->days(self::ME, '2026-06-15', '2026-06-15'));
    }

    public function testARefusedPasswordAsksToReconnectAndDisconnectRemovesOnlyTheCopy(): void
    {
        $this->icloud->put('one.ics', FakeICloud::ics('UID:one', 'SUMMARY:x', 'DTSTART;VALUE=DATE:20260615'));
        $this->connect();
        $this->icloud->fail = ['REPORT' => [401, '']];
        $this->send('POST', '/settings/calendar/sync');
        self::assertTrue($this->store->icloud(self::ME)['needs_reconnect'] ?? false);
        self::assertStringContainsString('name="app_password"', $this->send('GET', '/settings/calendar')->body());

        $this->store->saveClient(self::ME, 'client-1234.apps.example.com', 'very-secret-value');
        $before = count($this->icloud->requests);
        $this->send('POST', '/settings/calendar/icloud/disconnect');
        self::assertNull($this->store->icloud(self::ME));
        self::assertNotNull($this->store->account(self::ME), 'Google stays');
        self::assertSame([], $this->store->calendars(self::ME));
        self::assertCount($before, $this->icloud->requests);
        self::assertArrayHasKey('one.ics', $this->icloud->objects);
    }

    public function testAnInvitationIsAddedOnceAndNobodyIsWrittenTo(): void
    {
        $this->connect();
        $ics = FakeICloud::ics('UID:invite-1@ornek.com', 'SUMMARY:Veli toplantısı', 'DTSTART:20260618T110000Z', 'ORGANIZER:mailto:okul@ornek.com', 'ATTENDEE:mailto:info@ornek.com');
        $raw = "From: okul@ornek.com\r\nSubject: Davet\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=b\r\n\r\n--b\r\nContent-Type: text/plain\r\n\r\nDavet\r\n--b\r\nContent-Type: text/calendar; name=davet.ics\r\nContent-Disposition: attachment; filename=davet.ics\r\n\r\n{$ics}--b--\r\n";
        $uid = $this->mail->addRaw('INBOX', $raw, true, false, self::NOW);
        $post = ['folder' => 'INBOX', 'uid' => (string) $uid, 'calendar' => (string) array_key_first($this->store->calendars(self::ME))];
        $this->send('POST', '/calendar/invite', $post);
        $this->send('POST', '/calendar/invite', $post);
        self::assertCount(1, $this->icloud->objects);
        $stored = array_values($this->icloud->objects)[0]['ics'];
        self::assertStringContainsString('UID:invite-1@ornek.com', $stored);
        self::assertStringNotContainsString('ATTENDEE', $stored);
        self::assertStringNotContainsString('ORGANIZER', $stored);
    }

    private function connect(): void
    {
        $this->send('POST', '/settings/calendar/icloud', ['apple_id' => 'kisi@example.com', 'app_password' => self::PASSWORD]);
    }

    /** @return array<string, mixed> */
    private function first(string $day): array
    {
        return $this->store->days(self::ME, $day, $day)[$day][0] ?? ['id' => 0, 'title' => '', 'etag' => '', 'calendar_id' => 0];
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
