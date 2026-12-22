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

if (!function_exists('theme_attr')) {
    /** data-theme attribute for <html> when the theme is not automatic. */
    function theme_attr(): string
    {
        $theme = App::theme();

        return $theme === 'auto' ? '' : ' data-theme="' . e($theme) . '"';
    }
}

if (!function_exists('icon')) {
    /** Inline stroke icon (24×24 grid), decorative (aria-hidden). */
    function icon(string $name, int $size = 24, float $stroke = 2): string
    {
        $paths = [
            'inbox' => '<path d="M3 13h5l2 3h4l2-3h5"></path><path d="M5 5h14l2 8v6H3v-6z"></path>',
            'folder' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>',
            'plus' => '<path d="M12 5v14M5 12h14"></path>',
            'star' => '<path d="M12 3l2.6 5.6 6 .7-4.5 4.1 1.2 6L12 16.5 6.7 19.4l1.2-6L3.4 9.3l6-.7z"></path>',
            'settings' => '<circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.8 1.2V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-2.8-1.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1A1.7 1.7 0 0 0 3.3 14H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.2-2.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1A1.7 1.7 0 0 0 10 3.1V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 2.8 1.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V10a1.7 1.7 0 0 0 1.6 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"></path>',
            'refresh' => '<path d="M20 11a8 8 0 1 0-2.3 5.7"></path><path d="M20 4v7h-7"></path>',
            'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M8 3v4M16 3v4M3 10h18"></path>',
            'monitor' => '<rect x="3" y="4" width="18" height="12" rx="2"></rect><path d="M8 20h8M12 16v4"></path>',
            'moon' => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"></path>',
            'sun' => '<circle cx="12" cy="12" r="4"></circle><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"></path>',
            'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><path d="M16 17l5-5-5-5M21 12H9"></path>',
            'clock' => '<circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path>',
            'back' => '<path d="M15 18l-6-6 6-6"></path>',
            'chevron' => '<path d="M9 6l6 6-6 6"></path>',
            'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 7l9 6 9-6"></path>',
            'mail-open' => '<path d="M3 10l9-6 9 6v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><path d="M3 10l9 6 9-6"></path>',
            'alert' => '<path d="M12 3l9.5 17h-19z"></path><path d="M12 10v4M12 17.5v.01"></path>',
            'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"></path>',
            'search' => '<circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.9-3.9"></path>',
            'clip' => '<path d="M20 11.5l-8.2 8.2a5 5 0 0 1-7.1-7.1l8.5-8.5a3.3 3.3 0 0 1 4.7 4.7l-8.5 8.5a1.7 1.7 0 0 1-2.4-2.4l7.8-7.8"></path>',
            'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"></path><path d="M14 6l4 4"></path>',
            'send' => '<path d="M21 3L10 14"></path><path d="M21 3l-7 18-4-7-7-4z"></path>',
            'archive' => '<rect x="3" y="4" width="18" height="5" rx="1"></rect><path d="M5 9v10h14V9M10 13h4"></path>',
            'more' => '<circle cx="5" cy="12" r="1"></circle><circle cx="12" cy="12" r="1"></circle><circle cx="19" cy="12" r="1"></circle>',
            'reply' => '<path d="M9 14L4 9l5-5"></path><path d="M4 9h10a6 6 0 0 1 6 6v4"></path>',
            'download' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"></path>',
            'code' => '<path d="M8 8l-5 4 5 4M16 8l5 4-5 4M14 5l-4 14"></path>',
            'print' => '<path d="M6 9V3h12v6"></path><rect x="3" y="9" width="18" height="8" rx="2"></rect><path d="M6 14h12v7H6z"></path>',
            'close' => '<path d="M6 6l12 12M18 6L6 18"></path>',
            'list' => '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"></path>',
            'link' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"></path>',
            'quote' => '<path d="M5 7h5v5H7l-2 4M14 7h5v5h-3l-2 4"></path>',
            'forward' => '<path d="M15 14l5-5-5-5"></path><path d="M20 9H10a6 6 0 0 0-6 6v4"></path>',
            'image-off' => '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 15l5-5 4 4 3-3 6 6M4 4l16 16"></path>',
        ];

        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'
            . $stroke . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . ($paths[$name] ?? '') . '</svg>';
    }
}

if (!function_exists('format_bytes')) {
    /** "248 KB", "1,2 MB" (decimal mark from the language file). */
    function format_bytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return t('size.bytes', ['count' => $bytes]);
        }
        $units = ['size.kb', 'size.mb', 'size.gb'];
        $value = $bytes / 1024;
        $unit = 0;
        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }
        $number = $value >= 10 ? (string) round($value) : number_format($value, 1, t('number.decimal'), '');

        return t($units[$unit], ['count' => $number]);
    }
}
