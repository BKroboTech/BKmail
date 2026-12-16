<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DateFormat;
use App\Models\Message;

/**
 * The rules of new mail, reply, reply all and forward (SPEC §8.4): subjects,
 * recipients, quotes, thread headers and the address fields.
 */
final class Compose
{
    public const MODES = ['new', 'reply', 'reply_all', 'forward'];
    public const MAX_RECIPIENTS = 100;
    private const PREFIX = '/^\s*(re|ynt|fwd?|ilt|i̇lt|aw|wg|tr)\s*:\s*/iu';

    public static function subject(string $mode, string $original): string
    {
        if ($mode === 'new') {
            return $original;
        }
        $key = $mode === 'forward' ? 'compose.prefix.forward' : 'compose.prefix.reply';
        $prefix = t($key);
        if (preg_match(self::PREFIX, $original) === 1 && $mode !== 'forward') {
            return $original;
        }

        return $prefix . ' ' . ($original !== '' ? $original : t('mail.no_subject'));
    }

    /**
     * To and Cc of a reply; your own address never appears.
     *
     * @return array{to: list<array{name: string, email: string}>, cc: list<array{name: string, email: string}>}
     */
    public static function recipients(string $mode, Message $original, string $self): array
    {
        if ($mode !== 'reply' && $mode !== 'reply_all') {
            return ['to' => [], 'cc' => []];
        }
        $self = mb_strtolower($self);
        $to = $original->replyTo !== [] ? $original->replyTo : ($original->from['email'] !== '' ? [$original->from] : []);
        if ($original->from['email'] === $self && $original->replyTo === []) {
            $to = $original->to; // replying to your own sent mail goes to its recipients
        }
        $cc = $mode === 'reply_all' ? [...$original->to, ...$original->cc] : [];
        $seen = [$self => true];
        $unique = static function (array $list) use (&$seen): array {
            $out = [];
            foreach ($list as $address) {
                if ($address['email'] === '' || isset($seen[$address['email']])) {
                    continue;
                }
                $seen[$address['email']] = true;
                $out[] = $address;
            }

            return $out;
        };
        $to = $unique($to);

        return ['to' => $to, 'cc' => $unique($cc)];
    }

    /**
     * The quoted original, added under the new text when sending.
     *
     * @return array{html: string, text: string}
     */
    public static function quote(string $mode, Message $original): array
    {
        $sender = self::format($original->from['email'] !== '' ? [$original->from] : []);
        $date = DateFormat::long($original->date) . ' ' . DateFormat::clock($original->date);
        $body = $original->text ?? ($original->html !== null ? Sanitizer::toText($original->html) : '');
        $bodyHtml = $original->html !== null
            ? Sanitizer::html($original->html, $original->inline, true)
            : nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'), false);

        if ($mode === 'forward') {
            $lines = [
                t('compose.quote.forwarded'),
                t('reader.from') . ': ' . $sender,
                t('reader.date') . ': ' . $date,
                t('compose.subject') . ': ' . $original->subject,
                t('reader.to') . ': ' . self::format($original->to),
            ];
            if ($original->cc !== []) {
                $lines[] = t('reader.cc') . ': ' . self::format($original->cc);
            }
            $head = implode("\n", $lines);

            return [
                'html' => '<div class="bkmail-forward"><p>' . nl2br(htmlspecialchars($head, ENT_QUOTES, 'UTF-8'), false) . '</p>' . $bodyHtml . '</div>',
                'text' => $head . "\n\n" . $body,
            ];
        }
        $intro = t('compose.quote.wrote', ['date' => $date, 'sender' => $sender]);
        $quoted = implode("\n", array_map(static fn (string $line): string => '> ' . $line, preg_split('/\R/u', rtrim($body)) ?: []));

        return [
            'html' => '<p>' . htmlspecialchars($intro, ENT_QUOTES, 'UTF-8') . '</p><blockquote type="cite" style="margin:0 0 0 .8ex;border-left:2px solid #ccc;padding-left:1ex">' . $bodyHtml . '</blockquote>',
            'text' => $intro . "\n" . $quoted,
        ];
    }

    /**
     * In-Reply-To and References of a reply (RFC 5322 §3.6.4).
     *
     * @return array{inReplyTo: ?string, references: list<string>}
     */
    public static function thread(Message $original): array
    {
        $id = trim($original->root->headers['message-id'] ?? '');
        if (preg_match('/<[^<>\s]+>/', $id, $m) !== 1) {
            return ['inReplyTo' => null, 'references' => []];
        }
        preg_match_all('/<[^<>\s]+>/', $original->root->headers['references'] ?? '', $refs);
        $references = array_slice([...$refs[0], $m[0]], -20);

        return ['inReplyTo' => $m[0], 'references' => array_values(array_unique($references))];
    }

    /** @param list<array{name: string, email: string}> $list "Ayşe Yılmaz <ayse@ornek.com>, can@ornek.com" */
    public static function format(array $list): string
    {
        return implode(', ', array_map(static function (array $a): string {
            if ($a['name'] === '') {
                return $a['email'];
            }
            $name = preg_match('/[,;<>"@()]/', $a['name']) === 1 ? '"' . addcslashes($a['name'], '"\\') . '"' : $a['name'];

            return $name . ' <' . $a['email'] . '>';
        }, $list));
    }

    /**
     * Parses an address field as typed: valid addresses and what could not be read.
     *
     * @return array{valid: list<array{name: string, email: string}>, invalid: list<string>}
     */
    public static function parse(string $field): array
    {
        $field = str_replace(["\r", "\n", "\t"], ' ', $field);
        $valid = [];
        $invalid = [];
        foreach (MailHeader::addresses($field) as $address) {
            $email = $address['email'];
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || preg_match('/[\s<>]/', $email) === 1) {
                $invalid[] = $address['name'] !== '' ? $address['name'] . ' ' . $email : $email;
                continue;
            }
            $valid[] = ['name' => trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $address['name'])), 'email' => $email];
        }

        return ['valid' => $valid, 'invalid' => $invalid];
    }

    /** Line breaks and control characters never reach a header (header injection). */
    public static function cleanSubject(string $subject): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $subject)), 0, 400);
    }
}
