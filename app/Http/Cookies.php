<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Cookies set while handling a request. The kernel attaches them to the response.
 * Every cookie is HttpOnly and SameSite=Strict; over HTTPS it is Secure and carries
 * the "__Host-" prefix (bound to this host, path "/", SPEC §5).
 *
 * @phpstan-type Cookie array{name: string, value: string, expires: int, secure: bool}
 */
final class Cookies
{
    /** @var list<Cookie> */
    private static array $queue = [];

    public static function name(string $base, bool $https): string
    {
        return $https ? '__Host-' . $base : $base;
    }

    /** @param int $expires Unix time, 0 for a browser-session cookie */
    public static function set(string $base, string $value, int $expires, bool $https): void
    {
        self::$queue[] = ['name' => self::name($base, $https), 'value' => $value, 'expires' => $expires, 'secure' => $https];
    }

    public static function forget(string $base, bool $https): void
    {
        self::set($base, '', 1, $https);
    }

    /** @return list<Cookie> */
    public static function drain(): array
    {
        $queue = self::$queue;
        self::$queue = [];

        return $queue;
    }
}
