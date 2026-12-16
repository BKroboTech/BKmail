<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use DateTimeZone;

/**
 * What the user searches for (SPEC §8.5). All conditions apply together; `text`
 * matches the sender, the subject or the body. Dates are days, both inclusive.
 */
final class SearchQuery
{
    public const MAX_LENGTH = 200;

    public function __construct(
        public readonly string $text = '',
        public readonly string $from = '',
        public readonly string $subject = '',
        public readonly string $body = '',
        public readonly ?DateTimeImmutable $since = null,
        public readonly ?DateTimeImmutable $until = null,
        public readonly bool $attachment = false,
    ) {
    }

    /** @param callable(string): ?string $get one query parameter */
    public static function fromInput(callable $get): self
    {
        $text = static fn (string $key): string => trim(mb_substr((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_scrub((string) $get($key), 'UTF-8')), 0, self::MAX_LENGTH));
        $day = static function (string $key) use ($get): ?DateTimeImmutable {
            $value = (string) $get($key);
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

            return $date !== false && $date->format('Y-m-d') === $value && $value >= '1970' ? $date : null;
        };

        return new self($text('q'), $text('from'), $text('subject'), $text('body'), $day('since'), $day('until'), $get('attachment') === '1');
    }

    public function isEmpty(): bool
    {
        return $this->text === '' && $this->from === '' && $this->subject === '' && $this->body === ''
            && $this->since === null && $this->until === null && !$this->attachment;
    }

    public function hasFilters(): bool
    {
        return $this->from !== '' || $this->subject !== '' || $this->body !== ''
            || $this->since !== null || $this->until !== null || $this->attachment;
    }

    /** @return array<string, string> the query parameters that reproduce this search */
    public function toParams(): array
    {
        return array_filter([
            'q' => $this->text,
            'from' => $this->from,
            'subject' => $this->subject,
            'body' => $this->body,
            'since' => $this->since?->format('Y-m-d') ?? '',
            'until' => $this->until?->format('Y-m-d') ?? '',
            'attachment' => $this->attachment ? '1' : '',
        ], static fn (string $v): bool => $v !== '');
    }
}
