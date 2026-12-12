<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\App;
use App\Core\Clock;
use App\Core\Config;
use App\Core\I18n;
use App\Core\Paths;
use App\Core\SchemaUpdater;
use App\Http\Cookies;

/**
 * Gives each test its own config/ and storage/ folders and a clean session array.
 */
trait TempDirs
{
    private string $tempRoot = '';

    protected function useTempDirs(): void
    {
        $this->tempRoot = sys_get_temp_dir() . '/bkmail-test-' . bin2hex(random_bytes(6));
        mkdir($this->tempRoot . '/config', 0777, true);
        mkdir($this->tempRoot . '/storage', 0777, true);
        Paths::setRoot(dirname(__DIR__, 2));
        Paths::useDirs($this->tempRoot . '/config', $this->tempRoot . '/storage');
        App::init(new Config(), new I18n(Paths::root('lang'), 'tr'));
        self::endSession();
    }

    protected function removeTempDirs(): void
    {
        Paths::useDirs(null, null);
        self::endSession();
        Clock::freeze(null);
        Cookies::drain();
        if ($this->tempRoot !== '' && is_dir($this->tempRoot)) {
            self::removeTree($this->tempRoot);
        }
    }

    /** A real session started by the kernel must not outlive its temporary save path. */
    protected static function endSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_abort();
        }
        $_SESSION = [];
    }

    /**
     * Marks BKmail as installed with the given configuration (no database touched).
     *
     * @param array<string, mixed> $config
     */
    protected function installApp(array $config = []): void
    {
        file_put_contents(Paths::configFile(), "<?php return [];\n");
        file_put_contents(Paths::installLock(), "installed\n");
        @mkdir(Paths::storage('cache'), 0777, true);
        file_put_contents(Paths::storage('cache/schema.version'), (string) SchemaUpdater::latest());
        App::init(new Config($config + [
            'app' => ['name' => 'BKmail', 'lang' => 'tr', 'key' => base64_encode(str_repeat('k', 32))],
            'mail' => [
                'imap' => ['host' => 'mail.ornek.com', 'port' => 993, 'encryption' => 'ssl', 'verify_tls' => true],
                'allowed_domains' => ['ornek.com'],
            ],
        ]), new I18n(Paths::root('lang'), 'tr'));
        // Never reach a real mail server from screen tests; an empty mailbox unless a test sets its own.
        App::setMailFactory(static fn (): FakeMailStore => new FakeMailStore());
    }

    private static function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? self::removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
