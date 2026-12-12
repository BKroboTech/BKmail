<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Builds the one-line preview of the message list from the headers and the
 * first bytes of the body (it may be cut anywhere). Prefers text/plain,
 * falls back to text/html with the markup removed.
 */
final class MessagePreview
{
    public const LENGTH = 160;
    private const MAX_DEPTH = 4;

    /** @param array<string, string> $headers parsed with MailHeader::parse() */
    public static function from(array $headers, string $body): string
    {
        $text = self::part($headers, $body, 0);

        return self::clean($text ?? '');
    }

    /** @param array<string, string> $headers */
    public static function hasAttachment(array $headers): bool
    {
        $type = MailHeader::contentType($headers['content-type'] ?? 'text/plain')['type'];

        return $type === 'multipart/mixed'
            || str_starts_with($type, 'application/')
            || stripos($headers['content-disposition'] ?? '', 'attachment') === 0;
    }

    /** @param array<string, string> $headers */
    private static function part(array $headers, string $body, int $depth): ?string
    {
        $ct = MailHeader::contentType($headers['content-type'] ?? 'text/plain');
        $type = $ct['type'];
        if (str_starts_with($type, 'multipart/')) {
            $boundary = $ct['params']['boundary'] ?? '';
            if ($boundary === '' || $depth >= self::MAX_DEPTH) {
                return null;
            }
            $html = null;
            foreach (self::split($body, $boundary) as [$partHeaders, $partBody]) {
                $partType = MailHeader::contentType($partHeaders['content-type'] ?? 'text/plain')['type'];
                if (stripos($partHeaders['content-disposition'] ?? '', 'attachment') === 0) {
                    continue;
                }
                if ($partType === 'text/plain') {
                    return self::decodeBody($partHeaders, $partBody);
                }
                $found = $partType === 'text/html' || str_starts_with($partType, 'multipart/')
                    ? self::part($partHeaders, $partBody, $depth + 1)
                    : null;
                if ($found !== null && trim($found) !== '') {
                    if ($partType === 'text/html') {
                        $html ??= $found;
                    } else {
                        return $found;
                    }
                }
            }

            return $html;
        }
        if ($type === 'text/plain') {
            return self::decodeBody($headers, $body);
        }
        if ($type === 'text/html') {
            return self::htmlToText(self::decodeBody($headers, $body));
        }

        return null;
    }

    /** @return list<array{0: array<string, string>, 1: string}> */
    private static function split(string $body, string $boundary): array
    {
        $chunks = preg_split('/^--' . preg_quote($boundary, '/') . '(?:--)?[ \t]*\r?$/m', $body) ?: [];
        array_shift($chunks); // preamble
        $parts = [];
        foreach ($chunks as $chunk) {
            $chunk = ltrim($chunk, "\r\n");
            $split = preg_split("/\r?\n\r?\n/", $chunk, 2) ?: [''];
            $parts[] = [MailHeader::parse($split[0]), $split[1] ?? ''];
        }

        return $parts;
    }

    /** @param array<string, string> $headers */
    private static function decodeBody(array $headers, string $body): string
    {
        $encoding = strtolower(trim($headers['content-transfer-encoding'] ?? ''));
        if ($encoding === 'base64') {
            $clean = (string) preg_replace('/[^A-Za-z0-9+\/=]/', '', $body);
            $body = (string) base64_decode(substr($clean, 0, intdiv(strlen($clean), 4) * 4), false);
        } elseif ($encoding === 'quoted-printable') {
            $body = quoted_printable_decode((string) preg_replace('/=[0-9A-Fa-f]?$/', '', $body));
        }
        $ct = MailHeader::contentType($headers['content-type'] ?? 'text/plain');

        return MailHeader::toUtf8($body, $ct['params']['charset'] ?? null);
    }

    private static function htmlToText(string $html): string
    {
        $html = (string) preg_replace('#<(style|script|head|title)\b[^>]*>.*?(</\1>|$)#is', ' ', $html);
        $html = (string) preg_replace('#<(br|/p|/div|/li|/tr|/h[1-6])\b[^>]*>#i', ' ', $html);
        $text = strip_tags((string) preg_replace('/<[^>]*$/', '', $html));

        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function clean(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        // Drop quoted replies and signature separators from the preview.
        $lines = array_filter(
            preg_split('/\R/u', $text) ?: [],
            static fn (string $line): bool => !str_starts_with(ltrim($line), '>')
        );
        $text = trim((string) preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', implode(' ', $lines)));
        if (mb_strlen($text) > self::LENGTH) {
            $text = rtrim(mb_substr($text, 0, self::LENGTH - 1)) . '…';
        }

        return $text;
    }
}
