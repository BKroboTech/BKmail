<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Well-known filesystem locations. Code lives under the project root; config/ and
 * storage/ can be redirected (tests use temporary folders for them).
 */
final class Paths
{
    private static string $root = '';
    private static ?string $configDir = null;
    private static ?string $storageDir = null;

    public static function setRoot(string $root): void
    {
        self::$root = rtrim($root, '/\\');
        self::$configDir = null;
        self::$storageDir = null;
    }

    /** Redirects config/ and storage/ (null = default under the root). */
    public static function useDirs(?string $configDir, ?string $storageDir): void
    {
        self::$configDir = $configDir === null ? null : rtrim($configDir, '/\\');
        self::$storageDir = $storageDir === null ? null : rtrim($storageDir, '/\\');
    }

    public static function root(string $path = ''): string
    {
        return self::join(self::$root, $path);
    }

    public static function config(string $path = ''): string
    {
        return self::join(self::$configDir ?? self::root('config'), $path);
    }

    public static function storage(string $path = ''): string
    {
        return self::join(self::$storageDir ?? self::root('storage'), $path);
    }

    public static function configFile(): string
    {
        return self::config('config.php');
    }

    public static function installLock(): string
    {
        return self::storage('install.lock');
    }

    public static function migrations(): string
    {
        return self::root('database/migrations');
    }

    public static function isInstalled(): bool
    {
        return is_file(self::installLock()) && is_file(self::configFile());
    }

    private static function join(string $base, string $path): string
    {
        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }
}
