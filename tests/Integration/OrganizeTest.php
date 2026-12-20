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
use App\Services\RuleStore;
use App\Services\TemplateStore;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeMailSender;
use Tests\Support\FakeMailServerTester;
use Tests\Support\FakeMailStore;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * Archive, block sender, list filters and reply templates (SPEC §9D).
 */
final class OrganizeTest extends TestCase
{
    use TempDirs;

    private const NOW = 1_781_265_600;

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
        App::setSenderFactory(fn (): MailSender => new FakeMailSender());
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

    /** @param array<string, mixed> $extra */
    private function saveRule(string $name, string $field, string $op, string $value, array $extra = []): Response
    {
        return $this->send('POST', '/settings/rules/save', $extra + [
            'name' => $name, 'match' => 'all',
            'cond_field' => [$field], 'cond_op' => [$op], 'cond_value' => [$value],
        ]);
    }

    private function rules(): RuleStore
    {
        return new RuleStore($this->db());
    }

    private function templates(): TemplateStore
    {
        return new TemplateStore($this->db());
    }

    // ---------- archive ----------

    public function testArchiveCreatesTheFolderWhenMissingAndMovesTheMail(): void
    {
        $uid = $this->store->add('INBOX', 'Ayşe', 'ayse@ornek.com', 'Eski konu', self::NOW - 100);
        $res = $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'archive', 'uids' => [(string) $uid], 'back' => '/']);
        self::assertSame('/', $res->header('Location'));
        self::assertArrayNotHasKey($uid, $this->store->messages['INBOX']);
        self::assertArrayHasKey('INBOX.Archive', $this->store->messages);
        self::assertCount(1, $this->store->messages['INBOX.Archive']);
        // A second archive reuses the folder.
        $again = $this->store->add('INBOX', 'B', 'b@ornek.com', 'Başka', self::NOW - 90);
        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'archive', 'uids' => [(string) $again], 'back' => '/']);
        self::assertCount(2, $this->store->messages['INBOX.Archive']);
        self::assertSame(1, count(array_filter($this->store->folders(), static fn ($f): bool => $f->path === 'INBOX.Archive')));
    }

    public function testArchiveUsesAnExistingArchiveFolder(): void
    {
        $this->store = new FakeMailStore([
            new \App\Models\Folder('INBOX', 'INBOX', 'inbox'),
            new \App\Models\Folder('INBOX.Junk', 'Junk', 'junk'),
            new \App\Models\Folder('INBOX.Trash', 'Trash', 'trash'),
            new \App\Models\Folder('INBOX.Arsiv', 'Arşiv', 'archive'),
        ]);
        $uid = $this->store->add('INBOX', 'A', 'a@ornek.com', 'x', self::NOW - 5);
        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'archive', 'uids' => [(string) $uid], 'back' => '/']);
        self::assertCount(1, $this->store->messages['INBOX.Arsiv']);
        self::assertArrayNotHasKey('INBOX.Archive', $this->store->messages);
    }

    public function testArchiveButtonsAppearInTheListAndTheReader(): void
    {
        $uid = $this->store->add('INBOX', 'Ayşe', 'ayse@ornek.com', 'Konu', self::NOW - 100);
        self::assertStringContainsString('value="archive"', $this->send('GET', '/?select=1')->body());
        self::assertStringContainsString('value="archive"', $this->send('GET', '/message?folder=INBOX&uid=' . $uid)->body());
    }

    // ---------- block sender ----------

    public function testBlockingASenderAddsAFirstRuleAndMovesTheMessage(): void
    {
        $this->saveRule('Eski kural', 'subject', 'contains', 'x', ['act_read' => '1']);
        $uid = $this->store->addRaw('INBOX', "From: Reklam <reklam@example.com>\r\nTo: info@ornek.com\r\nSubject: Fırsat\r\nDate: Tue, 01 Dec 2026 10:00:00 +0000\r\n\r\nSat\r\n");
        $res = $this->send('POST', '/mail/block', ['folder' => 'INBOX', 'uid' => (string) $uid]);
        self::assertSame('/', $res->header('Location'));
        self::assertArrayNotHasKey($uid, $this->store->messages['INBOX']);
        self::assertCount(1, $this->store->messages['INBOX.Junk']);
        $rules = $this->rules()->all('info@ornek.com');
        self::assertCount(2, $rules);
        self::assertSame('Eski kural', $rules[1]->name);
        self::assertSame([['field' => 'from', 'op' => 'equals', 'value' => 'reklam@example.com']], $rules[0]->conditions);
        self::assertSame([['type' => 'move', 'target' => 'INBOX.Junk']], $rules[0]->actions);
        self::assertTrue($rules[0]->stop);

        // The next mail from them is sorted into Spam by the rule, before other rules.
        $next = $this->store->add('INBOX', 'Reklam', 'reklam@example.com', 'Yine fırsat', self::NOW - 3);
        $this->poll();
        self::assertArrayNotHasKey($next, $this->store->messages['INBOX']);
        self::assertCount(2, $this->store->messages['INBOX.Junk']);
    }

    public function testBlockingTheSameSenderTwiceKeepsOneRule(): void
    {
        $a = $this->store->addRaw('INBOX', "From: R <reklam@example.com>\r\nSubject: 1\r\nDate: Tue, 01 Dec 2026 10:00:00 +0000\r\n\r\nx\r\n");
        $b = $this->store->addRaw('INBOX', "From: R <Reklam@example.com>\r\nSubject: 2\r\nDate: Tue, 01 Dec 2026 10:00:00 +0000\r\n\r\nx\r\n");
        $this->send('POST', '/mail/block', ['folder' => 'INBOX', 'uid' => (string) $a]);
        $this->send('POST', '/mail/block', ['folder' => 'INBOX', 'uid' => (string) $b]);
        self::assertCount(1, $this->rules()->all('info@ornek.com'));
        self::assertCount(2, $this->store->messages['INBOX.Junk']);
    }

    public function testBlockNeedsAKnownMessageAndLeavesOthersAlone(): void
    {
        $res = $this->send('POST', '/mail/block', ['folder' => 'INBOX', 'uid' => '999']);
        self::assertSame('/', $res->header('Location'));
        self::assertSame([], $this->rules()->all('info@ornek.com'));
        $res = $this->send('POST', '/mail/block', ['folder' => 'INBOX.Yok', 'uid' => '1']);
        self::assertSame('/', $res->header('Location'));
    }

    // ---------- filters ----------

    public function testListFiltersIncludingAttachments(): void
    {
        $this->store->add('INBOX', 'A', 'a@ornek.com', 'Ekli mesaj', self::NOW - 30, true, false, '', true);
        $this->store->add('INBOX', 'B', 'b@ornek.com', 'Düz mesaj', self::NOW - 20, false);
        $this->store->add('INBOX', 'C', 'c@ornek.com', 'Yıldızlı mesaj', self::NOW - 10, true, true);
        $body = $this->send('GET', '/?filter=attachment')->body();
        self::assertStringContainsString('Ekli mesaj', $body);
        self::assertStringNotContainsString('Düz mesaj', $body);
        $unread = $this->send('GET', '/?filter=unread')->body();
        self::assertStringContainsString('Düz mesaj', $unread);
        self::assertStringNotContainsString('Ekli mesaj', $unread);
        $starred = $this->send('GET', '/?filter=flagged')->body();
        self::assertStringContainsString('Yıldızlı mesaj', $starred);
        self::assertStringNotContainsString('Düz mesaj', $starred);
        self::assertStringContainsString('filter=attachment', $this->send('GET', '/')->body());
        self::assertStringContainsString('Ekli mesaj', $this->send('GET', '/?filter=nonsense')->body(), 'An unknown filter shows everything');
    }

    public function testSelectAllOfAFilterOnlyTouchesThoseMessages(): void
    {
        $withFile = $this->store->add('INBOX', 'A', 'a@ornek.com', 'Ekli', self::NOW - 30, false, false, '', true);
        $plain = $this->store->add('INBOX', 'B', 'b@ornek.com', 'Düz', self::NOW - 20);
        $this->send('POST', '/mail/action', ['folder' => 'INBOX', 'action' => 'read', 'scope' => 'all', 'filter' => 'attachment', 'back' => '/']);
        self::assertTrue($this->store->messages['INBOX'][$withFile]->seen);
        self::assertFalse($this->store->messages['INBOX'][$plain]->seen);
    }

    // ---------- templates ----------

    public function testTemplateCrudAndComposeInsert(): void
    {
        $res = $this->send('POST', '/settings/templates/save', ['name' => 'Teşekkür', 'body' => "Merhaba,\nTeşekkürler."]);
        self::assertSame('/settings/templates', $res->header('Location'));
        self::assertStringContainsString('Teşekkür', $this->send('GET', '/settings/templates')->body());
        $list = $this->templates()->all('info@ornek.com');
        self::assertCount(1, $list);
        $compose = $this->send('GET', '/compose')->body();
        self::assertStringContainsString('data-template-pick', $compose);
        self::assertStringContainsString('Teşekkürler.', $compose);

        $this->send('POST', '/settings/templates/save', ['id' => (string) $list[0]['id'], 'name' => 'Teşekkür 2', 'body' => 'Sağ olun.']);
        $edited = $this->templates()->find('info@ornek.com', $list[0]['id']);
        self::assertNotNull($edited);
        self::assertSame('Teşekkür 2', $edited['name']);

        $this->send('POST', '/settings/templates/delete', ['id' => (string) $list[0]['id']]);
        self::assertSame([], $this->templates()->all('info@ornek.com'));
        self::assertStringNotContainsString('data-template-pick', $this->send('GET', '/compose')->body());
    }

    public function testTemplateValidationLimitAndOwnership(): void
    {
        self::assertSame(422, $this->send('POST', '/settings/templates/save', ['name' => '', 'body' => 'x'])->status());
        self::assertSame(422, $this->send('POST', '/settings/templates/save', ['name' => 'x', 'body' => '  '])->status());
        for ($i = 0; $i < TemplateStore::MAX_PER_MAILBOX; $i++) {
            self::assertNotNull($this->templates()->save('info@ornek.com', 0, 't' . $i, 'metin'));
        }
        self::assertSame(422, $this->send('POST', '/settings/templates/save', ['name' => 'fazla', 'body' => 'x'])->status());

        $other = $this->templates()->save('baska@ornek.com', 0, 'Gizli şablon', 'gizli metin');
        self::assertNotNull($other);
        self::assertStringNotContainsString('Gizli şablon', $this->send('GET', '/settings/templates')->body());
        self::assertSame('/settings/templates', $this->send('GET', '/settings/templates/edit?id=' . $other)->header('Location'));
        $this->send('POST', '/settings/templates/save', ['id' => (string) $other, 'name' => 'Ele geçirildi', 'body' => 'x']);
        $this->send('POST', '/settings/templates/delete', ['id' => (string) $other]);
        $row = $this->templates()->find('baska@ornek.com', $other);
        self::assertNotNull($row);
        self::assertSame('Gizli şablon', $row['name']);
    }

    public function testTemplateBodyIsEscapedInThePage(): void
    {
        $this->send('POST', '/settings/templates/save', ['name' => '<b>ad</b>', 'body' => '<script>alert(1)</script>']);
        foreach (['/settings/templates', '/compose'] as $path) {
            $body = $this->send('GET', $path)->body();
            self::assertStringNotContainsString('<script>alert(1)</script>', $body);
            self::assertStringNotContainsString('<b>ad</b>', $body);
        }
    }
}
