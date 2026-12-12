<?php

declare(strict_types=1);

namespace App\Setup;

use App\Core\App;
use App\Core\Database;
use App\Core\I18n;
use App\Core\Kernel;
use App\Core\Logger;
use App\Core\Migrator;
use App\Core\Paths;
use App\Core\Version;
use App\Core\View;
use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use Closure;
use DateTimeZone;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Setup wizard at /setup/{n} (SPEC §11). Reachable only while the app is not
 * installed; it writes config/config.php (step 5) and storage/install.lock (step 6).
 *
 * Progress lives in the session. Submitting a step resets the progress to that
 * step, so later steps always run again with the current values. The test
 * account's password is used once and never stored.
 *
 * @phpstan-type Server array{host: string, port: int, encryption: string, verify_tls: bool}
 */
final class SetupController
{
    public const STEPS = 6;
    public const BASE = '/setup/';
    private const STATE = 'setup';

    /** @var Closure(array<string, mixed>): Database */
    private Closure $connect;

    private MailServerTester $tester;

    /** @param (Closure(array<string, mixed>): Database)|null $connect */
    public function __construct(?MailServerTester $tester = null, ?Closure $connect = null)
    {
        $this->tester = $tester ?? new LiveMailServerTester();
        $this->connect = $connect ?? static fn (array $cfg): Database => Database::connect($cfg);
    }

    public function handle(Request $request): Response
    {
        $next = min($this->done() + 1, self::STEPS);
        if (preg_match('#^/setup/(\d)$#', $request->path(), $m) !== 1) {
            return Response::redirect(self::BASE . $next);
        }
        $step = (int) $m[1];
        if ($step < 1 || $step > $next) {
            return Response::redirect(self::BASE . $next);
        }
        if (!in_array($request->method(), ['GET', 'HEAD', 'POST'], true)) {
            return Response::text('Method Not Allowed', 405)->withHeader('Allow', 'GET, POST');
        }
        if ($request->isPost() && !Csrf::verifyRequest($request)) {
            return $this->back($step, t('error.419.message'));
        }

        return match ($step) {
            1 => $this->requirements($request),
            2 => $this->database($request),
            3 => $this->mail($request),
            4 => $this->application($request),
            5 => $this->keys($request),
            default => $this->lock($request),
        };
    }

    // ------------------------------------------------------------ 1. Requirements

    private function requirements(Request $request): Response
    {
        $checks = Requirements::check($request);
        if ($request->isPost()) {
            return Requirements::passes($checks) ? $this->complete(1) : $this->back(1, t('setup.env.blocked'));
        }

        return $this->render(1, ['checks' => $checks, 'canContinue' => Requirements::passes($checks)]);
    }

    // ------------------------------------------------------------ 2. Database

    private function database(Request $request): Response
    {
        $saved = $this->section('db');
        if (!$request->isPost()) {
            return $this->render(2, [
                'db' => [
                    'host' => self::str($saved, 'host', 'localhost'),
                    'port' => self::str($saved, 'port', '3306'),
                    'name' => self::str($saved, 'name', ''),
                    'user' => self::str($saved, 'user', ''),
                    'prefix' => self::str($saved, 'prefix', 'bkm_'),
                ],
                'hasPassword' => self::str($saved, 'password', '') !== '',
            ]);
        }

        $db = [
            'host' => trim((string) $request->input('host', '')),
            'port' => (int) $request->input('port', '3306'),
            'name' => trim((string) $request->input('name', '')),
            'user' => trim((string) $request->input('user', '')),
            'password' => (string) $request->input('password', ''),
            'prefix' => strtolower(trim((string) $request->input('prefix', 'bkm_'))),
        ];
        if ($db['password'] === '' && $request->input('keep_password') === '1') {
            $db['password'] = self::str($saved, 'password', '');
        }
        $this->put('db', $db);
        if ($db['host'] === '' || $db['name'] === '' || $db['user'] === '' || !MailSettings::isValidPort($db['port'])) {
            return $this->back(2, t('setup.db.required'));
        }
        if (!Database::isValidPrefix($db['prefix'])) {
            return $this->back(2, t('setup.db.invalid_prefix'));
        }

        try {
            $applied = (new Migrator(($this->connect)($db), Paths::migrations()))->migrate();
        } catch (PDOException $e) {
            Logger::warning('Setup database step failed', ['code' => self::pdoCode($e), 'error' => $e->getMessage()]);

            return $this->back(2, self::dbError($e));
        }

        return $this->complete(2, t('setup.db.success', ['count' => count($applied)]));
    }

    private static function pdoCode(PDOException $e): int
    {
        $info = $e->errorInfo;

        return is_array($info) && isset($info[1]) && is_numeric($info[1]) ? (int) $info[1] : (int) $e->getCode();
    }

    public static function dbError(PDOException $e): string
    {
        return match (self::pdoCode($e)) {
            1044, 1045 => t('setup.db.error.access'),
            1049 => t('setup.db.error.unknown_db'),
            2002, 2003, 2005, 2006 => t('setup.db.error.connect'),
            default => t('setup.db.error.generic', ['code' => (string) self::pdoCode($e)]),
        };
    }

    // ------------------------------------------------------------ 3. Mail server

    private function mail(Request $request): Response
    {
        $saved = $this->section('mail');
        if (!$request->isPost()) {
            $imap = is_array($saved['imap'] ?? null) ? $saved['imap'] : [];
            $smtp = is_array($saved['smtp'] ?? null) ? $saved['smtp'] : [];
            $domains = is_array($saved['allowed_domains'] ?? null) ? $saved['allowed_domains'] : [];

            return $this->render(3, [
                'mail' => [
                    'imap_host' => self::str($imap, 'host', ''),
                    'imap_port' => self::str($imap, 'port', '993'),
                    'imap_encryption' => self::str($imap, 'encryption', 'ssl'),
                    'smtp_host' => self::str($smtp, 'host', ''),
                    'smtp_port' => self::str($smtp, 'port', '465'),
                    'smtp_encryption' => self::str($smtp, 'encryption', 'ssl'),
                    'self_signed' => ($imap['verify_tls'] ?? true) === false,
                    'allowed_domains' => implode(', ', array_filter($domains, 'is_string')),
                    'test_email' => self::str($saved, 'test_email', ''),
                ],
                'encryptions' => MailSettings::ENCRYPTIONS,
            ]);
        }

        $verify = $request->input('self_signed') !== '1';
        $imap = self::server($request, 'imap', $verify);
        $smtp = self::server($request, 'smtp', $verify);
        $domainsInput = (string) $request->input('allowed_domains', '');
        $domains = MailSettings::parseDomains($domainsInput);
        $email = strtolower(trim((string) $request->input('test_email', '')));
        $password = (string) $request->input('test_password', '');

        // Keep what was typed (never the password) so the form is refilled after an error.
        $this->put('mail', [
            'imap' => $imap,
            'smtp' => $smtp,
            'allowed_domains' => $domains ?? [],
            'test_email' => $email,
        ]);
        $this->truncate(2);

        $errors = [];
        foreach (['imap' => $imap, 'smtp' => $smtp] as $kind => $server) {
            if (!MailSettings::isValidHost($server['host'])) {
                $errors[] = t('setup.mail.error.' . $kind . '_host');
            }
            if (!MailSettings::isValidPort($server['port']) || !MailSettings::isValidEncryption($server['encryption'])) {
                $errors[] = t('setup.mail.error.' . $kind . '_port');
            }
        }
        if ($domains === null || $domains === []) {
            $errors[] = t('setup.mail.error.domains');
        } elseif (!MailSettings::isAllowedAddress($email, $domains)) {
            $errors[] = t('setup.mail.error.test_email');
        }
        if ($password === '') {
            $errors[] = t('setup.mail.error.test_password');
        }
        if ($errors !== []) {
            return $this->back(3, implode(' ', $errors));
        }

        $results = [
            'imap' => $this->tester->imap($imap, $email, $password),
            'smtp' => $this->tester->smtp($smtp, $email, $password),
        ];
        $failures = [];
        foreach ($results as $kind => $result) {
            if ($result !== 'ok') {
                $failures[] = t('setup.mail.result.' . $kind . '_' . ($result === 'auth' ? 'auth' : 'connect'));
            }
        }
        if ($failures !== []) {
            return $this->back(3, implode(' ', $failures));
        }

        return $this->complete(3, t('setup.mail.success'));
    }

    /** @return Server */
    private static function server(Request $request, string $kind, bool $verify): array
    {
        $encryption = (string) $request->input($kind . '_encryption', 'ssl');

        return [
            'host' => strtolower(trim((string) $request->input($kind . '_host', ''))),
            'port' => (int) $request->input($kind . '_port', '0'),
            'encryption' => MailSettings::isValidEncryption($encryption) ? $encryption : 'ssl',
            'verify_tls' => $verify,
        ];
    }

    // ------------------------------------------------------------ 4. Application

    private function application(Request $request): Response
    {
        $saved = $this->section('app');
        if (!$request->isPost()) {
            return $this->render(4, [
                'app' => [
                    'name' => self::str($saved, 'name', 'BKmail'),
                    'lang' => self::str($saved, 'lang', App::i18n()->locale()),
                    'timezone' => self::str($saved, 'timezone', 'Europe/Istanbul'),
                ],
                'locales' => I18n::LOCALES,
                'timezones' => DateTimeZone::listIdentifiers(),
            ]);
        }

        $name = trim((string) $request->input('name', ''));
        $lang = (string) $request->input('lang', I18n::FALLBACK);
        $timezone = (string) $request->input('timezone', 'Europe/Istanbul');
        $this->put('app', ['name' => $name, 'lang' => $lang, 'timezone' => $timezone]);
        $this->truncate(3);
        if ($name === '' || mb_strlen($name) > 40 || preg_match('/[\x00-\x1F<>]/u', $name) === 1) {
            return $this->back(4, t('setup.app.invalid_name'));
        }
        if (!I18n::isSupported($lang) || !in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            return $this->back(4, t('setup.app.invalid'));
        }
        App::i18n()->setLocale($lang);
        if (!headers_sent()) {
            setcookie(Kernel::LANG_COOKIE, $lang, [
                'expires' => time() + 365 * 86400,
                'path' => '/',
                'secure' => $request->isHttps(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }

        return $this->complete(4);
    }

    // ------------------------------------------------------------ 5. Keys + config.php

    private function keys(Request $request): Response
    {
        $db = $this->section('db');
        $mail = $this->section('mail');
        $app = $this->section('app');
        if (!$request->isPost()) {
            return $this->render(5, ['summary' => [
                'setup.app.name' => self::str($app, 'name', ''),
                'setup.app.lang' => strtoupper(self::str($app, 'lang', '')),
                'setup.app.timezone' => self::str($app, 'timezone', ''),
                'setup.summary.url' => $request->baseUrl(),
                'setup.summary.database' => self::str($db, 'name', '') . ' @ ' . self::str($db, 'host', '') . ' (' . self::str($db, 'prefix', '') . ')',
                'setup.summary.imap' => self::serverLabel($mail['imap'] ?? null),
                'setup.summary.smtp' => self::serverLabel($mail['smtp'] ?? null),
                'setup.mail.allowed_domains' => implode(', ', array_filter((array) ($mail['allowed_domains'] ?? []), 'is_string')),
            ]]);
        }

        $config = [
            'app' => [
                'name' => self::str($app, 'name', 'BKmail'),
                'url' => $request->baseUrl(),
                'lang' => self::str($app, 'lang', I18n::FALLBACK),
                'timezone' => self::str($app, 'timezone', 'Europe/Istanbul'),
                'debug' => false,
                'key' => base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)),
            ],
            'db' => [
                'host' => self::str($db, 'host', 'localhost'),
                'port' => (int) self::str($db, 'port', '3306'),
                'name' => self::str($db, 'name', ''),
                'user' => self::str($db, 'user', ''),
                'password' => self::str($db, 'password', ''),
                'prefix' => self::str($db, 'prefix', 'bkm_'),
            ],
            'mail' => [
                'imap' => $mail['imap'] ?? null,
                'smtp' => $mail['smtp'] ?? null,
                'allowed_domains' => $mail['allowed_domains'] ?? [],
            ],
        ];
        try {
            ConfigWriter::write(Paths::configFile(), $config);
        } catch (Throwable $e) {
            Logger::error('Setup could not write config.php: ' . $e->getMessage());

            return $this->back(5, t('setup.keys.error'));
        }

        return $this->complete(5, t('setup.keys.written'));
    }

    private static function serverLabel(mixed $server): string
    {
        if (!is_array($server)) {
            return '';
        }
        $label = self::str($server, 'host', '') . ':' . self::str($server, 'port', '') . ' · ' . strtoupper(self::str($server, 'encryption', ''));
        if (($server['verify_tls'] ?? true) === false) {
            $label .= ' · ' . t('setup.mail.self_signed_short');
        }

        return $label;
    }

    // ------------------------------------------------------------ 6. Lock

    private function lock(Request $request): Response
    {
        if (!$request->isPost()) {
            return $this->render(6, []);
        }
        if ($this->done() < 5 || !is_file(Paths::configFile())) {
            return $this->back(6, t('setup.lock.incomplete'));
        }
        try {
            $content = 'installed_at=' . gmdate('Y-m-d\TH:i:s\Z') . "\nversion=" . Version::current() . "\n";
            if (@file_put_contents(Paths::installLock(), $content, LOCK_EX) === false) {
                throw new RuntimeException('Cannot write install.lock');
            }
        } catch (Throwable $e) {
            Logger::error('Setup could not lock: ' . $e->getMessage());

            return $this->back(6, t('setup.lock.error'));
        }

        unset($_SESSION[self::STATE]);
        Session::regenerate();
        Csrf::rotate();
        Session::flash('notice', t('setup.lock.done'));
        Logger::info('Setup completed', ['version' => Version::current()]);

        return Response::redirect('/');
    }

    // ------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    private function state(): array
    {
        $state = $_SESSION[self::STATE] ?? [];

        return is_array($state) ? $state : [];
    }

    /** @return array<string, mixed> */
    private function section(string $key): array
    {
        $value = $this->state()[$key] ?? [];

        return is_array($value) ? $value : [];
    }

    private function done(): int
    {
        $done = $this->state()['done'] ?? 0;

        return is_int($done) ? $done : 0;
    }

    private function put(string $key, mixed $value): void
    {
        $_SESSION[self::STATE][$key] = $value;
    }

    /** Progress cannot run ahead of a step whose values just changed. */
    private function truncate(int $done): void
    {
        $this->put('done', min($this->done(), $done));
    }

    private function complete(int $step, ?string $notice = null): Response
    {
        $this->put('done', $step);
        if ($notice !== null) {
            Session::flash('notice', $notice);
        }

        return Response::redirect(self::BASE . min($step + 1, self::STEPS));
    }

    private function back(int $step, string $error): Response
    {
        $this->truncate($step - 1);
        Session::flash('error', $error);

        return Response::redirect(self::BASE . $step);
    }

    /** @param array<string, mixed> $data */
    private function render(int $step, array $data): Response
    {
        $html = View::render('setup/step' . $step, $data + [
            'step' => $step,
            'steps' => self::STEPS,
            'title' => t('setup.step' . $step . '.title'),
            'error' => Session::flash('error'),
            'notice' => Session::flash('notice'),
        ], 'layouts/setup');

        return Response::html($html)->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    /** @param array<array-key, mixed> $data */
    private static function str(array $data, string $key, string $default): string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }
}
