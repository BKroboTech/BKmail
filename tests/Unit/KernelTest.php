<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Kernel;
use App\Core\Paths;
use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TempDirs;

final class KernelTest extends TestCase
{
    use TempDirs;

    protected function setUp(): void
    {
        $this->useTempDirs();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirs();
    }

    private function kernel(): Kernel
    {
        $r = new Router();
        $r->get('/', static fn (): Response => Response::html('home'), ['auth' => false]);
        $r->post('/action', static fn (): Response => Response::html('done'), ['auth' => false]);
        $r->post('/hook', static fn (): Response => Response::html('hook'), ['csrf' => false, 'auth' => false]);
        $r->get('/boom', static function (): Response {
            throw new RuntimeException('Secret detail for info@ornek.com');
        }, ['auth' => false]);

        return new Kernel($r);
    }

    private function install(): void
    {
        file_put_contents(Paths::configFile(), "<?php return [];\n");
        file_put_contents(Paths::installLock(), "installed\n");
        mkdir(Paths::storage('cache'), 0777, true);
        // Mark the schema as current so no database is needed.
        file_put_contents(Paths::storage('cache/schema.version'), (string) \App\Core\SchemaUpdater::latest());
    }

    public function testEverythingRedirectsToSetupBeforeInstallation(): void
    {
        $response = $this->kernel()->handle(new Request('GET', '/'));
        self::assertSame(303, $response->status());
        self::assertSame('/setup', $response->header('Location'));
        self::assertNotNull($response->header('Content-Security-Policy'));

        $response = $this->kernel()->handle(new Request('GET', '/setup'));
        self::assertSame('/setup/1', $response->header('Location'));
    }

    public function testSetupIsGoneAfterInstallation(): void
    {
        $this->install();
        self::assertSame(404, $this->kernel()->handle(new Request('GET', '/setup/1'))->status());
        self::assertSame(404, $this->kernel()->handle(new Request('GET', '/setup'))->status());
        self::assertSame(200, $this->kernel()->handle(new Request('GET', '/'))->status());
    }

    public function testNotFoundAndMethodNotAllowed(): void
    {
        $this->install();
        $notFound = $this->kernel()->handle(new Request('GET', '/nope'));
        self::assertSame(404, $notFound->status());
        self::assertStringContainsString('Sayfa bulunamadı', $notFound->body());

        $wrong = $this->kernel()->handle(new Request('POST', '/', post: ['_csrf' => Csrf::token()]));
        self::assertSame(405, $wrong->status());
        self::assertSame('GET', $wrong->header('Allow'));
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $this->install();
        self::assertSame(419, $this->kernel()->handle(new Request('POST', '/action'))->status());
        self::assertSame(419, $this->kernel()->handle(new Request('POST', '/action', post: ['_csrf' => 'forged']))->status());
        self::assertSame(200, $this->kernel()->handle(new Request('POST', '/action', post: ['_csrf' => Csrf::token()]))->status());
        self::assertSame(200, $this->kernel()->handle(new Request('POST', '/hook'))->status());
    }

    public function testErrorsAreLoggedButNeverShown(): void
    {
        $this->install();
        $response = $this->kernel()->handle(new Request('GET', '/boom'));
        self::assertSame(500, $response->status());
        self::assertStringNotContainsString('Secret detail', $response->body());
        self::assertSame('DENY', $response->header('X-Frame-Options'));

        $log = implode('', array_map('file_get_contents', glob(Paths::storage('logs') . '/*.log') ?: []));
        self::assertStringContainsString('Secret detail', $log);
        self::assertStringNotContainsString('info@ornek.com', $log);
    }

    public function testLanguageCanBeChosenWithQuery(): void
    {
        $response = $this->kernel()->handle(new Request('GET', '/setup/1', ['lang' => 'en']));
        self::assertStringContainsString('Requirements', $response->body());
        self::assertStringContainsString('lang="en"', $response->body());
    }
}
