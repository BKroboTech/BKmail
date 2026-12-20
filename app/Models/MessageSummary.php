<?php

declare(strict_types=1);

namespace App\Models;

/**
 * One row of the message list (SPEC §8.2).
 */
final class MessageSummary
{
    public function __construct(
        public readonly int $uid,
        public readonly string $fromName,
        public readonly string $fromEmail,
        public readonly string $subject,
        public readonly string $preview,
        public readonly int $date,
        public bool $seen = false,
        public bool $flagged = false,
        public readonly bool $attachment = false,
        public readonly int $size = 0,
        public readonly string $to = '',
        public readonly string $cc = '',
        /** @var list<int> label ids (IMAP keywords BKL<id>) */
        public readonly array $labels = [],
    ) {
    }

    public function sender(): string
    {
        return $this->fromName !== '' ? $this->fromName : $this->fromEmail;
    }

    /** "Ayşe Yılmaz" → "AY", "udemy@ornek.com" → "U". */
    public function initials(): string
    {
        $source = $this->fromName !== '' ? $this->fromName : (string) strstr($this->fromEmail . '@', '@', true);
        $words = preg_split('/[\s._\-]+/u', trim($source), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $letters .= mb_substr($word, 0, 1);
        }

        return $letters !== '' ? mb_strtoupper($letters) : '?';
    }

    /** Avatar color: two tones from the design, stable per sender. */
    public function warmAvatar(): bool
    {
        return crc32(mb_strtolower($this->fromEmail)) % 2 === 1;
    }
}
