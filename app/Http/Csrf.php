<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Synchronizer-token CSRF protection bound to the session (SPEC §6).
 */
final class Csrf
{
    public const FIELD = '_csrf';
    public const HEADER = 'HTTP_X_CSRF_TOKEN';
    private const SESSION_KEY = '_csrf_token';

    public static function token(): string
    {
        $token = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $token;
        }

        return $token;
    }

    public static function verify(?string $token): bool
    {
        $expected = $_SESSION[self::SESSION_KEY] ?? null;

        return is_string($expected) && $expected !== '' && is_string($token) && hash_equals($expected, $token);
    }

    /** Form field or, for AJAX requests, the X-CSRF-Token header. */
    public static function verifyRequest(Request $request): bool
    {
        return self::verify($request->input(self::FIELD) ?? $request->server(self::HEADER));
    }

    public static function rotate(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
    }
}
