<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Minimal file logger: storage/logs/app-YYYY-MM-DD.log. Technical details go here,
 * never to the user (SPEC §5). E-mail addresses are masked ("i***@ornek.com") and
 * values MySQL quotes in constraint errors are removed, so logs hold no mail
 * addresses in clear text. Never pass passwords or mail content to it.
 */
final class Logger
{
    private const EMAIL = '/([A-Za-z0-9._%+\-]+)@([A-Za-z0-9.\-]+\.[A-Za-z]{2,})/';

    /** @param array<string, mixed> $context */
    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function warning(string $message, array $context = []): void
    {
        self::write('WARNING', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    /** "info@ornek.com" → "i***@ornek.com". The domain stays readable for debugging. */
    public static function maskEmail(string $email): string
    {
        return (string) preg_replace_callback(
            self::EMAIL,
            static fn (array $m): string => mb_substr($m[1], 0, 1) . '***@' . strtolower($m[2]),
            $email
        );
    }

    /** Masks e-mail addresses and drops values quoted in MySQL errors. */
    public static function redact(string $text): string
    {
        $text = self::maskEmail($text);

        return (string) preg_replace("/(Duplicate entry|Incorrect \\w+ value:?) '[^']*'/i", "$1 '[value]'", $text);
    }

    /** @param array<string, mixed> $context */
    private static function write(string $level, string $message, array $context): void
    {
        $message = str_replace(["\r", "\n"], ' ', self::redact($message));
        $json = $context === [] ? '' : ' ' . self::redact((string) json_encode(
            $context,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
        ));
        $dir = Paths::storage('logs');
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            error_log('[BKmail] ' . $level . ': ' . $message . $json);

            return;
        }
        $line = sprintf("[%s] %s: %s%s\n", gmdate('Y-m-d\TH:i:s\Z'), $level, $message, $json);
        @file_put_contents($dir . '/app-' . gmdate('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }
}
