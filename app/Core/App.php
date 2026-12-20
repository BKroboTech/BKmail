<?php

declare(strict_types=1);

namespace App\Core;

use App\Http\Request;
use App\Services\Authenticator;
use App\Services\ImapMailStore;
use App\Services\MailStore;
use App\Services\SmtpMailSender;
use App\Services\MailSender;
use App\Services\MailStoreException;
use App\Services\SessionManager;
use App\Setup\LiveMailServerTester;
use App\Setup\MailServerTester;
use Closure;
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
    private static ?MailStore $mail = null;
    /** @var (Closure(string, string): MailStore)|null */
    private static ?Closure $mailFactory = null;
    /** @var (Closure(string, string): MailSender)|null */
    private static ?Closure $senderFactory = null;

    public static function init(Config $config, I18n $i18n): void
    {
        self::$config = $config;
        self::$i18n = $i18n;
        self::$db = null;
        self::$request = null;
        self::$mailTester = null;
        self::$auth = null;
        self::$theme = 'auto';
        self::closeMail();
        self::$mailFactory = null;
        self::$senderFactory = null;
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

    /**
     * Mailbox of the signed-in user, connected on first use and closed at the end
     * of the request (SPEC §5).
     */
    public static function mail(): MailStore
    {
        if (self::$mail === null) {
            $request = self::request();
            $email = self::auth()->user($request);
            $password = SessionManager::password($request);
            if ($email === null || $password === null) {
                throw new MailStoreException(MailStoreException::AUTH, 'not signed in');
            }
            self::$mail = self::mailFor($email, $password);
        }

        return self::$mail;
    }

    /** A mailbox connection for any account whose password is known (cron jobs, SPEC §9B). */
    public static function mailFor(string $email, string $password): MailStore
    {
        $factory = self::$mailFactory
            ?? static fn (string $user, string $secret): MailStore => new ImapMailStore(self::imapServer(), $user, $secret);

        return $factory($email, $password);
    }

    /** A sender for any account whose password is known. */
    public static function senderFor(string $email, string $password): MailSender
    {
        $factory = self::$senderFactory
            ?? static fn (string $user, string $secret): MailSender => new SmtpMailSender(self::smtpServer(), $user, $secret);

        return $factory($email, $password);
    }

    /** @param (Closure(string, string): MailStore)|null $factory receives e-mail and password */
    public static function setMailFactory(?Closure $factory): void
    {
        self::closeMail();
        self::$mailFactory = $factory;
    }

    public static function closeMail(): void
    {
        self::$mail?->close();
        self::$mail = null;
    }

    /** Sends as the signed-in user with the session password (SPEC §8.4). */
    public static function mailSender(): MailSender
    {
        $request = self::request();
        $email = self::auth()->user($request);
        $password = SessionManager::password($request);
        if ($email === null || $password === null) {
            throw new MailStoreException(MailStoreException::AUTH, 'not signed in');
        }

        return self::senderFor($email, $password);
    }

    /** @param (Closure(string, string): MailSender)|null $factory receives e-mail and password */
    public static function setSenderFactory(?Closure $factory): void
    {
        self::$senderFactory = $factory;
    }

    /** @return array{host: string, port: int, encryption: string, verify_tls: bool} */
    public static function smtpServer(): array
    {
        $config = self::config();

        return [
            'host' => $config->string('mail.smtp.host'),
            'port' => (int) $config->string('mail.smtp.port', '465'),
            'encryption' => $config->string('mail.smtp.encryption', 'ssl'),
            'verify_tls' => $config->bool('mail.smtp.verify_tls', true),
        ];
    }

    /** @return array{host: string, port: int, encryption: string, verify_tls: bool} */
    public static function imapServer(): array
    {
        $config = self::config();

        return [
            'host' => $config->string('mail.imap.host'),
            'port' => (int) $config->string('mail.imap.port', '993'),
            'encryption' => $config->string('mail.imap.encryption', 'ssl'),
            'verify_tls' => $config->bool('mail.imap.verify_tls', true),
        ];
    }
}
