<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Paths;

/**
 * Hardened PHP session (SPEC §5): own save path under storage/, strict mode,
 * Secure + HttpOnly + SameSite=Strict cookie, "__Host-" prefix over HTTPS.
 * The full SessionManager (encrypted mail password, timeouts) comes with sign-in.
 */
final class Session
{
    public const NAME = 'bkm_session';
    public const SECURE_NAME = '__Host-bkm_session';

    public static function name(bool $https): string
    {
        // "__Host-" cookies must be Secure, so plain-HTTP development uses the bare name.
        return $https ? self::SECURE_NAME : self::NAME;
    }

    public static function start(bool $https): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }
        $savePath = Paths::storage('sessions');
        if (!is_dir($savePath)) {
            @mkdir($savePath, 0700, true);
        }
        if (is_dir($savePath) && is_writable($savePath)) {
            session_save_path($savePath);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', '86400');
        session_name(self::name($https));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /** One-time message for the next page. Without $value it reads and clears. */
    public static function flash(string $key, ?string $value = null): ?string
    {
        if ($value !== null) {
            $_SESSION['_flash'][$key] = $value;

            return null;
        }
        $stored = $_SESSION['_flash'][$key] ?? null;
        unset($_SESSION['_flash'][$key]);

        return is_string($stored) ? $stored : null;
    }
}
