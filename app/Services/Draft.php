<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Message;

/**
 * A draft as a message in the Drafts folder (SPEC §8.4): builds its MIME source
 * and reads the compose state back from it. The state (fields as typed, mode and
 * the original message) travels in X-BKmail-Compose, the identity of the draft
 * across its versions in X-BKmail-Draft.
 */
final class Draft
{
    public const KEY_HEADER = 'X-BKmail-Draft';
    public const STATE_HEADER = 'X-BKmail-Compose';

    public static function newKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function validKey(string $key): bool
    {
        return preg_match('/^[a-f0-9]{32}$/', $key) === 1;
    }

    /**
     * @param array{to: string, cc: string, bcc: string, subject: string, quote: bool, forward_parts: list<string>} $form
     * @param array{mode: string, folder: string, uid: int} $context
     * @param list<array{name: string, type: string, bytes: string}> $attachments
     */
    public static function build(string $key, string $from, array $form, array $context, string $html, string $text, array $attachments, int $now): string
    {
        $state = $context + [
            'to' => $form['to'], 'cc' => $form['cc'], 'bcc' => $form['bcc'],
            'quote' => $form['quote'], 'forward_parts' => $form['forward_parts'],
        ];
        $domain = substr((string) strrchr($from, '@'), 1);
        $head = [
            'Date: ' . gmdate('D, d M Y H:i:s', $now) . ' +0000',
            'From: ' . $from,
        ];
        foreach (['To' => 'to', 'Cc' => 'cc', 'Bcc' => 'bcc'] as $name => $field) {
            $list = Compose::parse($form[$field])['valid'];
            if ($list !== []) {
                $head[] = $name . ': ' . implode(",\r\n ", array_map(self::address(...), $list));
            }
        }
        $head[] = 'Subject: ' . self::encode($form['subject']);
        $head[] = 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . ($domain !== '' ? $domain : 'localhost') . '>';
        $head[] = self::KEY_HEADER . ': ' . $key;
        $head[] = self::STATE_HEADER . ":\r\n " . implode("\r\n ", str_split(base64_encode((string) json_encode($state)), 76));
        $head[] = 'MIME-Version: 1.0';

        $alt = 'alt-' . bin2hex(random_bytes(12));
        $body = self::text('text/plain', $text, $alt) . self::text('text/html', $html, $alt) . '--' . $alt . "--\r\n";
        $altType = 'Content-Type: multipart/alternative; boundary="' . $alt . '"';
        if ($attachments === []) {
            return implode("\r\n", [...$head, $altType]) . "\r\n\r\n" . $body;
        }

        $mixed = 'mix-' . bin2hex(random_bytes(12));
        $out = implode("\r\n", [...$head, 'Content-Type: multipart/mixed; boundary="' . $mixed . '"']) . "\r\n\r\n"
            . '--' . $mixed . "\r\n" . $altType . "\r\n\r\n" . $body;
        foreach ($attachments as $file) {
            $name = (string) preg_replace('/[\x00-\x1F\x7F"\\\\\/]+/', '_', $file['name']);
            $type = preg_match('#^[\w.+-]+/[\w.+-]+$#', $file['type']) === 1 ? $file['type'] : 'application/octet-stream';
            if ($type === 'message/rfc822') {
                $type = 'application/octet-stream'; // may not be base64 encoded
            }
            $out .= '--' . $mixed . "\r\nContent-Type: " . $type
                . "\r\nContent-Disposition: attachment;\r\n filename*=UTF-8''" . rawurlencode($name)
                . "\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($file['bytes']), 76, "\r\n");
        }

        return $out . '--' . $mixed . "--\r\n";
    }

    public static function key(Message $message): string
    {
        $key = trim($message->root->headers[strtolower(self::KEY_HEADER)] ?? '');

        return self::validKey($key) ? $key : '';
    }

    /**
     * The compose state of a draft written by BKmail; null for other programs' drafts.
     *
     * @return array{mode: string, folder: string, uid: int, to: string, cc: string, bcc: string, quote: bool, forward_parts: list<string>}|null
     */
    public static function state(Message $message): ?array
    {
        $value = $message->root->headers[strtolower(self::STATE_HEADER)] ?? null;
        if ($value === null) {
            return null;
        }
        $data = json_decode((string) base64_decode((string) preg_replace('/\s+/', '', $value), true), true);
        if (!is_array($data)) {
            return null;
        }
        $string = static fn (string $k): string => is_string($data[$k] ?? null) ? $data[$k] : '';

        return [
            'mode' => in_array($string('mode'), Compose::MODES, true) ? $string('mode') : 'new',
            'folder' => $string('folder'),
            'uid' => is_int($data['uid'] ?? null) ? $data['uid'] : 0,
            'to' => $string('to'), 'cc' => $string('cc'), 'bcc' => $string('bcc'),
            'quote' => ($data['quote'] ?? true) !== false,
            'forward_parts' => array_values(array_filter(is_array($data['forward_parts'] ?? null) ? $data['forward_parts'] : [], 'is_string')),
        ];
    }

    private static function text(string $type, string $content, string $boundary): string
    {
        return '--' . $boundary . "\r\nContent-Type: " . $type . "; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($content), 76, "\r\n");
    }

    /** @param array{name: string, email: string} $address */
    private static function address(array $address): string
    {
        if ($address['name'] === '') {
            return $address['email'];
        }
        if (preg_match('/^[\x20-\x7E]*$/', $address['name']) === 1) {
            return '"' . addcslashes($address['name'], '"\\') . '" <' . $address['email'] . '>';
        }

        return self::encode($address['name']) . ' <' . $address['email'] . '>';
    }

    /** RFC 2047 encoded words, split on character boundaries. */
    private static function encode(string $value): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $value) === 1 && !str_contains($value, '=?')) {
            return $value;
        }

        return implode("\r\n ", array_map(
            static fn (string $chunk): string => '=?UTF-8?B?' . base64_encode($chunk) . '?=',
            array_map(static fn (array $chars): string => implode('', $chars), array_chunk(mb_str_split($value), 10))
        ));
    }
}
