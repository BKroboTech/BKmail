<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Clock;
use App\Core\Database;
use App\Http\Cookies;
use App\Http\Request;
use App\Http\Session;
use App\Models\UserPrefs;
use App\Setup\MailServerTester;
use App\Setup\MailSettings;

/**
 * Sign-in, sign-out and "keep me signed in" (SPEC §5, §6). The mail server is the
 * only judge of a password: BKmail has no accounts of its own.
 *
 * Remembered devices: the cookie holds a random 32-byte token; the database holds
 * its SHA-256 hash and the mail password encrypted with a key derived from the
 * token and the application key. The token is replaced on every use and the
 * device stays trusted for 30 days after its last use.
 *
 * @phpstan-type Result array{status: 'ok'|'missing'|'invalid'|'locked'|'unavailable'|'limit', retry: int}
 * @phpstan-import-type Server from MailServerTester
 */
final class Authenticator
{
    public const REMEMBER_COOKIE = 'bkm_remember';
    public const REMEMBER_DAYS = 30;
    public const MAX_PASSWORD = 1024;
    public const NOTICE_FLASH = 'login_notice';

    private bool $resolved = false;
    private ?string $user = null;

    public function __construct(private MailServerTester $tester, private ?Database $db = null)
    {
    }

    /** The signed-in address for this request, restoring a remembered device if needed. */
    public function user(Request $request): ?string
    {
        if ($this->resolved) {
            return $this->user;
        }
        $this->resolved = true;
        $state = null;
        $known = SessionManager::peek();
        if ($known !== null) {
            $state = $this->prefs()->sessionState($known);
            SessionManager::setTimeout($state['timeout']);
        }
        $email = SessionManager::email($request);
        if ($email !== null && $state !== null && !$this->stillValid($email, $state['epoch'])) {
            $email = SessionManager::dropActive($request->isHttps());
        }
        $timedOut = SessionManager::takeTimedOut();
        if ($email === null && $timedOut !== null) {
            $this->audit()->record(AuditLog::TIMEOUT, $timedOut, $request);
            Session::flash(self::NOTICE_FLASH, 'timeout');
        }
        if ($email === null && $request->cookie(Cookies::name(self::REMEMBER_COOKIE, $request->isHttps())) !== null) {
            $email = $this->resume($request);
        }

        return $this->user = $email;
    }

    /** @return Result */
    public function attempt(Request $request, string $email, string $password, bool $remember): array
    {
        $email = mb_strtolower(trim($email));
        $failure = $this->check($request, $email, $password);
        if ($failure !== null) {
            return $failure;
        }
        $device = $remember ? $this->remember($request, $email, $password) : null;
        $this->startSession($request, $email, $password, $device);
        $this->audit()->record(AuditLog::LOGIN_OK, $email, $request);
        $this->resolved = true;
        $this->user = $email;

        return ['status' => 'ok', 'retry' => 0];
    }

    /**
     * Signs a further account in next to the active one (SPEC §9F). It lasts as
     * long as this browser session; only the first account can be remembered.
     *
     * @return Result
     */
    public function addAccount(Request $request, string $email, string $password): array
    {
        $email = mb_strtolower(trim($email));
        if (in_array($email, SessionManager::accounts(), true)) {
            SessionManager::switchTo($email);
            $this->user = $email;

            return ['status' => 'ok', 'retry' => 0];
        }
        if (count(SessionManager::accounts()) >= SessionManager::MAX_ACCOUNTS) {
            return ['status' => 'limit', 'retry' => 0];
        }
        $failure = $this->check($request, $email, $password);
        if ($failure !== null) {
            return $failure;
        }
        $state = $this->prefs()->sessionState($email);
        if (!SessionManager::addAccount($request, $email, $password, $state['timeout'], $state['epoch'])) {
            return ['status' => 'unavailable', 'retry' => 0];
        }
        $this->audit()->record(AuditLog::LOGIN_OK, $email, $request);
        $this->user = $email;

        return ['status' => 'ok', 'retry' => 0];
    }

    /** Makes another signed-in account the active one. */
    public function switchAccount(string $email): bool
    {
        if (!SessionManager::switchTo(mb_strtolower($email))) {
            return false;
        }
        $this->user = mb_strtolower($email);

        return true;
    }

    /**
     * Rate limit, address check and mail-server check shared by sign-in and adding an account.
     *
     * @return Result|null the failure, or null when the password is right
     */
    private function check(Request $request, string $email, string $password): ?array
    {
        if ($email === '' || $password === '') {
            return ['status' => 'missing', 'retry' => 0];
        }
        $ip = $request->ip();
        $limiter = new RateLimiter($this->db());
        $wait = $limiter->retryAfter($ip, $email);
        if ($wait > 0) {
            $this->audit()->record(AuditLog::LOGIN_LOCKED, $email, $request);

            return ['status' => 'locked', 'retry' => $wait];
        }

        $allowed = strlen($password) <= self::MAX_PASSWORD
            && MailSettings::isAllowedAddress($email, $this->allowedDomains());
        $result = $allowed ? $this->tester->imap(App::imapServer(), $email, $password) : 'auth';

        if ($result === 'connect') {
            return ['status' => 'unavailable', 'retry' => 0];
        }
        if ($result !== 'ok') {
            $limiter->hit($ip, $email, false);
            $this->audit()->record(AuditLog::LOGIN_FAILED, $email, $request);
            $wait = $limiter->retryAfter($ip, $email);

            return $wait > 0 ? ['status' => 'locked', 'retry' => $wait] : ['status' => 'invalid', 'retry' => 0];
        }
        $limiter->hit($ip, $email, true);

        return null;
    }

    /**
     * Signed-in addresses of this browser session, the active one first.
     *
     * @return list<string>
     */
    public function accounts(): array
    {
        return SessionManager::accounts();
    }

    /** Signs the active account out; returns the account that takes over, or null when none is left. */
    public function logout(Request $request): ?string
    {
        $email = SessionManager::email($request);
        $token = $this->rememberToken($request);
        if ($token !== null) {
            $this->db()->execute(
                'DELETE FROM ' . $this->db()->table('remember_tokens') . ' WHERE token_hash = ?',
                [hash('sha256', $token)]
            );
            Cookies::forget(self::REMEMBER_COOKIE, $request->isHttps());
        }
        $next = SessionManager::dropActive($request->isHttps());
        if ($email !== null) {
            $this->audit()->record(AuditLog::LOGOUT, $email, $request);
        }
        $this->user = $next;
        if ($next === null) {
            Session::flash(self::NOTICE_FLASH, 'logged_out');
        }

        return $next;
    }

    /** Signs in from a remembered device; the mail server checks the stored password again. */
    private function resume(Request $request): ?string
    {
        $https = $request->isHttps();
        $token = $this->rememberToken($request);
        $table = $this->db()->table('remember_tokens');
        $row = $token === null ? null : $this->db()->first(
            "SELECT id, email, secret, expires_at FROM {$table} WHERE token_hash = ?",
            [hash('sha256', $token)]
        );
        $expires = is_string($row['expires_at'] ?? null) ? strtotime($row['expires_at'] . ' UTC') : false;
        if ($token === null || $row === null || $expires === false || $expires <= Clock::now()) {
            if ($row !== null) {
                $this->db()->execute("DELETE FROM {$table} WHERE id = ?", [$row['id']]);
            }
            Cookies::forget(self::REMEMBER_COOKIE, $https);

            return null;
        }

        $email = (string) $row['email'];
        $password = is_string($row['secret']) ? Crypto::decrypt($row['secret'], self::rememberKey($token)) : null;
        $result = $password === null || !MailSettings::isAllowedAddress($email, $this->allowedDomains())
            ? 'auth'
            : $this->tester->imap(App::imapServer(), $email, $password);
        if ($result === 'connect') {
            return null;
        }
        if ($result !== 'ok' || $password === null) {
            $this->db()->execute("DELETE FROM {$table} WHERE id = ?", [$row['id']]);
            Cookies::forget(self::REMEMBER_COOKIE, $https);
            $this->audit()->record(AuditLog::LOGIN_FAILED, $email, $request);

            return null;
        }

        $this->startSession($request, $email, $password, (int) $row['id']);
        $this->remember($request, $email, $password, Clock::now() + self::REMEMBER_DAYS * 86400, (int) $row['id']);
        $this->audit()->record(AuditLog::LOGIN_REMEMBERED, $email, $request);

        return $email;
    }

    /**
     * Remembered devices of a mailbox, most recently used first (SPEC §8.6).
     *
     * @return list<array{id: int, label: ?string, name: ?string, used: int, added: int, expires: int, current: bool}>
     */
    public function devices(string $email): array
    {
        $rows = $this->db()->all(
            'SELECT id, device_label, name, last_used_at, created_at, expires_at FROM ' . $this->db()->table('remember_tokens')
            . ' WHERE email = ? AND expires_at > ? ORDER BY last_used_at DESC, id DESC',
            [$email, Clock::sql()]
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'label' => is_string($row['device_label']) ? $row['device_label'] : null,
            'name' => is_string($row['name']) && $row['name'] !== '' ? $row['name'] : null,
            'used' => is_string($row['last_used_at']) ? (int) strtotime($row['last_used_at'] . ' UTC') : 0,
            'added' => is_string($row['created_at']) ? (int) strtotime($row['created_at'] . ' UTC') : 0,
            'expires' => is_string($row['expires_at']) ? (int) strtotime($row['expires_at'] . ' UTC') : 0,
            'current' => (int) $row['id'] === SessionManager::device(),
        ], $rows);
    }

    /** Forgets one device; its open session ends on that device's next request. */
    public function removeDevice(Request $request, string $email, int $id): bool
    {
        $table = $this->db()->table('remember_tokens');
        if ($this->db()->first("SELECT id FROM {$table} WHERE id = ? AND email = ?", [$id, $email]) === null) {
            return false;
        }
        $this->db()->execute("DELETE FROM {$table} WHERE id = ? AND email = ?", [$id, $email]);
        $this->audit()->record(AuditLog::DEVICE_REMOVED, $email, $request);

        return true;
    }

    /** Gives a trusted device a name of the owner's choosing; an empty name goes back to the browser label. */
    public function renameDevice(string $email, int $id, string $name): bool
    {
        $name = mb_substr(trim((string) preg_replace('/[\\x00-\\x1F\\x7F]+/u', ' ', $name)), 0, 60);
        $table = $this->db()->table('remember_tokens');
        if ($this->db()->first("SELECT id FROM {$table} WHERE id = ? AND email = ?", [$id, $email]) === null) {
            return false;
        }
        $this->db()->execute("UPDATE {$table} SET name = ? WHERE id = ? AND email = ?", [$name === '' ? null : $name, $id, $email]);

        return true;
    }

    /** Ends every session of the mailbox, this one included, and forgets all devices. */
    public function closeAllSessions(Request $request, string $email): void
    {
        $this->prefs()->bumpSessionEpoch($email);
        $this->db()->execute('DELETE FROM ' . $this->db()->table('remember_tokens') . ' WHERE email = ?', [$email]);
        Cookies::forget(self::REMEMBER_COOKIE, $request->isHttps());
        $this->user = SessionManager::dropActive($request->isHttps());
        $this->audit()->record(AuditLog::SESSIONS_CLOSED, $email, $request);
        if ($this->user === null) {
            Session::flash(self::NOTICE_FLASH, 'logged_out');
        }
    }

    private function startSession(Request $request, string $email, string $password, ?int $device): void
    {
        $state = $this->prefs()->sessionState($email);
        SessionManager::login($email, $password, $request->isHttps(), $state['timeout'], $state['epoch'], $device);
    }

    /** False after "sign out everywhere" or when the session's remembered device was removed. */
    private function stillValid(string $email, int $epoch): bool
    {
        if (SessionManager::epoch() !== $epoch) {
            return false;
        }
        $device = SessionManager::device();

        return $device === null || $this->db()->first(
            'SELECT id FROM ' . $this->db()->table('remember_tokens') . ' WHERE id = ? AND email = ?',
            [$device, $email]
        ) !== null;
    }

    private function prefs(): UserPrefs
    {
        return new UserPrefs($this->db());
    }

    /** Issues a new device token (replaces the token of row $id when given) and returns the row id. */
    private function remember(Request $request, string $email, string $password, ?int $expires = null, ?int $id = null): int
    {
        $token = random_bytes(32);
        $hash = hash('sha256', $token);
        $secret = Crypto::encrypt($password, self::rememberKey($token));
        $now = Clock::now();
        $expires ??= $now + self::REMEMBER_DAYS * 86400;
        $table = $this->db()->table('remember_tokens');
        if ($id !== null) {
            $this->db()->execute(
                "UPDATE {$table} SET token_hash = ?, secret = ?, last_used_at = ?, expires_at = ? WHERE id = ?",
                [$hash, $secret, Clock::sql($now), Clock::sql($expires), $id]
            );
        } else {
            $this->db()->execute(
                "INSERT INTO {$table} (email, token_hash, secret, device_label, expires_at, last_used_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$email, $hash, $secret, mb_substr($request->userAgent(), 0, 120) ?: null, Clock::sql($expires), Clock::sql($now), Clock::sql($now)]
            );
        }
        Cookies::set(self::REMEMBER_COOKIE, Crypto::b64encode($token), $expires, $request->isHttps());
        if ($id !== null) {
            return $id;
        }
        $this->audit()->record(AuditLog::DEVICE_ADDED, $email, $request);

        return (int) ($this->db()->first("SELECT id FROM {$table} WHERE token_hash = ?", [$hash])['id'] ?? 0);
    }

    private function rememberToken(Request $request): ?string
    {
        $value = $request->cookie(Cookies::name(self::REMEMBER_COOKIE, $request->isHttps()));
        $token = $value === null ? null : Crypto::b64decode($value);

        return $token !== null && strlen($token) === 32 ? $token : null;
    }

    private static function rememberKey(string $token): string
    {
        return Crypto::deriveKey(Crypto::masterKey(), 'remember:' . $token);
    }

    /** @return list<string> */
    private function allowedDomains(): array
    {
        $domains = App::config()->get('mail.allowed_domains');

        return is_array($domains) ? array_values(array_filter($domains, 'is_string')) : [];
    }

    private function db(): Database
    {
        return $this->db ??= App::db();
    }

    private function audit(): AuditLog
    {
        return new AuditLog($this->db());
    }
}
