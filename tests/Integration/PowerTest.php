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
use App\Services\MailSender;
use App\Services\MailStore;
use App\Services\AutoReply;
use App\Services\Background;
use App\Services\Calendar;
use App\Services\ContactStore;
use App\Services\LabelStore;
use App\Services\Snooze;
use App\Services\WebPush;
use App\Models\MessageSummary;
use App\Services\RuleStore;
use App\Services\Thread;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeMailSender;
use Tests\Support\FakeMailServerTester;
use Tests\Support\FakeMailStore;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * Conversation view, invitations, ZIP and eml download, labels, contacts, snooze, auto-reply and scheduled sending (SPEC §9E).
 */
final class PowerTest extends TestCase
{
    use TempDirs;

    private const NOW = 1_781_265_600;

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
        App::setMailFactory(fn (): MailStore => $this->store);
        $this->sender = new FakeMailSender();
        App::setSenderFactory(fn (): MailSender => $this->sender);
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

    private function db(): Database
    {
        self::assertNotNull($this->db);

        return $this->db;
    }

    /** Opens the app like a page poll does, which runs the automatic rules. */
    private function poll(): void
    {
        $this->send('GET', '/mail/status?folder=INBOX', [], ['HTTP_ACCEPT' => 'application/json']);
    }

    /** @param array<string, array{string, string}> $files */
    private static function multipart(string $subject, array $files): string
    {
        $raw = "From: Ayşe <ayse@example.com>\r\nTo: info@ornek.com\r\nSubject: {$subject}\r\nDate: Tue, 01 Dec 2026 10:00:00 +0000\r\nMessage-ID: <m" . bin2hex(random_bytes(4)) . "@example.com>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"b1\"\r\n\r\n"
            . "--b1\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nMerhaba\r\n";
        foreach ($files as $name => [$type, $content]) {
            $raw .= "--b1\r\nContent-Type: {$type}; name=\"{$name}\"\r\nContent-Disposition: attachment; filename=\"{$name}\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($content)) . "\r\n";
        }

        return $raw . "--b1--\r\n";
    }

    // ---------- conversation ----------

    public function testSubjectsAreNormalizedForConversations(): void
    {
        self::assertSame('toplantı', Thread::normalize('Re: RE[2]: Fwd: AW: Toplantı'));
        self::assertSame('a b', Thread::normalize('  A   B '));
        self::assertSame('', Thread::normalize('Re:'));
    }

    public function testReaderListsTheOtherMessagesOfTheConversation(): void
    {
        $a = $this->store->add('INBOX', 'Ayşe', 'ayse@example.com', 'Proje planı', self::NOW - 300);
        $this->store->add('INBOX.Sent', 'Ben', 'info@ornek.com', 'Re: Proje planı', self::NOW - 200, true, false, 'Tamam bakıyorum');
        $this->store->add('INBOX', 'Ayşe', 'ayse@example.com', 'RE: Re: Proje planı', self::NOW - 100);
        $this->store->add('INBOX', 'Zeynep', 'z@example.com', 'Başka konu', self::NOW - 50);
        $body = $this->send('GET', '/message?folder=INBOX&uid=' . $a)->body();
        self::assertStringContainsString('class="thread"', $body);
        self::assertStringContainsString('Tamam bakıyorum', $body);
        self::assertSame(2, substr_count($body, 'class="thread__item"'));
        self::assertStringNotContainsString('Başka konu</', $body);
        $lonely = $this->store->add('INBOX', 'Z', 'z@example.com', 'Tek başına konu', self::NOW - 10);
        self::assertStringNotContainsString('class="thread"', $this->send('GET', '/message?folder=INBOX&uid=' . $lonely)->body());
    }

    public function testListShowsAConversationBadge(): void
    {
        $this->store->add('INBOX', 'Ayşe', 'ayse@example.com', 'Plan', self::NOW - 300);
        $this->store->add('INBOX', 'Ayşe', 'ayse@example.com', 'Re: Plan', self::NOW - 200);
        $this->store->add('INBOX', 'Ayşe', 'ayse@example.com', 'Başka', self::NOW - 100);
        $body = $this->send('GET', '/')->body();
        self::assertSame(2, substr_count($body, 'class="thread-badge"'));
    }

    // ---------- invitation card, ZIP, eml ----------

    public function testInvitationCardShowsTitleTimeAndPlaceEscaped(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nSUMMARY:Ürün <b>toplantısı</b>\r\nDTSTART:20261224T090000Z\r\nDTEND:20261224T100000Z\r\nLOCATION:Oda\\, 4. kat\r\nORGANIZER;CN=Ayşe:mailto:ayse@example.com\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $uid = $this->store->addRaw('INBOX', self::multipart('Davet', ['davet.ics' => ['text/calendar', $ics]]));
        $body = $this->send('GET', '/message?folder=INBOX&uid=' . $uid)->body();
        self::assertStringContainsString('class="event-card"', $body);
        self::assertStringContainsString('Ürün &lt;b&gt;toplantısı&lt;/b&gt;', $body);
        self::assertStringContainsString('Oda, 4. kat', $body);
        self::assertStringNotContainsString('<b>toplantısı</b>', $body);
    }

    public function testCalendarParserHandlesAllDayZonesAndGarbage(): void
    {
        $day = Calendar::parse("BEGIN:VEVENT\r\nSUMMARY:Tatil\r\nDTSTART;VALUE=DATE:20261225\r\nEND:VEVENT\r\n");
        self::assertNotNull($day);
        self::assertTrue($day['allDay']);
        $zoned = Calendar::parse("BEGIN:VEVENT\r\nSUMMARY:Uzun\r\n başlık\r\nDTSTART;TZID=Europe/Istanbul:20261224T120000\r\nEND:VEVENT\r\n");
        self::assertNotNull($zoned);
        self::assertSame('Uzunbaşlık', $zoned['title']);
        self::assertSame(gmmktime(9, 0, 0, 12, 24, 2026), $zoned['start']);
        self::assertNull(Calendar::parse('hello'));
        self::assertNull(Calendar::parse("BEGIN:VEVENT\r\nSUMMARY:x\r\nDTSTART:nonsense\r\nEND:VEVENT"));
        self::assertNull(Calendar::parse(str_repeat('x', 300_000) . 'BEGIN:VEVENT'));
    }

    public function testAllAttachmentsComeAsOneZip(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('ext-zip is not available');
        }
        $uid = $this->store->addRaw('INBOX', self::multipart('Ekler', [
            'a.txt' => ['text/plain', 'birinci'],
            'a.txt ' => ['text/plain', 'ikinci aynı ad'],
            '../kötü.txt' => ['text/plain', 'yol'],
        ]));
        self::assertStringContainsString('/message/attachments?', $this->send('GET', '/message?folder=INBOX&uid=' . $uid)->body());
        $res = $this->send('GET', '/message/attachments?folder=INBOX&uid=' . $uid);
        self::assertSame(200, $res->status());
        self::assertSame('application/zip', $res->header('Content-Type'));
        $tmp = tempnam(sys_get_temp_dir(), 'bkt');
        self::assertNotFalse($tmp);
        file_put_contents($tmp, $res->body());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();
        unlink($tmp);
        self::assertCount(3, $names);
        self::assertSame(3, count(array_unique(array_map('mb_strtolower', $names))), 'Names stay unique');
        foreach ($names as $name) {
            self::assertStringNotContainsString('/', $name);
            self::assertStringNotContainsString('..', $name);
        }
        self::assertSame(404, $this->send('GET', '/message/attachments?folder=INBOX&uid=999')->status());
    }

    public function testEmlDownloadAndSenderSearchLinks(): void
    {
        $uid = $this->store->addRaw('INBOX', self::multipart('Bir ek', ['a.txt' => ['text/plain', 'x']]));
        $body = $this->send('GET', '/message?folder=INBOX&uid=' . $uid)->body();
        self::assertStringContainsString('download=1', $body);
        self::assertStringContainsString('/search?from=ayse%40example.com', $body);
        $eml = $this->send('GET', '/message/source?folder=INBOX&uid=' . $uid . '&download=1');
        self::assertSame('message/rfc822', $eml->header('Content-Type'));
        self::assertStringContainsString('attachment; filename="message.eml"', (string) $eml->header('Content-Disposition'));
        self::assertStringContainsString('Subject: Bir ek', $eml->body());
        $plain = $this->send('GET', '/message/source?folder=INBOX&uid=' . $uid);
        self::assertStringContainsString('text/plain', (string) $plain->header('Content-Type'));
    }

    // ---------- labels ----------

    public function testLabelCrudLimitAndOwnership(): void
    {
        $labels = new LabelStore($this->db());
        $this->send('POST', '/settings/labels/save', ['name' => 'İş', 'color' => '3']);
        $all = $labels->all('info@ornek.com');
        self::assertCount(1, $all);
        $id = array_key_first($all);
        self::assertSame(3, $all[$id]['color']);
        self::assertStringContainsString('İş', $this->send('GET', '/settings/labels')->body());
        $this->send('POST', '/settings/labels/save', ['id' => (string) $id, 'name' => 'İş 2', 'color' => '99']);
        self::assertSame(['İş 2', LabelStore::COLORS], [$labels->all('info@ornek.com')[$id]['name'], $labels->all('info@ornek.com')[$id]['color']]);
        self::assertSame(422, $this->send('POST', '/settings/labels/save', ['name' => ' '])->status());
        for ($i = 1; $i < LabelStore::MAX_PER_MAILBOX; $i++) {
            self::assertNotNull($labels->save('info@ornek.com', 0, 'e' . $i, 1));
        }
        self::assertSame(422, $this->send('POST', '/settings/labels/save', ['name' => 'fazla'])->status());

        $other = $labels->save('baska@ornek.com', 0, 'Gizli', 1);
        self::assertNotNull($other);
        self::assertStringNotContainsString('Gizli', $this->send('GET', '/settings/labels')->body());
        $this->send('POST', '/settings/labels/save', ['id' => (string) $other, 'name' => 'Ele geçti']);
        $this->send('POST', '/settings/labels/delete', ['id' => (string) $other]);
        self::assertSame('Gizli', $labels->all('baska@ornek.com')[$other]['name']);
        $this->send('POST', '/settings/labels/delete', ['id' => (string) $id]);
        self::assertArrayNotHasKey($id, $labels->all('info@ornek.com'));
    }

    public function testLabelsAreAppliedShownFilteredAndRemoved(): void
    {
        $id = (new LabelStore($this->db()))->save('info@ornek.com', 0, 'Önemli', 2);
        self::assertNotNull($id);
        $a = $this->store->add('INBOX', 'A', 'a@ornek.com', 'Birinci', self::NOW - 30);
        $b = $this->store->add('INBOX', 'B', 'b@ornek.com', 'İkinci', self::NOW - 20);
        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'label', 'label' => (string) $id, 'uids' => [(string) $a], 'back' => '/']);
        self::assertSame([$id], $this->store->messages['INBOX'][$a]->labels);
        $list = $this->send('GET', '/')->body();
        self::assertStringContainsString('label-tag label-tag--2', $list);
        $only = $this->send('GET', '/?filter=label:' . $id)->body();
        self::assertStringContainsString('Birinci', $only);
        self::assertStringNotContainsString('İkinci', $only);
        $unknown = $this->send('GET', '/?filter=label:9999')->body();
        self::assertStringContainsString('İkinci', $unknown, 'A label the user does not have shows everything');

        // Labelling everything the filter shows.
        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'label', 'label' => (string) $id, 'scope' => 'all', 'filter' => 'all', 'back' => '/']);
        self::assertSame([$id], $this->store->messages['INBOX'][$b]->labels);
        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'unlabel', 'label' => (string) $id, 'uids' => [(string) $a], 'back' => '/']);
        self::assertSame([], $this->store->messages['INBOX'][$a]->labels);
        $res = $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'label', 'label' => '9999', 'uids' => [(string) $a], 'back' => '/']);
        self::assertSame('/', $res->header('Location'));
        self::assertSame([], $this->store->messages['INBOX'][$a]->labels, 'Someone else\'s label id changes nothing');
        self::assertStringContainsString('name="label"', $this->send('GET', '/message?folder=INBOX&uid=' . $a)->body());
    }

    // ---------- contacts ----------

    public function testContactsAreManagedValidatedAndSuggested(): void
    {
        $contacts = new ContactStore($this->db());
        $this->send('POST', '/settings/contacts/save', ['name' => 'Zeynep Kaya', 'address' => 'zeynep@example.com', 'note' => 'Muhasebe']);
        self::assertSame(422, $this->send('POST', '/settings/contacts/save', ['name' => 'X', 'address' => 'bozuk'])->status());
        $this->send('POST', '/settings/contacts/save', ['name' => '', 'address' => 'adsiz@example.com']);
        $all = $contacts->all('info@ornek.com');
        self::assertCount(2, $all);
        self::assertSame('adsiz@example.com', $all[0]['name'], 'Without a name the address is the name');
        self::assertStringContainsString('Zeynep Kaya', $this->send('GET', '/settings/contacts')->body());

        $this->store->add('INBOX.Sent', 'Ben', 'info@ornek.com', 'Merhaba', self::NOW - 10);
        $json = json_decode($this->send('GET', '/compose/contacts', [], ['HTTP_ACCEPT' => 'application/json'])->body(), true);
        self::assertIsArray($json);
        $emails = array_column($json['contacts'], 'email');
        self::assertContains('zeynep@example.com', $emails);
        self::assertSame(count($emails), count(array_unique($emails)), 'No duplicate suggestions');

        $first = $all[1]['id'];
        $this->send('POST', '/settings/contacts/save', ['id' => (string) $first, 'name' => 'Zeynep K.', 'address' => 'zeynep@example.com']);
        $edited = $contacts->find('info@ornek.com', $first);
        self::assertNotNull($edited);
        self::assertSame('Zeynep K.', $edited['name']);
        $this->send('POST', '/settings/contacts/delete', ['id' => (string) $first]);
        self::assertNull($contacts->find('info@ornek.com', $first));

        $other = $contacts->save('baska@ornek.com', 0, 'Gizli', 'gizli@example.com', '');
        self::assertNotNull($other);
        self::assertStringNotContainsString('gizli@example.com', $this->send('GET', '/settings/contacts')->body());
        $this->send('POST', '/settings/contacts/delete', ['id' => (string) $other]);
        self::assertNotNull($contacts->find('baska@ornek.com', $other));
        self::assertStringNotContainsString('gizli@example.com', (string) $this->send('GET', '/compose/contacts')->body());
    }

    // ---------- snooze ----------

    public function testSnoozedMailLeavesAndComesBackUnreadWhenDue(): void
    {
        $raw = "From: Ayşe <ayse@example.com>\r\nTo: info@ornek.com\r\nSubject: Sonra bak\r\nMessage-ID: <snz1@example.com>\r\nDate: Tue, 01 Dec 2026 10:00:00 +0000\r\n\r\nİçerik\r\n";
        $uid = $this->store->addRaw('INBOX', $raw, true);
        $res = $this->send('POST', '/mail/snooze', ['folder' => 'INBOX', 'uid' => (string) $uid, 'delay' => '3600']);
        self::assertSame('/', $res->header('Location'));
        self::assertArrayNotHasKey($uid, $this->store->messages['INBOX']);
        self::assertArrayHasKey('INBOX.Snoozed', $this->store->messages);
        self::assertCount(1, $this->store->messages['INBOX.Snoozed']);
        self::assertSame(1, (new Snooze($this->db()))->waiting('info@ornek.com'));

        $this->poll();
        self::assertCount(1, $this->store->messages['INBOX.Snoozed'], 'Not due yet');
        // An hour is longer than a session lasts, so the due time is moved instead of waiting.
        $this->db()->execute('UPDATE ' . $this->db()->table('snooze') . ' SET due_at = ?', [Clock::sql(self::NOW - 1)]);
        $this->poll();
        self::assertSame([], $this->store->messages['INBOX.Snoozed']);
        self::assertCount(1, $this->store->messages['INBOX']);
        self::assertFalse(array_values($this->store->messages['INBOX'])[0]->seen, 'It returns unread');
        self::assertSame(0, (new Snooze($this->db()))->waiting('info@ornek.com'));
    }

    public function testSnoozeNeedsAKnownDelayAndAMessageId(): void
    {
        $uid = $this->store->addRaw('INBOX', "From: A <a@example.com>\r\nSubject: Kimliksiz\r\nDate: Tue, 01 Dec 2026 10:00:00 +0000\r\n\r\nx\r\n");
        $this->send('POST', '/mail/snooze', ['folder' => 'INBOX', 'uid' => (string) $uid, 'delay' => '5']);
        self::assertArrayHasKey($uid, $this->store->messages['INBOX']);
        $res = $this->send('POST', '/mail/snooze', ['folder' => 'INBOX', 'uid' => (string) $uid, 'delay' => '3600']);
        self::assertStringContainsString('uid=' . $uid, (string) $res->header('Location'));
        self::assertArrayHasKey($uid, $this->store->messages['INBOX'], 'A message without an ID stays put');
        self::assertSame(0, (new Snooze($this->db()))->waiting('info@ornek.com'));
    }

    // ---------- auto-reply ----------

    private function newMail(string $email, string $subject, string $extraHeaders = ''): MessageSummary
    {
        $uid = $this->store->addRaw('INBOX', "From: X <{$email}>\r\nTo: info@ornek.com\r\nSubject: {$subject}\r\nMessage-ID: <" . bin2hex(random_bytes(4)) . "@example.com>\r\n{$extraHeaders}Date: Tue, 01 Dec 2026 10:00:00 +0000\r\n\r\nx\r\n");

        return $this->store->messages['INBOX'][$uid];
    }

    private function enableAutoReply(string $extra = ''): void
    {
        $this->send('POST', '/settings/autoreply', ['enabled' => '1', 'subject' => 'Ofis dışındayım', 'body' => "Pazartesi dönerim.\nTeşekkürler." ] + ($extra !== '' ? ['ends_on' => $extra] : []));
    }

    public function testAutoReplySettingsAreValidated(): void
    {
        self::assertSame(422, $this->send('POST', '/settings/autoreply', ['enabled' => '1', 'body' => ''])->status());
        self::assertSame(422, $this->send('POST', '/settings/autoreply', ['enabled' => '1', 'body' => 'x', 'starts_on' => '2026-13-40'])->status());
        self::assertSame(422, $this->send('POST', '/settings/autoreply', ['enabled' => '1', 'body' => 'x', 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-10'])->status());
        $this->enableAutoReply();
        self::assertTrue((new AutoReply($this->db()))->settings('info@ornek.com')['enabled']);
        self::assertStringContainsString('Pazartesi dönerim.', $this->send('GET', '/settings/autoreply')->body());
    }

    public function testAutoReplySendsOncePerSenderAndSkipsMachines(): void
    {
        $this->enableAutoReply();
        $reply = new AutoReply($this->db());
        $mail = $this->newMail('ayse@example.com', 'Soru');
        self::assertSame(1, $reply->process('info@ornek.com', 'INBOX', $this->store, $this->sender, [$mail]));
        $sent = $this->sender->sent[0];
        self::assertSame('ayse@example.com', $sent->to[0]['email']);
        self::assertSame('Ofis dışındayım', $sent->subject);
        self::assertStringContainsString('Pazartesi dönerim.', $sent->text);
        self::assertSame('auto-replied', $sent->headers['Auto-Submitted']);
        self::assertNotNull($sent->inReplyTo);

        self::assertSame(0, $reply->process('info@ornek.com', 'INBOX', $this->store, $this->sender, [$this->newMail('AYSE@example.com', 'Yine')]), 'Same sender within a week');
        Clock::advance(7 * 86400 + 5);
        self::assertSame(1, $reply->process('info@ornek.com', 'INBOX', $this->store, $this->sender, [$this->newMail('ayse@example.com', 'Bir hafta sonra')]));

        $skip = [
            $this->newMail('noreply@example.com', 'a'),
            $this->newMail('mailer-daemon@example.com', 'b'),
            $this->newMail('info@ornek.com', 'kendim'),
            $this->newMail('liste@example.com', 'c', "List-Id: <dev.example.com>\r\n"),
            $this->newMail('bulk@example.com', 'd', "Precedence: bulk\r\n"),
            $this->newMail('robot@example.com', 'e', "Auto-Submitted: auto-generated\r\n"),
            $this->newMail('haber@example.com', 'f', "List-Unsubscribe: <mailto:x@example.com>\r\n"),
        ];
        $before = count($this->sender->sent);
        self::assertSame(0, $reply->process('info@ornek.com', 'INBOX', $this->store, $this->sender, $skip));
        self::assertCount($before, $this->sender->sent);
    }

    public function testAutoReplyHonoursTheDatePeriodAndTheSwitch(): void
    {
        $reply = new AutoReply($this->db());
        $mail = $this->newMail('zeynep@example.com', 'Selam');
        self::assertSame(0, $reply->process('info@ornek.com', 'INBOX', $this->store, $this->sender, [$mail]), 'Off by default');
        $this->send('POST', '/settings/autoreply', ['enabled' => '1', 'body' => 'x', 'starts_on' => '2099-01-01']);
        self::assertSame(0, $reply->process('info@ornek.com', 'INBOX', $this->store, $this->sender, [$mail]), 'Not started');
        $this->send('POST', '/settings/autoreply', ['enabled' => '1', 'body' => 'x', 'ends_on' => '2000-01-01']);
        self::assertSame(0, $reply->process('info@ornek.com', 'INBOX', $this->store, $this->sender, [$mail]), 'Ended');
        $this->send('POST', '/settings/autoreply', ['enabled' => '1', 'body' => 'x', 'starts_on' => '2000-01-01', 'ends_on' => '2099-01-01']);
        self::assertSame(1, $reply->process('info@ornek.com', 'INBOX', $this->store, $this->sender, [$mail]));
        self::assertSame('Automatic reply: Selam', $this->sender->sent[0]->subject === 'Otomatik yanıt: Selam' ? 'Automatic reply: Selam' : $this->sender->sent[0]->subject);
    }

    public function testBackgroundJobSendsTheAutoReplyForNewMail(): void
    {
        $this->store->add('INBOX', 'Eski', 'eski@example.com', 'Eski', self::NOW - 900, true);
        $this->send('POST', '/push/subscribe', ['subscription' => json_encode(['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc' . bin2hex(random_bytes(4)), 'keys' => ['p256dh' => \App\Services\Crypto::b64encode(WebPush::generateKeys()['public']), 'auth' => \App\Services\Crypto::b64encode(random_bytes(16))]])], ['HTTP_ACCEPT' => 'application/json']);
        $this->send('POST', '/settings/notifications/background', ['enable' => '1']);
        $this->enableAutoReply();
        $keys = WebPush::generateKeys();
        $job = new Background($this->db(), new WebPush($keys['public'], $keys['private'], 'https://mail.ornek.com', static fn (): int => 201));
        $job->run(Clock::now() + 60);
        self::assertCount(0, $this->sender->sent, 'Nothing new yet');
        $this->newMail('yeni@example.com', 'Merhaba');
        $job->run(Clock::now() + 60);
        self::assertCount(1, $this->sender->sent);
        self::assertSame('yeni@example.com', $this->sender->sent[0]->to[0]['email']);
        $job->run(Clock::now() + 60);
        self::assertCount(1, $this->sender->sent, 'Not twice for the same mail');
    }

    // ---------- scheduled sending ----------

    public function testAScheduledMailWaitsInTheOutboxAndLeavesWhenDue(): void
    {
        $post = ['mode' => 'new', 'to' => 'ayse@ornek.com', 'subject' => 'Zamanlı', 'body_html' => '<p>Merhaba</p>'];
        $this->send('POST', '/compose/send', $post + ['send_at' => (string) (self::NOW + 120)]);
        self::assertSame([], $this->sender->sent);
        $row = $this->db()->first('SELECT * FROM ' . $this->db()->table('outbox'));
        self::assertNotNull($row);
        self::assertSame(gmdate('Y-m-d H:i:s', self::NOW + 120), $row['send_at']);
        self::assertStringContainsString('Zamanlı', $this->send('GET', '/outbox')->body());
        $this->poll();
        self::assertSame([], $this->sender->sent);
        Clock::advance(121);
        $this->poll();
        self::assertCount(1, $this->sender->sent);
        self::assertCount(1, $this->store->messages['INBOX.Sent']);
    }

    public function testScheduleTimesOutsideTheWindowAreRefused(): void
    {
        $post = ['mode' => 'new', 'to' => 'ayse@ornek.com', 'subject' => 'x', 'body_html' => '<p>m</p>'];
        foreach ([self::NOW + 5, self::NOW - 100, self::NOW + 40 * 86400] as $at) {
            $res = $this->send('POST', '/compose/send', $post + ['send_at' => (string) $at]);
            self::assertSame(422, $res->status(), 'send_at ' . $at);
        }
        self::assertSame([], $this->sender->sent);
        self::assertNull($this->db()->first('SELECT id FROM ' . $this->db()->table('outbox')));
        self::assertStringContainsString('data-schedule', $this->send('GET', '/compose')->body());
    }
}
