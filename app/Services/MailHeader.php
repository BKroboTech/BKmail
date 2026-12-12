<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Header decoding: unfolding, RFC 2047 encoded words, RFC 2231 parameters,
 * 8-bit legacy charsets and address lists (SPEC §13).
 */
final class MailHeader
{
    /** Fallback for raw 8-bit headers that are not UTF-8 (Turkish mail). */
    private const LEGACY_CHARSET = 'Windows-1254';

    /** @return array<string, string> lower-case name → raw (still encoded) value; first one wins */
    public static function parse(string $raw): array
    {
        $raw = (string) preg_replace("/\r?\n[ \t]+/", ' ', str_replace("\r\n", "\n", $raw));
        $headers = [];
        foreach (explode("\n", $raw) as $line) {
            $colon = strpos($line, ':');
            if ($colon === false || $colon === 0) {
                continue;
            }
            $name = strtolower(trim(substr($line, 0, $colon)));
            if (!isset($headers[$name])) {
                $headers[$name] = trim(substr($line, $colon + 1));
            }
        }

        return $headers;
    }

    /** Decodes encoded words and converts to valid UTF-8. */
    public static function decode(string $value): string
    {
        if (str_contains($value, '=?')) {
            // Adjacent encoded words are joined without the space between them (RFC 2047 §6.2).
            $value = (string) preg_replace('/(=\?[^?]+\?[bqBQ]\?[^?]*\?=)\s+(?==\?)/', '$1', $value);
            $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if ($decoded === false) {
                $decoded = mb_decode_mimeheader($value);
            }
            $value = $decoded;
        }

        return self::toUtf8($value);
    }

    public static function toUtf8(string $value, ?string $charset = null): string
    {
        $charset = $charset !== null ? strtoupper(trim($charset, " \t\"'")) : null;
        if ($charset !== null && $charset !== '' && !in_array($charset, ['UTF-8', 'UTF8', 'US-ASCII'], true)) {
            $converted = @iconv($charset, 'UTF-8//IGNORE', $value);
            if (is_string($converted)) {
                return $converted;
            }
        }
        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }
        if ($charset === 'UTF-8' || $charset === 'UTF8') {
            return mb_scrub($value, 'UTF-8'); // declared UTF-8, cut or damaged: keep it UTF-8
        }
        $converted = @iconv(self::LEGACY_CHARSET, 'UTF-8//IGNORE', $value);

        return is_string($converted) ? $converted : mb_scrub($value, 'UTF-8');
    }

    /**
     * First address of a From/To header: ['name' => ..., 'email' => ...].
     *
     * @return array{name: string, email: string}
     */
    public static function address(string $raw): array
    {
        $value = trim(self::decode($raw));
        if (preg_match('/^(.*?)<([^<>]*)>/s', $value, $m) === 1) {
            $name = trim($m[1]);
            $email = trim($m[2]);
        } else {
            $first = trim(explode(',', $value)[0]);
            $name = '';
            $email = $first;
        }
        if (strlen($name) >= 2 && $name[0] === '"' && str_ends_with($name, '"')) {
            $name = stripcslashes(substr($name, 1, -1));
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        return ['name' => $name === $email ? '' : $name, 'email' => mb_strtolower($email)];
    }

    /**
     * Every address of a To/Cc header; commas inside quotes or angle brackets do not split.
     *
     * @return list<array{name: string, email: string}>
     */
    public static function addresses(string $raw): array
    {
        $list = [];
        $current = '';
        $quoted = false;
        $angle = false;
        $length = strlen($raw);
        for ($i = 0; $i < $length; $i++) {
            $char = $raw[$i];
            if ($char === '\\' && $quoted && $i + 1 < $length) {
                $current .= $char . $raw[++$i];
                continue;
            }
            if ($char === '"') {
                $quoted = !$quoted;
            } elseif ($char === '<' && !$quoted) {
                $angle = true;
            } elseif ($char === '>' && !$quoted) {
                $angle = false;
            } elseif (($char === ',' || $char === ';') && !$quoted && !$angle) {
                $list[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $list[] = $current;
        $addresses = [];
        foreach ($list as $item) {
            if (trim($item) === '') {
                continue;
            }
            $address = self::address($item);
            if ($address['email'] !== '' || $address['name'] !== '') {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /**
     * A parameter of Content-Type / Content-Disposition, with RFC 2231 continuations
     * and charsets (filename*0*=utf-8''...) and RFC 2047 encoded words.
     *
     * @param array<string, string> $params from contentType()
     */
    public static function param(array $params, string $name): ?string
    {
        if (isset($params[$name . '*'])) {
            return self::rfc2231($params[$name . '*']);
        }
        if (isset($params[$name . '*0']) || isset($params[$name . '*0*'])) {
            $value = '';
            $encoded = isset($params[$name . '*0*']);
            for ($i = 0; $i < 100; $i++) {
                if (isset($params[$name . '*' . $i . '*'])) {
                    $value .= $params[$name . '*' . $i . '*'];
                } elseif (isset($params[$name . '*' . $i])) {
                    $value .= $params[$name . '*' . $i];
                } else {
                    break;
                }
            }

            return $encoded ? self::rfc2231($value) : self::decode($value);
        }

        return isset($params[$name]) ? self::decode($params[$name]) : null;
    }

    private static function rfc2231(string $value): string
    {
        $charset = null;
        if (preg_match("/^([^']*)'[^']*'(.*)$/s", $value, $m) === 1) {
            $charset = $m[1] !== '' ? $m[1] : null;
            $value = $m[2];
        }

        return self::toUtf8(rawurldecode($value), $charset);
    }

    /**
     * Splits "text/plain; charset=utf-8; boundary=..." into type and parameters.
     *
     * @return array{type: string, params: array<string, string>}
     */
    public static function contentType(string $value): array
    {
        $parts = explode(';', $value);
        $type = strtolower(trim((string) array_shift($parts)));
        $params = [];
        if (preg_match_all('/([a-z0-9*_\-]+)\s*=\s*("(?:[^"\\\\]|\\\\.)*"|[^;]*)/i', implode(';', $parts), $m, PREG_SET_ORDER) > 0) {
            foreach ($m as $match) {
                $params[strtolower($match[1])] = trim(trim($match[2]), '"');
            }
        }

        return ['type' => $type !== '' ? $type : 'text/plain', 'params' => $params];
    }
}
