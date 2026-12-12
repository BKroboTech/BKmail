<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Version;
use App\Http\Csrf;

/*
 * Template helpers. Always escape output with e().
 */

if (!function_exists('e')) {
    function e(string|int|float|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('t')) {
    /** @param array<string, string|int|float> $params */
    function t(string $key, array $params = []): string
    {
        return App::i18n()->t($key, $params);
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="' . Csrf::FIELD . '" value="' . e(Csrf::token()) . '">';
    }
}

if (!function_exists('asset')) {
    /** Public asset URL with a cache-busting version parameter. */
    function asset(string $path): string
    {
        return '/assets/' . ltrim($path, '/') . '?v=' . rawurlencode(Version::current());
    }
}
