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
use App\Models\SearchQuery;
use App\Services\ImapMailStore;
use App\Services\MailStore;
use App\Services\MailStoreException;
use PHPUnit\Framework\TestCase;
use Tests\Support\CookieJar;
use Tests\Support\FakeMailServerTester;
use Tests\Support\FakeMailStore;
use Tests\Support\TempDirs;
use Tests\Support\TestDatabase;

/**
 * The search screen against an in-memory mailbox (SPEC §8.5).
 */
final class SearchTest extends TestCase
{
    use TempDirs;

    private const NOW = 1_781_265_600; // Friday 12 June 2026, 12:00 UTC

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
        $router = new Router();
        (require dirname(__DIR__, 2) . '/app/routes.php')($router);
        $this->kernel = new Kernel($router);
        $this->jar = new CookieJar();
        $this->send('GET', '/login');
        $this->send('POST', '/login', ['email' => 'info@ornek.com', 'password' => 'gizli']);
        $this->store->add('INBOX', 'Ayşe Yılmaz', 'ayse@ornek.com', 'Toplantı notları', self::NOW - 86400 * 40, true, false, 'robot kolu hazır');
        $this->store->add('INBOX', 'Can Demir', 'can@ornek.com', 'Fatura', self::NOW - 3600, false, false, 'ekte çizelge var', true);
        $this->store->add('INBOX.Sent', 'Bilgi', 'info@ornek.com', 'Ynt: Fatura', self::NOW - 1800, true, false, 'teşekkürler');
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

    /** @param array<string, string> $post */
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

    /** @param array<string, string> $params */
    private function search(array $params): string
    {
        $response = $this->send('GET', '/search?' . http_build_query($params));
        self::assertSame(200, $response->status());

        return $response->body();
    }

    public function testTheListHasASearchField(): void
    {
        self::assertStringContainsString('action="/search"', $this->send('GET', '/')->body());
    }

    public function testGuestsAreRedirected(): void
    {
        $this->jar = new CookieJar();
        self::assertSame(303, $this->send('GET', '/search?q=fatura')->status());
    }

    public function testAnEmptySearchAsksTheServerNothing(): void
    {
        $this->search([]);
        self::assertSame([], preg_grep('/^search /', $this->store->calls));
    }

    public function testTextSearchStaysInTheFolder(): void
    {
        $html = $this->search(['q' => 'fatura']);
        self::assertStringContainsString('1 sonuç', $html);
        self::assertStringNotContainsString('Ynt: Fatura', $html);
        self::assertStringNotContainsString('Toplantı notları', $html);
    }

    public function testAllFoldersAreGrouped(): void
    {
        $html = $this->search(['q' => 'fatura', 'scope' => 'all']);
        self::assertStringContainsString('2 sonuç', $html);
        self::assertStringContainsString('Ynt: Fatura', $html);
    }

    public function testFiltersApplyTogether(): void
    {
        self::assertStringContainsString('Toplantı notları', $this->search(['from' => 'ayse', 'body' => 'robot']));
        self::assertStringContainsString('Aramanla eşleşen mail yok', $this->search(['from' => 'ayse', 'attachment' => '1']));
        $html = $this->search(['until' => gmdate('Y-m-d', self::NOW - 86400 * 30)]);
        self::assertStringContainsString('Toplantı notları', $html);
        self::assertStringContainsString('1 sonuç', $html);
    }

    public function testSearchingDoesNotMarkAsRead(): void
    {
        $this->search(['q' => 'fatura']);
        self::assertSame(1, $this->store->status('INBOX')['unread']);
    }

    public function testTheQueryIsEscapedInThePage(): void
    {
        $html = $this->search(['q' => '"><script>alert(1)</script>']);
        self::assertStringNotContainsString('<script>alert(1)', $html);
    }

    public function testManyResultsInOneFolderLinkToThatFolder(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->store->add('INBOX.Projeler', 'Ece', 'ece@ornek.com', 'Rapor ' . $i, self::NOW - $i);
        }
        $html = $this->search(['q' => 'rapor', 'scope' => 'all']);
        self::assertStringContainsString('Tümünü gör (12)', $html);
    }

    public function testAMailServerErrorShowsTheErrorPage(): void
    {
        $this->store->failWith = MailStoreException::CONNECT;
        self::assertSame(503, $this->send('GET', '/search?q=fatura')->status());
    }

    public function testSearchTextIsSentAsALiteral(): void
    {
        $keys = ImapMailStore::criteria(new SearchQuery(subject: '" DELETED'));
        self::assertSame(['CHARSET', 'UTF-8', 'SUBJECT', ['{9}', '" DELETED']], $keys);
    }

    public function testBadDatesAndControlCharactersAreDropped(): void
    {
        $input = ['q' => "a\r\nb", 'since' => '2026-13-45', 'until' => 'dün'];
        $query = SearchQuery::fromInput(static fn (string $k): ?string => $input[$k] ?? null);
        self::assertSame('a b', $query->text);
        self::assertNull($query->since);
        self::assertNull($query->until);
    }
}
