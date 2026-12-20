<?php

declare(strict_types=1);

namespace App\Models;

/**
 * A message to send (SPEC §8.4). Addresses are validated before it is built.
 */
final class OutgoingMessage
{
    /**
     * @param list<array{name: string, email: string}> $to
     * @param list<array{name: string, email: string}> $cc
     * @param list<array{name: string, email: string}> $bcc
     * @param list<array{name: string, type: string, path?: string, bytes?: string}> $attachments
     *        a file in storage/tmp (path) or the bytes of a forwarded attachment
     * @param list<string> $references message ids, oldest first
     * @param array<string, string> $headers extra headers such as Auto-Submitted
     */
    public function __construct(
        public readonly string $from,
        public readonly array $to,
        public readonly array $cc,
        public readonly array $bcc,
        public readonly string $subject,
        public readonly string $html,
        public readonly string $text,
        public readonly array $attachments = [],
        public readonly ?string $inReplyTo = null,
        public readonly array $references = [],
        public readonly array $headers = [],
    ) {
    }
}
