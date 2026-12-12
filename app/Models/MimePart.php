<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\MailHeader;
use App\Services\MimeParser;

/**
 * One node of a parsed MIME tree. Ids follow the IMAP part numbers ("1", "2.1");
 * the root is "0". The body stays transfer-encoded until it is asked for.
 */
final class MimePart
{
    /**
     * @param array<string, string> $headers lower-case name → raw value
     * @param array<string, string> $params Content-Type parameters
     * @param list<MimePart> $children
     */
    public function __construct(
        public readonly string $id,
        public readonly array $headers,
        public readonly string $type,
        public readonly array $params,
        public readonly string $disposition,
        public readonly ?string $filename,
        public readonly ?string $contentId,
        private readonly string $rawBody,
        public readonly array $children = [],
    ) {
    }

    public function isMultipart(): bool
    {
        return str_starts_with($this->type, 'multipart/');
    }

    public function isAttachment(): bool
    {
        return $this->disposition === 'attachment';
    }

    /** The decoded bytes (base64 / quoted-printable removed). */
    public function bytes(): string
    {
        return MimeParser::decodeTransfer($this->headers['content-transfer-encoding'] ?? '', $this->rawBody);
    }

    /** Text parts as valid UTF-8, whatever charset they were written in. */
    public function text(): string
    {
        return MailHeader::toUtf8($this->bytes(), $this->params['charset'] ?? null);
    }

    /** Decoded size in bytes, estimated without decoding. */
    public function size(): int
    {
        $encoding = strtolower(trim($this->headers['content-transfer-encoding'] ?? ''));
        if ($encoding === 'base64') {
            return intdiv(strlen((string) preg_replace('/[^A-Za-z0-9+\/]/', '', $this->rawBody)) * 3, 4);
        }

        return strlen($this->rawBody);
    }

    /** Depth-first search by id. */
    public function find(string $id): ?self
    {
        if ($this->id === $id) {
            return $this;
        }
        foreach ($this->children as $child) {
            if ($id === $child->id || str_starts_with($id, $child->id . '.')) {
                return $child->find($id);
            }
        }

        return null;
    }
}
