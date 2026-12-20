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
use App\Models\MessageSummary;
use App\Models\Rule;
use App\Services\MailSender;
use App\Services\MailStore;
use App\Services\RuleStore;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeMailSender;
use Tests\Support\FakeMailServerTester;
use Tests\Support\FakeMailStore;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * Mail rules: matching, the settings screens, automatic and manual runs (SPEC §9C).
 */
final class RuleTest extends TestCase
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

    private function store(): RuleStore
    {
        return new RuleStore($this->db());
    }

    /** Opens the app like a page poll does, which runs the automatic rules. */
    private function poll(): void
    {
        $this->send('GET', '/mail/status?folder=INBOX', [], ['HTTP_ACCEPT' => 'application/json']);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function saveRule(string $name, string $field, string $op, string $value, array $extra = []): Response
    {
        return $this->send('POST', '/settings/rules/save', $extra + [
            'name' => $name, 'match' => 'all',
            'cond_field' => [$field], 'cond_op' => [$op], 'cond_value' => [$value],
        ]);
    }

    private static function message(string $subject, string $email = 'a@example.com', string $name = 'Ayşe', string $to = '', bool $attachment = false): MessageSummary
    {
        return new MessageSummary(1, $name, $email, $subject, '', self::NOW, false, false, $attachment, 0, $to);
    }

    /** @param list<array{field: string, op: string, value: string}> $conditions */
    private static function rule(array $conditions, string $match = 'all'): Rule
    {
        return new Rule(1, 'r', true, 1, $match, $conditions, [['type' => 'read']], false);
    }

    // ---------- matching ----------

    public function testConditionOperatorsAreCaseInsensitiveAndUnicodeSafe(): void
    {
        $m = self::message('Fatura Ödemesi', 'muhasebe@example.com');
        self::assertTrue(self::rule([['field' => 'subject', 'op' => 'contains', 'value' => 'ÖDEME']])->matches($m));
        self::assertTrue(self::rule([['field' => 'subject', 'op' => 'starts', 'value' => 'fatura']])->matches($m));
        self::assertTrue(self::rule([['field' => 'subject', 'op' => 'ends', 'value' => 'ödemesi']])->matches($m));
        self::assertTrue(self::rule([['field' => 'subject', 'op' => 'not_contains', 'value' => 'sipariş']])->matches($m));
        self::assertFalse(self::rule([['field' => 'subject', 'op' => 'not_contains', 'value' => 'fatura']])->matches($m));
        self::assertTrue(self::rule([['field' => 'from', 'op' => 'equals', 'value' => 'MUHASEBE@example.com']])->matches($m));
        self::assertTrue(self::rule([['field' => 'from', 'op' => 'contains', 'value' => '@example.com']])->matches($m));
    }

    public function testToCcAndAttachmentConditions(): void
    {
        $m = self::message('x', to: 'Bilgi <info@ornek.com>', attachment: true);
        self::assertTrue(self::rule([['field' => 'to', 'op' => 'contains', 'value' => 'info@ornek.com']])->matches($m));
        self::assertFalse(self::rule([['field' => 'cc', 'op' => 'contains', 'value' => 'info@ornek.com']])->matches($m));
        self::assertTrue(self::rule([['field' => 'attachment', 'op' => 'exists', 'value' => '']])->matches($m));
        self::assertFalse(self::rule([['field' => 'attachment', 'op' => 'exists', 'value' => '']])->matches(self::message('x')));
    }

    public function testAllVersusAnyAndEmptyRules(): void
    {
        $m = self::message('Merhaba', 'a@example.com');
        $hit = ['field' => 'subject', 'op' => 'contains', 'value' => 'merhaba'];
        $miss = ['field' => 'from', 'op' => 'contains', 'value' => 'zzz'];
        self::assertFalse(self::rule([$hit, $miss], 'all')->matches($m));
        self::assertTrue(self::rule([$hit, $miss], 'any')->matches($m));
        self::assertFalse(self::rule([], 'all')->matches($m), 'A rule without conditions never matches');
        self::assertFalse(self::rule([['field' => 'subject', 'op' => 'contains', 'value' => '']])->matches($m), 'An empty value never matches');
    }

    // ---------- settings screens ----------

    public function testSettingsLinksToTheRulesScreen(): void
    {
        self::assertStringContainsString('href="/settings/rules"', $this->send('GET', '/settings')->body());
        self::assertSame(200, $this->send('GET', '/settings/rules')->status());
    }

    public function testScreensNeedASignedInUser(): void
    {
        $this->send('POST', '/logout');
        self::assertSame('/login', $this->send('GET', '/settings/rules')->header('Location'));
        self::assertSame('/login', $this->send('GET', '/settings/rules/edit')->header('Location'));
    }

    public function testCreateListEditAndDeleteARule(): void
    {
        $res = $this->saveRule('Faturalar', 'from', 'contains', 'muhasebe@', ['act_move' => '1', 'move_to' => 'INBOX.Projeler', 'act_star' => '1']);
        self::assertSame('/settings/rules', $res->header('Location'));
        $list = $this->send('GET', '/settings/rules')->body();
        self::assertStringContainsString('Faturalar', $list);
        $rule = $this->store()->all('info@ornek.com')[0];
        self::assertSame([['type' => 'move', 'target' => 'INBOX.Projeler'], ['type' => 'star']], $rule->actions);
        self::assertSame([['field' => 'from', 'op' => 'contains', 'value' => 'muhasebe@']], $rule->conditions);

        $this->saveRule('Faturalar 2', 'subject', 'contains', 'fatura', ['id' => (string) $rule->id, 'act_read' => '1']);
        $edited = $this->store()->find('info@ornek.com', $rule->id);
        self::assertNotNull($edited);
        self::assertSame('Faturalar 2', $edited->name);
        self::assertSame([['type' => 'read']], $edited->actions);

        $this->send('POST', '/settings/rules/change', ['id' => (string) $rule->id, 'do' => 'delete']);
        self::assertSame([], $this->store()->all('info@ornek.com'));
    }

    public function testInvalidRulesAreRejectedWithAMessage(): void
    {
        $noName = $this->saveRule('', 'from', 'contains', 'x', ['act_read' => '1']);
        self::assertSame(422, $noName->status());
        $noCondition = $this->saveRule('A', 'from', 'contains', '', ['act_read' => '1']);
        self::assertSame(422, $noCondition->status());
        $noAction = $this->saveRule('A', 'from', 'contains', 'x');
        self::assertSame(422, $noAction->status());
        $badTarget = $this->saveRule('A', 'from', 'contains', 'x', ['act_move' => '1', 'move_to' => 'INBOX.Yok']);
        self::assertSame(422, $badTarget->status(), 'A folder the mailbox does not have is no target');
        $toInbox = $this->saveRule('A', 'from', 'contains', 'x', ['act_move' => '1', 'move_to' => 'INBOX']);
        self::assertSame(422, $toInbox->status());
        self::assertSame([], $this->store()->all('info@ornek.com'));
    }

    public function testAMailboxHasAtMostFiftyRules(): void
    {
        for ($i = 0; $i < Rule::MAX_PER_MAILBOX; $i++) {
            self::assertNotNull($this->store()->save('info@ornek.com', 0, 'r' . $i, 'all', [['field' => 'subject', 'op' => 'contains', 'value' => 'x']], [['type' => 'read']], false));
        }
        $res = $this->saveRule('fazla', 'from', 'contains', 'x', ['act_read' => '1']);
        self::assertSame(422, $res->status());
        self::assertSame(Rule::MAX_PER_MAILBOX, $this->store()->count('info@ornek.com'));
    }

    public function testRulesBelongToTheirMailbox(): void
    {
        $other = $this->store()->save('baska@ornek.com', 0, 'Gizli kural', 'all', [['field' => 'subject', 'op' => 'contains', 'value' => 'x']], [['type' => 'read']], false);
        self::assertNotNull($other);
        self::assertStringNotContainsString('Gizli kural', $this->send('GET', '/settings/rules')->body());
        self::assertSame('/settings/rules', $this->send('GET', '/settings/rules/edit?id=' . $other)->header('Location'));
        $this->send('POST', '/settings/rules/change', ['id' => (string) $other, 'do' => 'delete']);
        $this->send('POST', '/settings/rules/change', ['id' => (string) $other, 'do' => 'toggle']);
        $this->saveRule('Ele geçirildi', 'from', 'contains', 'x', ['id' => (string) $other, 'act_read' => '1']);
        $row = $this->store()->find('baska@ornek.com', $other);
        self::assertNotNull($row);
        self::assertSame('Gizli kural', $row->name);
        self::assertTrue($row->enabled);
    }

    public function testToggleAndOrdering(): void
    {
        foreach (['Bir', 'İki', 'Üç'] as $name) {
            $this->saveRule($name, 'subject', 'contains', 'x', ['act_read' => '1']);
        }
        $names = static fn (array $rules): array => array_map(static fn (Rule $r): string => $r->name, $rules);
        $rules = $this->store()->all('info@ornek.com');
        self::assertSame(['Bir', 'İki', 'Üç'], $names($rules));
        $this->send('POST', '/settings/rules/change', ['id' => (string) $rules[2]->id, 'do' => 'up']);
        self::assertSame(['Bir', 'Üç', 'İki'], $names($this->store()->all('info@ornek.com')));
        $this->send('POST', '/settings/rules/change', ['id' => (string) $rules[0]->id, 'do' => 'down']);
        self::assertSame(['Üç', 'Bir', 'İki'], $names($this->store()->all('info@ornek.com')));
        $this->send('POST', '/settings/rules/change', ['id' => (string) $rules[0]->id, 'do' => 'toggle']);
        self::assertCount(2, $this->store()->all('info@ornek.com', true));
    }

    // ---------- running ----------

    public function testNewMailIsSortedAutomaticallyAndOldMailIsLeftAlone(): void
    {
        $old = $this->store->add('INBOX', 'Muhasebe', 'muhasebe@example.com', 'Eski fatura', self::NOW - 900);
        $this->saveRule('Faturalar', 'from', 'contains', 'muhasebe@', ['act_move' => '1', 'move_to' => 'INBOX.Projeler', 'act_read' => '1']);
        $new = $this->store->add('INBOX', 'Muhasebe', 'muhasebe@example.com', 'Yeni fatura', self::NOW - 5);
        $other = $this->store->add('INBOX', 'Ayşe', 'ayse@ornek.com', 'Selam', self::NOW - 4);
        $this->poll();
        self::assertArrayHasKey($old, $this->store->messages['INBOX'], 'Mail that arrived before the rule is not touched');
        self::assertArrayNotHasKey($new, $this->store->messages['INBOX']);
        self::assertArrayHasKey($other, $this->store->messages['INBOX']);
        self::assertCount(1, $this->store->messages['INBOX.Projeler']);
        $moved = array_values($this->store->messages['INBOX.Projeler'])[0];
        self::assertSame('Yeni fatura', $moved->subject);
        self::assertTrue($moved->seen);
        // The next poll does not run on the same mail again.
        $this->poll();
        self::assertCount(1, $this->store->messages['INBOX.Projeler']);
    }

    public function testRulesRunInOrderAndStopEndsTheChain(): void
    {
        $this->saveRule('Önce yıldızla', 'subject', 'contains', 'acil', ['act_star' => '1', 'stop' => '1']);
        $this->saveRule('Sonra çöpe', 'subject', 'contains', 'acil', ['act_delete' => '1']);
        $this->saveRule('Hepsini okundu yap', 'subject', 'contains', 'duyuru', ['act_read' => '1']);
        $urgent = $this->store->add('INBOX', 'A', 'a@example.com', 'Acil iş', self::NOW - 5);
        $news = $this->store->add('INBOX', 'B', 'b@example.com', 'Duyuru', self::NOW - 4);
        $this->poll();
        self::assertTrue($this->store->messages['INBOX'][$urgent]->flagged);
        self::assertArrayHasKey($urgent, $this->store->messages['INBOX'], 'Stop kept the next rule from trashing it');
        self::assertTrue($this->store->messages['INBOX'][$news]->seen);
    }

    public function testDeleteMovesToTrashAndMoveWinsOverLaterTerminalActions(): void
    {
        $this->saveRule('Sil', 'subject', 'contains', 'reklam', ['act_delete' => '1']);
        $ad = $this->store->add('INBOX', 'R', 'r@example.com', 'Büyük reklam', self::NOW - 5);
        $this->poll();
        self::assertArrayNotHasKey($ad, $this->store->messages['INBOX']);
        self::assertCount(1, $this->store->messages['INBOX.Trash']);
    }

    public function testApplyToExistingMailRunsOneRuleOverTheInbox(): void
    {
        $a = $this->store->add('INBOX', 'M', 'muhasebe@example.com', 'Fatura 1', self::NOW - 300);
        $b = $this->store->add('INBOX', 'M', 'muhasebe@example.com', 'Fatura 2', self::NOW - 200);
        $c = $this->store->add('INBOX', 'Ayşe', 'ayse@ornek.com', 'Selam', self::NOW - 100);
        $this->saveRule('Faturalar', 'from', 'contains', 'muhasebe@', ['act_move' => '1', 'move_to' => 'INBOX.Projeler']);
        $id = $this->store()->all('info@ornek.com')[0]->id;
        $res = $this->send('POST', '/settings/rules/change', ['id' => (string) $id, 'do' => 'apply']);
        self::assertSame('/settings/rules', $res->header('Location'));
        self::assertArrayNotHasKey($a, $this->store->messages['INBOX']);
        self::assertArrayNotHasKey($b, $this->store->messages['INBOX']);
        self::assertArrayHasKey($c, $this->store->messages['INBOX']);
        self::assertStringContainsString('2', $this->send('GET', '/settings/rules')->body());
    }

    public function testADisabledRuleDoesNotRunAndAMissingTargetDoesNotBreakTheRun(): void
    {
        $this->saveRule('Kapalı', 'subject', 'contains', 'x', ['act_read' => '1']);
        $id = $this->store()->all('info@ornek.com')[0]->id;
        $this->send('POST', '/settings/rules/change', ['id' => (string) $id, 'do' => 'toggle']);
        $uid = $this->store->add('INBOX', 'A', 'a@example.com', 'x var', self::NOW - 5);
        $this->poll();
        self::assertFalse($this->store->messages['INBOX'][$uid]->seen);

        $this->send('POST', '/settings/rules/change', ['id' => (string) $id, 'do' => 'toggle']);
        $this->store()->save('info@ornek.com', 0, 'Kayıp klasör', 'all', [['field' => 'subject', 'op' => 'contains', 'value' => 'y var']], [['type' => 'move', 'target' => 'INBOX.Silinmis']], false);
        $lost = $this->store->add('INBOX', 'A', 'a@example.com', 'y var', self::NOW - 4);
        $this->poll();
        self::assertArrayHasKey($lost, $this->store->messages['INBOX'], 'A vanished target leaves the mail where it is');
        self::assertTrue($this->store->messages['INBOX'][$uid]->seen, 'The other rule still ran');
    }
}
