<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MimePart;

/**
 * Parses a raw RFC 5322 message into a MimePart tree (SPEC §8.3). Defensive:
 * missing boundaries, bare LF line ends and deep nesting are tolerated.
 */
final class MimeParser
{
    private const MAX_DEPTH = 12;

    public static function parse(string $raw): MimePart
    {
        return self::part($raw, '0', 0);
    }

    /** Removes base64 or quoted-printable transfer encoding; tolerates a cut body. */
    public static function decodeTransfer(string $encoding, string $body): string
    {
        $encoding = strtolower(trim($encoding));
        if ($encoding === 'base64') {
            $clean = rtrim((string) preg_replace('/[^A-Za-z0-9+\/=]/', '', $body), '=');
            if (strlen($clean) % 4 === 1) {
                $clean = substr($clean, 0, -1); // a cut body: drop the partial group
            }

            return (string) base64_decode($clean . str_repeat('=', (4 - strlen($clean) % 4) % 4), false);
        }
        if ($encoding === 'quoted-printable') {
            return quoted_printable_decode((string) preg_replace('/=[0-9A-Fa-f]?$/', '', $body));
        }

        return $body;
    }

    /**
     * Splits a message or part into its raw header block and body.
     *
     * @return array{0: string, 1: string}
     */
    public static function split(string $raw): array
    {
        if (preg_match('/^\r?\n/', $raw, $m) === 1) {
            return ['', substr($raw, strlen($m[0]))]; // a part without headers
        }
        if (preg_match("/\r?\n\r?\n/", $raw, $m, PREG_OFFSET_CAPTURE) === 1) {
            $at = (int) $m[0][1];

            return [substr($raw, 0, $at), substr($raw, $at + strlen($m[0][0]))];
        }

        return [$raw, ''];
    }

    private static function part(string $raw, string $id, int $depth): MimePart
    {
        [$head, $body] = self::split($raw);
        $headers = MailHeader::parse($head);
        $ct = MailHeader::contentType($headers['content-type'] ?? 'text/plain');
        $type = preg_match('#^[a-z0-9.+\-]+/[a-z0-9.+\-]+$#', $ct['type']) === 1 ? $ct['type'] : 'application/octet-stream';
        $disposition = MailHeader::contentType($headers['content-disposition'] ?? '');
        $dispositionType = in_array($disposition['type'], ['attachment', 'inline'], true) ? $disposition['type'] : '';
        $filename = MailHeader::param($disposition['params'], 'filename') ?? MailHeader::param($ct['params'], 'name');
        $filename = $filename !== null && trim($filename) !== '' ? trim($filename) : null;
        $contentId = isset($headers['content-id']) ? trim($headers['content-id'], " \t<>") : null;

        $children = [];
        $boundary = $ct['params']['boundary'] ?? '';
        if (str_starts_with($type, 'multipart/') && $boundary !== '' && $depth < self::MAX_DEPTH) {
            $prefix = $id === '0' ? '' : $id . '.';
            foreach (self::chunks($body, $boundary) as $n => $chunk) {
                $children[] = self::part($chunk, $prefix . ($n + 1), $depth + 1);
            }
            $body = '';
        } elseif (str_starts_with($type, 'multipart/')) {
            $type = 'text/plain'; // broken multipart: show it as text
        }

        return new MimePart($id, $headers, $type, $ct['params'], $dispositionType, $filename, $contentId !== '' ? $contentId : null, $body, $children);
    }

    /** @return list<string> */
    private static function chunks(string $body, string $boundary): array
    {
        $pattern = '/^--' . preg_quote($boundary, '/') . '(--)?[ \t]*\r?$/m';
        if (preg_match_all($pattern, $body, $lines, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
            return [];
        }
        $chunks = [];
        foreach ($lines as $i => $line) {
            if (($line[1][0] ?? '') === '--') {
                break; // closing delimiter; the epilogue is ignored
            }
            $start = $line[0][1] + strlen($line[0][0]);
            $end = isset($lines[$i + 1]) ? $lines[$i + 1][0][1] : strlen($body);
            $chunk = substr($body, $start, $end - $start);
            $chunk = (string) preg_replace('/^\r?\n/', '', $chunk);
            $chunks[] = (string) preg_replace('/\r?\n$/', '', $chunk);
        }

        return $chunks;
    }
}
