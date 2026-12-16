<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Services\ImapMailStore;
use App\Services\MailStoreException;
use PHPUnit\Framework\TestCase;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;

/**
 * ImapMailStore against a real IMAP server (SPEC §13): Dovecot in CI, or the
 * test mailbox named by BKM_TEST_IMAP_HOST, _PORT, _USER, _PASS, _ENCRYPTION
 * (ssl|starttls) and _VERIFY (0|1). Works only inside its own temporary folder,
 * which it deletes afterwards.
 */
final class ImapMailStoreTest extends TestCase
{
    /** @var array{host: string, port: int, encryption: string, verify_tls: bool} */
    private array $server;
    private string $user;
    private string $pass;
    private ImapProtocol $seed;
    private Client $client; // webklex logs out when the Client is destroyed
    private string $folder;
    private string $delimiter;
    private ImapMailStore $store;

    protected function setUp(): void
    {
        $host = getenv('BKM_TEST_IMAP_HOST');
        if ($host === false || $host === '') {
            self::markTestSkipped('BKM_TEST_IMAP_HOST is not set.');
        }
        $this->server = [
            'host' => $host,
            'port' => (int) (getenv('BKM_TEST_IMAP_PORT') ?: 993),
            'encryption' => getenv('BKM_TEST_IMAP_ENCRYPTION') ?: 'ssl',
            'verify_tls' => getenv('BKM_TEST_IMAP_VERIFY') !== '0',
        ];
        $this->user = (string) getenv('BKM_TEST_IMAP_USER');
        $this->pass = (string) getenv('BKM_TEST_IMAP_PASS');

        $client = (new ClientManager())->make([
            'host' => $this->server['host'], 'port' => $this->server['port'],
            'encryption' => $this->server['encryption'], 'validate_cert' => $this->server['verify_tls'],
            'username' => $this->user, 'password' => $this->pass, 'protocol' => 'imap', 'timeout' => 15,
        ]);
        $client->connect();
        $this->client = $client;
        $connection = $client->getConnection();
        self::assertInstanceOf(ImapProtocol::class, $connection);
        $this->seed = $connection;

        $list = $this->seed->folders('', '*')->validatedData();
        $this->delimiter = (string) ($list['INBOX']['delimiter'] ?? '.');
        $name = 'BKmailTest' . bin2hex(random_bytes(4));
        $this->folder = $name;
        if (!$this->seed->createFolder($name)->boolean()) {
            $this->folder = 'INBOX' . $this->delimiter . $name; // servers that keep folders under INBOX
            self::assertTrue($this->seed->createFolder($this->folder)->boolean(), 'test folder could not be created');
        }
        $this->store = new ImapMailStore($this->server, $this->user, $this->pass);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $this->store->close();
        }
        if (isset($this->seed, $this->folder)) {
            $list = $this->seed->folders('', '*')->validatedData();
            $children = array_filter(array_keys($list), fn (string $f): bool => str_starts_with($f, $this->folder . $this->delimiter));
            foreach ($children as $child) {
                $this->seed->deleteFolder($child);
            }
            $this->seed->deleteFolder($this->folder);
            $this->client->disconnect();
        }
    }

    private function append(string $folder, string $raw, bool $seen = false, ?int $time = null): void
    {
        $date = date('d-M-Y H:i:s O', $time ?? time());
        $ok = $this->seed->appendMessage($folder, str_replace("\n", "\r\n", $raw), $seen ? ['\\Seen'] : [], $date)->boolean();
        self::assertTrue($ok, 'APPEND failed');
    }

    private static function mail(string $from, string $subject, string $body, string $type = 'text/plain; charset=utf-8', string $extra = ''): string
    {
        return "From: {$from}\nTo: test@ornek.com\nSubject: {$subject}\nDate: Fri, 12 Jun 2026 12:00:00 +0000\n"
            . "MIME-Version: 1.0\nContent-Type: {$type}\n{$extra}\n{$body}\n";
    }

    public function testListsDecodedSummariesWithoutMarkingThemRead(): void
    {
        $this->append($this->folder, self::mail('Ayşe <ayse@ornek.com>', 'eski', 'eski mail'), true, time() - 7200);
        $this->append($this->folder, self::mail(
            '=?UTF-8?B?' . base64_encode('Ayşe Yılmaz') . '?= <ayse@ornek.com>',
            '=?UTF-8?B?' . base64_encode('Arduino kursu kaydı') . '?=',
            "Merhaba Hocam,\n=C3=A7ocu=C4=9Fum i=C3=A7in kay=C4=B1t.",
            'text/plain; charset=utf-8',
            "Content-Transfer-Encoding: quoted-printable\n"
        ), false, time() - 60);
        $this->append($this->folder, self::mail(
            'okul@ornek.com',
            'Ekli teklif',
            "--b1\nContent-Type: text/plain; charset=ISO-8859-9\nContent-Transfer-Encoding: quoted-printable\n\nAt=F6lye teklifi ektedir.\n--b1\nContent-Type: application/pdf\nContent-Disposition: attachment; filename=a.pdf\nContent-Transfer-Encoding: base64\n\nJVBERi0xLjQK\n--b1--",
            'multipart/mixed; boundary="b1"'
        ));

        $page = $this->store->messages($this->folder, 1, 50);
        self::assertSame(3, $page->total);
        [$newest, $second, $oldest] = $page->messages;
        self::assertSame('Ekli teklif', $newest->subject);
        self::assertSame('Atölye teklifi ektedir.', $newest->preview);
        self::assertTrue($newest->attachment);
        self::assertSame('Ayşe Yılmaz', $second->fromName);
        self::assertSame('ayse@ornek.com', $second->fromEmail);
        self::assertSame('Arduino kursu kaydı', $second->subject);
        self::assertSame('Merhaba Hocam, çocuğum için kayıt.', $second->preview);
        self::assertFalse($second->seen);
        self::assertTrue($oldest->seen);
        self::assertSame('Ayşe', $oldest->fromName, 'Raw UTF-8 header');
        self::assertGreaterThan($oldest->date, $second->date);

        self::assertSame(['unread' => 2, 'total' => 3], array_slice($this->store->status($this->folder), 0, 2));
        $again = $this->store->messages($this->folder, 1, 50);
        self::assertFalse($again->messages[1]->seen, 'Listing must not set \\Seen');
        self::assertCount(2, $this->store->messages($this->folder, 1, 50, 'unread')->messages);
    }

    public function testRawSourceIsReadWithoutMarkingItRead(): void
    {
        $this->append($this->folder, self::mail(
            '=?UTF-8?B?' . base64_encode('Ayşe Yılmaz') . '?= <ayse@ornek.com>',
            'Kayit formu',
            "--b1\nContent-Type: text/html; charset=ISO-8859-9\nContent-Transfer-Encoding: quoted-printable\n\n<p>=DE=FDk at=F6lye</p>\n--b1\nContent-Type: application/pdf; name=\"a.pdf\"\nContent-Disposition: attachment; filename*=UTF-8''Kay%C4%B1t.pdf\nContent-Transfer-Encoding: base64\n\nJVBERi0xLjQK\n--b1--",
            'multipart/mixed; boundary="b1"'
        ));
        $uid = $this->store->messages($this->folder, 1, 50)->messages[0]->uid;

        $data = $this->store->raw($this->folder, $uid);
        self::assertNotNull($data);
        self::assertFalse($data['seen']);
        self::assertGreaterThan(0, $data['date']);
        $message = \App\Models\Message::fromRaw($uid, $data['raw'], $data['seen'], $data['flagged'], $data['date']);
        self::assertSame('Ayşe Yılmaz', $message->from['name']);
        self::assertSame('<p>Şık atölye</p>', trim((string) $message->html));
        self::assertSame('Kayıt.pdf', $message->attachments[0]->name);
        self::assertSame("%PDF-1.4\n", $message->part($message->attachments[0]->part)?->bytes());
        self::assertSame(1, $this->store->status($this->folder)['unread'], 'BODY.PEEK leaves it unread');
        self::assertNull($this->store->raw($this->folder, $uid + 1000));
    }

    public function testFlagsMovesAndDeletes(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->append($this->folder, self::mail('a@ornek.com', 'Konu ' . $i, 'govde ' . $i));
        }
        $uids = array_map(static fn ($m): int => $m->uid, $this->store->messages($this->folder, 1, 50)->messages);
        self::assertCount(4, $uids);

        $this->store->setFlag($this->folder, [$uids[0], $uids[1]], 'seen', true);
        $this->store->setFlag($this->folder, [$uids[2]], 'flagged', true);
        self::assertSame(2, $this->store->status($this->folder)['unread']);
        $starred = $this->store->messages($this->folder, 1, 50, 'flagged')->messages;
        self::assertSame([$uids[2]], array_map(static fn ($m): int => $m->uid, $starred));
        $this->store->setFlag($this->folder, [$uids[0]], 'seen', false);
        self::assertSame(3, $this->store->markAllSeen($this->folder));
        self::assertSame(0, $this->store->status($this->folder)['unread']);

        $target = $this->folder . $this->delimiter . mb_convert_encoding('Gönderilmiş', 'UTF7-IMAP', 'UTF-8');
        self::assertTrue($this->seed->createFolder($target)->boolean());
        $this->store->close(); // fresh LIST below
        $found = array_values(array_filter($this->store->folders(), static fn ($f): bool => $f->path === $target));
        self::assertCount(1, $found);
        self::assertSame('Gönderilmiş', $found[0]->name);
        self::assertGreaterThanOrEqual(1, $found[0]->depth);
        self::assertSame('inbox', $this->store->folders()[0]->role);

        $this->store->move($this->folder, [$uids[0], $uids[1]], $target);
        self::assertSame(2, $this->store->status($this->folder)['total']);
        self::assertSame(2, $this->store->status($target)['total']);

        $this->store->expunge($this->folder, [$uids[2]]);
        $left = $this->store->messages($this->folder, 1, 50);
        self::assertSame(1, $left->total);
        self::assertSame($uids[3], $left->messages[0]->uid);
    }

    public function testAppendStoresACopyWithTheSeenFlag(): void
    {
        $this->store->append($this->folder, self::mail('test@ornek.com', 'Giden kopya', 'govde'));
        $this->store->append($this->folder, self::mail('test@ornek.com', 'Okunmadi', 'govde'), false);

        $page = $this->store->messages($this->folder, 1, 50);
        self::assertSame(2, $page->total);
        $bySubject = [];
        foreach ($page->messages as $message) {
            $bySubject[$message->subject] = $message->seen;
        }
        self::assertTrue($bySubject['Giden kopya']);
        self::assertFalse($bySubject['Okunmadi']);
    }

    public function testRecipientsAreReadNewestFirstWithoutDuplicates(): void
    {
        self::assertSame([], $this->store->recipients($this->folder, 200));
        $head = static fn (string $to, string $cc): string => "From: test@ornek.com\nTo: {$to}\nCc: {$cc}\nSubject: x\n\ngovde\n";
        $this->append($this->folder, $head('en-eski@ornek.com', 'en-eski@ornek.com'));
        $this->append($this->folder, $head('=?UTF-8?B?' . base64_encode('Ayşe Yılmaz') . '?= <ayse@ornek.com>', 'ece@ornek.com'));
        $this->append($this->folder, $head('can@ornek.com', 'ayse@ornek.com'));

        $this->store->close(); // a fresh SELECT sees what the seeding connection appended
        $emails = array_column($this->store->recipients($this->folder, 2), 'email');
        self::assertSame(['can@ornek.com', 'ayse@ornek.com', 'ece@ornek.com'], $emails);
        self::assertContains('en-eski@ornek.com', array_column($this->store->recipients($this->folder, 200), 'email'));
    }

    public function testDraftVersionsAreFoundByHeaderAndReplaced(): void
    {
        $key = \App\Services\Draft::newKey();
        $form = ['to' => 'ayse@ornek.com', 'cc' => '', 'bcc' => '', 'subject' => 'Taslak', 'quote' => true, 'forward_parts' => []];
        $context = ['mode' => 'new', 'folder' => '', 'uid' => 0];
        $this->store->append($this->folder, \App\Services\Draft::build($key, 'info@ornek.com', $form, $context, '<p>bir</p>', 'bir', [], time()), true, true);
        $first = $this->store->findByHeader($this->folder, \App\Services\Draft::KEY_HEADER, $key);
        self::assertCount(1, $first);
        self::assertSame([], $this->store->findByHeader($this->folder, \App\Services\Draft::KEY_HEADER, \App\Services\Draft::newKey()));

        $this->store->append($this->folder, \App\Services\Draft::build($key, 'info@ornek.com', $form, $context, '<p>iki</p>', 'iki', [], time()), true, true);
        self::assertCount(2, $this->store->findByHeader($this->folder, \App\Services\Draft::KEY_HEADER, $key));
        $this->store->expunge($this->folder, $first);
        $left = $this->store->findByHeader($this->folder, \App\Services\Draft::KEY_HEADER, $key);
        self::assertCount(1, $left);
        $raw = $this->store->raw($this->folder, $left[0]);
        self::assertNotNull($raw);
        self::assertStringContainsString(base64_encode('<p>iki</p>'), $raw['raw']);
    }

    public function testSearchBySenderSubjectBodyDateAndAttachment(): void
    {
        $old = strtotime('2026-01-10 12:00 UTC');
        $new = strtotime('2026-06-10 12:00 UTC');
        $this->append($this->folder, self::mail('Ayse <ayse@ornek.com>', '=?UTF-8?B?' . base64_encode('Toplantı notları') . '?=', 'Robot kolu hazır'), false, $old);
        $this->append($this->folder, self::mail('Can <can@ornek.com>', 'Fatura', "--x\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nEkte çizelge var\r\n--x--", 'multipart/mixed; boundary=x'), false, $new);
        $this->store->close();

        $subjects = fn (\App\Models\SearchQuery $q): array => array_map(
            static fn ($m): string => $m->subject,
            $this->store->search($this->folder, $q, 1, 50)->messages
        );
        $utc = new \DateTimeZone('UTC');
        self::assertSame(['Toplantı notları'], $subjects(new \App\Models\SearchQuery(text: 'Toplantı')));
        self::assertSame(['Toplantı notları'], $subjects(new \App\Models\SearchQuery(text: 'ayse@')));
        self::assertSame(['Fatura'], $subjects(new \App\Models\SearchQuery(body: 'çizelge')));
        self::assertSame(['Fatura'], $subjects(new \App\Models\SearchQuery(from: 'can@', subject: 'Fatura')));
        self::assertSame([], $subjects(new \App\Models\SearchQuery(from: 'can@', subject: 'Toplantı')));
        self::assertSame(['Fatura'], $subjects(new \App\Models\SearchQuery(since: new \DateTimeImmutable('2026-06-10', $utc))));
        self::assertSame(['Toplantı notları'], $subjects(new \App\Models\SearchQuery(until: new \DateTimeImmutable('2026-01-10', $utc))));
        self::assertSame(['Fatura'], $subjects(new \App\Models\SearchQuery(attachment: true)));
        self::assertSame([], $subjects(new \App\Models\SearchQuery(text: '" ALL')));
        self::assertSame(2, $this->store->status($this->folder)['unread']);
    }

    public function testHundredsOfMessagesListQuickly(): void
    {
        for ($i = 1; $i <= 300; $i++) {
            $body = str_repeat("Satir {$i} icin biraz metin.\n", 200); // larger than the preview window
            $this->append($this->folder, self::mail('g' . $i . '@ornek.com', 'Mail ' . $i, $body), $i % 3 === 0);
        }
        $store = new ImapMailStore($this->server, $this->user, $this->pass);
        $start = microtime(true);
        $page = $store->messages($this->folder, 1, 50);
        $status = $store->status($this->folder);
        $elapsed = microtime(true) - $start;
        $store->close();

        self::assertSame(300, $page->total);
        self::assertCount(50, $page->messages);
        self::assertSame('Mail 300', $page->messages[0]->subject);
        self::assertTrue($page->hasMore());
        self::assertSame(200, $status['unread']);
        self::assertLessThanOrEqual(\App\Services\MessagePreview::LENGTH, mb_strlen($page->messages[0]->preview));
        self::assertLessThan(1.5, $elapsed, 'SPEC §13: first 50 messages in under 1.5 s');

        $last = (new ImapMailStore($this->server, $this->user, $this->pass))->messages($this->folder, 6, 50);
        self::assertSame('Mail 1', $last->messages[49]->subject);
        self::assertFalse($last->hasMore());
    }

    public function testWrongPasswordAndMissingFolderAreReported(): void
    {
        $wrong = new ImapMailStore($this->server, $this->user, $this->pass . 'x');
        try {
            $wrong->status('INBOX');
            if ($this->pass !== '' && getenv('BKM_TEST_IMAP_ANY_PASSWORD') !== '1') {
                self::fail('A wrong password must not open the mailbox');
            }
        } catch (MailStoreException $e) {
            self::assertSame(MailStoreException::AUTH, $e->kind);
        }

        try {
            $this->store->messages('NoSuchFolder' . bin2hex(random_bytes(3)), 1, 50);
            self::fail('Missing folder');
        } catch (MailStoreException $e) {
            self::assertSame(MailStoreException::FOLDER, $e->kind);
        }

        $unreachable = new ImapMailStore(['host' => '127.0.0.1', 'port' => 1, 'encryption' => 'ssl', 'verify_tls' => true], 'a@ornek.com', 'x');
        try {
            $unreachable->folders();
            self::fail('Unreachable server');
        } catch (MailStoreException $e) {
            self::assertSame(MailStoreException::CONNECT, $e->kind);
        }
    }
}
