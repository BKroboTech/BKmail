<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\App;
use App\Core\Config;
use App\Core\I18n;
use App\Core\Paths;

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
        if ($this->tempRoot !== '' && is_dir($this->tempRoot)) {
            self::removeTree($this->tempRoot);
        }
    }

    /** A real session started by the kernel must not outlive its temporary save path. */
    private static function endSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_abort();
        }
        $_SESSION = [];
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
