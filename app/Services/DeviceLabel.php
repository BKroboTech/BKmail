<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Short human name of a browser from its User-Agent ("iPhone · Safari"), for the
 * device and sign-in lists (SPEC §8.6).
 */
final class DeviceLabel
{
    private const SYSTEMS = [
        'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows',
        'Macintosh' => 'Mac', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux',
    ];
    // Order matters: Chromium-based browsers also name Chrome and Safari.
    private const BROWSERS = [
        'Edg' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'FxiOS' => 'Firefox',
        'Firefox' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari',
    ];

    public static function of(?string $userAgent): string
    {
        $parts = array_filter([
            self::find(self::SYSTEMS, (string) $userAgent),
            self::find(self::BROWSERS, (string) $userAgent),
        ]);

        return $parts !== [] ? implode(' · ', $parts) : t('settings.device_unknown');
    }

    /** @param array<string, string> $names */
    private static function find(array $names, string $userAgent): ?string
    {
        foreach ($names as $needle => $name) {
            if (str_contains($userAgent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}
