<?php

declare(strict_types=1);

namespace App\Core;

use App\Http\Request;
use App\Services\Authenticator;
use App\Setup\LiveMailServerTester;
use App\Setup\MailServerTester;
use RuntimeException;

/**
 * Minimal service registry for the request lifecycle.
 */
final class App
{
    private static ?Config $config = null;
    private static ?I18n $i18n = null;
    private static ?Database $db = null;
    private static ?Request $request = null;
    private static ?MailServerTester $mailTester = null;
    private static ?Authenticator $auth = null;
    private static string $theme = 'auto';

    public static function init(Config $config, I18n $i18n): void
    {
        self::$config = $config;
        self::$i18n = $i18n;
        self::$db = null;
        self::$request = null;
        self::$mailTester = null;
        self::$auth = null;
        self::$theme = 'auto';
    }

    public static function config(): Config
    {
        return self::$config ??= new Config();
    }

    public static function i18n(): I18n
    {
        return self::$i18n ??= new I18n(Paths::root('lang'));
    }

    public static function db(): Database
    {
        if (self::$db === null) {
            $cfg = self::config()->get('db');
            if (!is_array($cfg)) {
                throw new RuntimeException('Database is not configured.');
            }
            /** @var array<string, mixed> $cfg */
            self::$db = Database::connect($cfg);
        }

        return self::$db;
    }

    public static function setDb(?Database $db): void
    {
        self::$db = $db;
    }

    public static function setRequest(Request $request): void
    {
        self::$request = $request;
    }

    public static function request(): Request
    {
        return self::$request ??= Request::fromGlobals();
    }

    /** IMAP/SMTP login check; a fake in tests. */
    public static function mailTester(): MailServerTester
    {
        return self::$mailTester ??= new LiveMailServerTester();
    }

    public static function setMailTester(?MailServerTester $tester): void
    {
        self::$mailTester = $tester;
        self::$auth = null;
    }

    /** Sign-in state of the current request. */
    public static function auth(): Authenticator
    {
        return self::$auth ??= new Authenticator(self::mailTester());
    }

    public static function resetAuth(): void
    {
        self::$auth = null;
    }

    /** Theme of this request: auto (follow the system), light or dark. */
    public static function theme(): string
    {
        return self::$theme;
    }

    public static function setTheme(string $theme): void
    {
        self::$theme = in_array($theme, ['auto', 'light', 'dark'], true) ? $theme : 'auto';
    }
}
