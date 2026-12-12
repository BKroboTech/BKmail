<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Current Unix time. Tests freeze it to check timeouts and lockouts.
 */
final class Clock
{
    private static ?int $frozen = null;

    public static function now(): int
    {
        return self::$frozen ?? time();
    }

    public static function freeze(?int $timestamp): void
    {
        self::$frozen = $timestamp;
    }

    public static function advance(int $seconds): void
    {
        self::$frozen = self::now() + $seconds;
    }

    /** UTC "Y-m-d H:i:s" for the database. */
    public static function sql(?int $timestamp = null): string
    {
        return gmdate('Y-m-d H:i:s', $timestamp ?? self::now());
    }
}
