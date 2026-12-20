<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Http\Cookies;
use App\Http\Csrf;
use App\Http\Request;
use App\Http\Session;

/**
 * Signed-in state in the server-side session (SPEC §5).
 *
 * The mail password is kept in the session only encrypted, with a random
 * per-sign-in key that lives in a separate HttpOnly cookie: the session file
 * alone or the cookie alone cannot reveal it. After 30 minutes without a
 * request the session is signed out.
 */
final class SessionManager
{
    public const KEY_COOKIE = 'bkm_key';
    public const TIMEOUT = 1800;
    private const SLOT = 'auth';
    /** Other signed-in accounts of this browser session, by address (SPEC §9F). */
    private const OTHERS = 'accounts';
    public const MAX_ACCOUNTS = 5;

    private static ?string $timedOut = null;
    /** Key created by login() in this request; its cookie reaches the browser only with the response. */
    private static ?string $requestKey = null;

    /**
     * @param int $timeout idle seconds before the session ends
     * @param int $epoch the mailbox's session epoch at sign-in
     * @param int|null $device id of the remembered device this session belongs to
     */
    public static function login(string $email, string $password, bool $https, int $timeout = self::TIMEOUT, int $epoch = 0, ?int $device = null): void
    {
        Session::regenerate();
        Csrf::rotate();
        unset($_SESSION[self::OTHERS]);
        $key = Crypto::randomKey();
        $now = Clock::now();
        $_SESSION[self::SLOT] = [
            'email' => $email,
            'secret' => Crypto::encrypt($password, $key),
            'since' => $now,
            'seen' => $now,
            'timeout' => $timeout,
            'epoch' => $epoch,
            'device' => $device,
        ];
        Cookies::set(self::KEY_COOKIE, Crypto::b64encode($key), 0, $https);
        self::$requestKey = $key;
    }

    /** @return list<string> addresses signed in to this browser session, the active one first */
    public static function accounts(): array
    {
        $active = self::slot();
        if ($active === null) {
            return [];
        }
        $others = $_SESSION[self::OTHERS] ?? [];

        return array_merge([$active['email']], is_array($others) ? array_values(array_filter(array_keys($others), 'is_string')) : []);
    }

    /**
     * Signs a second account in next to the active one and makes it active. The
     * new password is encrypted with the key of the running session.
     *
     * @return bool false when there is no session key, or the account limit is reached
     */
    public static function addAccount(Request $request, string $email, string $password, int $timeout, int $epoch): bool
    {
        $key = self::key($request);
        $active = $_SESSION[self::SLOT] ?? null;
        if ($key === null || !is_array($active) || count(self::accounts()) >= self::MAX_ACCOUNTS) {
            return false;
        }
        $others = is_array($_SESSION[self::OTHERS] ?? null) ? $_SESSION[self::OTHERS] : [];
        $others[(string) $active['email']] = $active;
        unset($others[$email]);
        $_SESSION[self::OTHERS] = $others;
        $now = Clock::now();
        $_SESSION[self::SLOT] = [
            'email' => $email,
            'secret' => Crypto::encrypt($password, $key),
            'since' => $now,
            'seen' => $now,
            'timeout' => $timeout,
            'epoch' => $epoch,
            'device' => null,
        ];

        return true;
    }

    /** Makes another signed-in account the active one. */
    public static function switchTo(string $email): bool
    {
        $others = $_SESSION[self::OTHERS] ?? null;
        $active = $_SESSION[self::SLOT] ?? null;
        if (!is_array($others) || !is_array($others[$email] ?? null) || !is_array($active)) {
            return false;
        }
        $target = $others[$email];
        unset($others[$email]);
        $others[(string) $active['email']] = $active;
        $target['seen'] = Clock::now();
        $_SESSION[self::OTHERS] = $others;
        $_SESSION[self::SLOT] = $target;

        return true;
    }

    /**
     * Signs the active account out. Another signed-in account takes its place.
     *
     * @return string|null the account that is active now, null when none is left
     */
    public static function dropActive(bool $https): ?string
    {
        $others = $_SESSION[self::OTHERS] ?? null;
        if (!is_array($others) || $others === []) {
            self::logout($https);

            return null;
        }
        $next = array_key_first($others);
        $slot = $others[$next];
        unset($others[$next]);
        $slot['seen'] = Clock::now();
        $_SESSION[self::SLOT] = $slot;
        $_SESSION[self::OTHERS] = $others;
        Session::regenerate();
        Csrf::rotate();

        return (string) $next;
    }

    /** Address stored in the session, before any timeout or key check. */
    public static function peek(): ?string
    {
        return self::slot()['email'] ?? null;
    }

    public static function epoch(): int
    {
        $epoch = $_SESSION[self::SLOT]['epoch'] ?? 0;

        return is_int($epoch) ? $epoch : 0;
    }

    /** Id of the remembered device behind this session, or null. */
    public static function device(): ?int
    {
        $device = $_SESSION[self::SLOT]['device'] ?? null;

        return is_int($device) ? $device : null;
    }

    public static function setTimeout(int $seconds): void
    {
        if (self::slot() !== null) {
            $_SESSION[self::SLOT]['timeout'] = $seconds;
        }
    }

    /** Called at the start of every request. */
    public static function resetRequest(): void
    {
        self::$requestKey = null;
        self::$timedOut = null;
    }

    /**
     * The signed-in address, or null. Ends a session that was idle too long or
     * lost its key cookie, and refreshes the activity time otherwise.
     */
    public static function email(Request $request): ?string
    {
        $auth = self::slot();
        if ($auth === null) {
            return null;
        }
        $now = Clock::now();
        $timeout = $_SESSION[self::SLOT]['timeout'] ?? null;
        if ($now - $auth['seen'] > (is_int($timeout) ? $timeout : self::TIMEOUT)) {
            self::$timedOut = $auth['email'];
            self::clear($request->isHttps());

            return null;
        }
        if (self::key($request) === null) {
            self::clear($request->isHttps());

            return null;
        }
        $_SESSION[self::SLOT]['seen'] = $now;

        return $auth['email'];
    }

    /** The decrypted mail password of the signed-in user, or null. */
    public static function password(Request $request): ?string
    {
        $auth = self::slot();
        $key = self::key($request);
        if ($auth === null || $key === null) {
            return null;
        }

        return Crypto::decrypt($auth['secret'], $key);
    }

    /** Address of a session that has just timed out in this request, once. */
    public static function takeTimedOut(): ?string
    {
        $email = self::$timedOut;
        self::$timedOut = null;

        return $email;
    }

    public static function logout(bool $https): void
    {
        self::clear($https);
        Session::regenerate();
        Csrf::rotate();
    }

    private static function clear(bool $https): void
    {
        self::$requestKey = null;
        unset($_SESSION[self::SLOT], $_SESSION[self::OTHERS]);
        Cookies::forget(self::KEY_COOKIE, $https);
    }

    private static function key(Request $request): ?string
    {
        if (self::$requestKey !== null) {
            return self::$requestKey;
        }
        $value = $request->cookie(Cookies::name(self::KEY_COOKIE, $request->isHttps()));
        $key = $value === null ? null : Crypto::b64decode($value);

        return $key !== null && strlen($key) === Crypto::KEY_BYTES ? $key : null;
    }

    /** @return array{email: string, secret: string, since: int, seen: int}|null */
    private static function slot(): ?array
    {
        $auth = $_SESSION[self::SLOT] ?? null;
        if (
            !is_array($auth)
            || !is_string($auth['email'] ?? null)
            || !is_string($auth['secret'] ?? null)
            || !is_int($auth['since'] ?? null)
            || !is_int($auth['seen'] ?? null)
        ) {
            return null;
        }

        return ['email' => $auth['email'], 'secret' => $auth['secret'], 'since' => $auth['since'], 'seen' => $auth['seen']];
    }
}
