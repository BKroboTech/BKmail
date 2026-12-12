<?php

declare(strict_types=1);

namespace App\Models;

/**
 * One page of a folder listing, newest first.
 */
final class MessagePage
{
    /** @param list<MessageSummary> $messages */
    public function __construct(
        public readonly array $messages,
        public readonly int $total,
        public readonly int $page,
        public readonly int $size,
    ) {
    }

    public function hasMore(): bool
    {
        return $this->page * $this->size < $this->total;
    }
}
