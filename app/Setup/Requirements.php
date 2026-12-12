<?php

declare(strict_types=1);

namespace App\Setup;

use App\Core\Paths;
use App\Http\Request;

/**
 * Setup step 1 — environment check (SPEC §2, §11).
 * "fail" blocks the installation; "warn" means a later feature is unavailable.
 *
 * @phpstan-type Check array{key: string, status: string, detail: string}
 */
final class Requirements
{
    public const OK = 'ok';
    public const WARN = 'warn';
    public const FAIL = 'fail';

    public const MIN_PHP = '8.2.0';

    /** Needed by BKmail itself and by webklex/php-imap, PHPMailer and HTMLPurifier. */
    public const REQUIRED_EXTENSIONS = ['openssl', 'sodium', 'mbstring', 'pdo_mysql', 'fileinfo', 'iconv', 'json', 'session', 'ctype', 'filter', 'libxml', 'zip'];

    /** gmp: push notifications (v1.1); intl: better date and number formatting. */
    public const OPTIONAL_EXTENSIONS = ['gmp', 'intl'];

    public const STORAGE_DIRS = ['logs', 'cache', 'tmp', 'sessions'];

    /** @return list<Check> */
    public static function check(Request $request, string $phpVersion = PHP_VERSION): array
    {
        $checks = [[
            'key' => 'php',
            'status' => version_compare($phpVersion, self::MIN_PHP, '>=') ? self::OK : self::FAIL,
            'detail' => $phpVersion,
        ]];
        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            $checks[] = ['key' => 'ext', 'status' => extension_loaded($ext) ? self::OK : self::FAIL, 'detail' => $ext];
        }
        foreach (self::OPTIONAL_EXTENSIONS as $ext) {
            $checks[] = ['key' => 'ext_' . $ext, 'status' => extension_loaded($ext) ? self::OK : self::WARN, 'detail' => $ext];
        }
        $checks[] = ['key' => 'storage', 'status' => self::writableStorage() ? self::OK : self::FAIL, 'detail' => 'storage/'];
        $checks[] = ['key' => 'config', 'status' => is_dir(Paths::config()) && is_writable(Paths::config()) ? self::OK : self::FAIL, 'detail' => 'config/'];
        $checks[] = ['key' => 'https', 'status' => $request->isHttps() ? self::OK : self::WARN, 'detail' => $request->isHttps() ? 'HTTPS' : 'HTTP'];

        return $checks;
    }

    /** @param list<Check> $checks */
    public static function passes(array $checks): bool
    {
        foreach ($checks as $check) {
            if ($check['status'] === self::FAIL) {
                return false;
            }
        }

        return true;
    }

    private static function writableStorage(): bool
    {
        $dir = Paths::storage();
        if (!is_dir($dir) || !is_writable($dir)) {
            return false;
        }
        foreach (self::STORAGE_DIRS as $sub) {
            $path = $dir . '/' . $sub;
            if (!is_dir($path) && !@mkdir($path, 0750, true)) {
                return false;
            }
            if (!is_writable($path)) {
                return false;
            }
        }

        return true;
    }
}
