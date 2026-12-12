<?php

declare(strict_types=1);

namespace App\Core;

/**
 * The application version lives in a single place: the VERSION file (SPEC §14).
 */
final class Version
{
    public static function current(): string
    {
        $file = Paths::root('VERSION');
        $version = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return $version !== '' ? $version : '0.0.0';
    }
}
