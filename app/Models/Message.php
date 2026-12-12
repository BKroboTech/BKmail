<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\MailHeader;
use App\Services\MimeParser;

/**
 * An opened message (SPEC §8.3): headers, the chosen bodies, attachments and the
 * inline (cid:) images, parsed from the raw source. Nothing of it is stored.
 */
final class Message
{
    /** @var list<Attachment> */
    public array $attachments = [];
    /** @var array<string, MimePart> content id → inline image part */
    public array $inline = [];
    public ?string $html = null;
    public ?string $text = null;

    /**
     * @param array{name: string, email: string} $from
     * @param list<array{name: string, email: string}> $to
     * @param list<array{name: string, email: string}> $cc
     * @param list<array{name: string, email: string}> $replyTo
     */
    private function __construct(
        public readonly int $uid,
        public readonly MimePart $root,
        public readonly string $subject,
        public readonly array $from,
        public readonly array $to,
        public readonly array $cc,
        public readonly array $replyTo,
        public readonly int $date,
        public bool $seen,
        public bool $flagged,
    ) {
    }

    /** @param int $internalDate arrival time; used when the Date header is missing or broken */
    public static function fromRaw(int $uid, string $raw, bool $seen, bool $flagged, int $internalDate): self
    {
        $root = MimeParser::parse($raw);
        $h = $root->headers;
        $date = isset($h['date']) ? strtotime((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $h['date'])) : false;
        $message = new self(
            $uid,
            $root,
            trim(MailHeader::decode($h['subject'] ?? '')),
            MailHeader::address($h['from'] ?? ($h['sender'] ?? '')),
            MailHeader::addresses($h['to'] ?? ''),
            MailHeader::addresses($h['cc'] ?? ''),
            MailHeader::addresses($h['reply-to'] ?? ''),
            $date !== false && $date > 0 ? $date : $internalDate,
            $seen,
            $flagged,
        );
        $leftovers = [];
        $message->walk($root, $leftovers);
        $message->finish($leftovers);

        return $message;
    }

    public function part(string $id): ?MimePart
    {
        return $this->root->find($id);
    }

    public function attachment(string $part): ?Attachment
    {
        foreach ($this->attachments as $attachment) {
            if ($attachment->part === $part) {
                return $attachment;
            }
        }

        return null;
    }

    /** Both an HTML and a plain text version exist (SPEC §8.3: switch between them). */
    public function hasBothBodies(): bool
    {
        return $this->html !== null && $this->text !== null;
    }

    /** @param list<MimePart> $leftovers parts that are not a body */
    private function walk(MimePart $part, array &$leftovers): void
    {
        if ($part->type === 'multipart/alternative') {
            // Later alternatives are richer; take the last HTML and the first text.
            foreach ($part->children as $child) {
                if ($child->isAttachment()) {
                    $leftovers[] = $child;
                } elseif ($child->type === 'text/html' || $child->type === 'text/plain' || $child->isMultipart()) {
                    if ($child->type === 'text/html') {
                        $this->html = $child->text();
                    } elseif ($child->type === 'text/plain') {
                        $this->text ??= $child->text();
                    } else {
                        $html = $this->html;
                        $this->html = null;
                        $this->walk($child, $leftovers);
                        $this->html ??= $html;
                    }
                } else {
                    $leftovers[] = $child;
                }
            }

            return;
        }
        if ($part->type === 'multipart/related') {
            $start = trim($part->params['start'] ?? '', '<> ');
            $main = null;
            foreach ($part->children as $child) {
                if ($start !== '' && $child->contentId === $start) {
                    $main = $child;
                }
            }
            $main ??= $part->children[0] ?? null;
            foreach ($part->children as $child) {
                if ($child === $main) {
                    $this->walk($child, $leftovers);
                } else {
                    $leftovers[] = $child;
                }
            }

            return;
        }
        if ($part->isMultipart()) {
            foreach ($part->children as $child) {
                $this->walk($child, $leftovers);
            }

            return;
        }
        if (!$part->isAttachment() && $part->filename === null) {
            if ($part->type === 'text/html' && $this->html === null) {
                $this->html = $part->text();

                return;
            }
            if ($part->type === 'text/plain') {
                $text = $part->text();
                $this->text = $this->text === null ? $text : $this->text . "\n\n" . $text;

                return;
            }
        }
        $leftovers[] = $part;
    }

    /** @param list<MimePart> $leftovers */
    private function finish(array $leftovers): void
    {
        $index = 0;
        foreach ($leftovers as $part) {
            if ($part->isMultipart()) {
                continue;
            }
            $referenced = $part->contentId !== null && $this->html !== null
                && stripos($this->html, 'cid:' . $part->contentId) !== false;
            if ($referenced && str_starts_with($part->type, 'image/')) {
                $this->inline[$part->contentId] = $part;
                continue;
            }
            $this->attachments[] = Attachment::fromPart($part, ++$index);
        }
    }
}
