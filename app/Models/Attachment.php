<?php

declare(strict_types=1);

namespace App\Models;

/**
 * An attachment of an opened message (SPEC §8.3). Only images and PDF get a preview.
 */
final class Attachment
{
    public const PREVIEW_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf'];

    public function __construct(
        public readonly string $part,
        public readonly string $name,
        public readonly string $type,
        public readonly int $size,
    ) {
    }

    public static function fromPart(MimePart $part, int $index): self
    {
        $name = $part->filename !== null ? self::cleanName($part->filename) : null;
        if ($name === null || $name === '') {
            $name = $part->type === 'message/rfc822' ? 'mail-' . $index . '.eml' : 'ek-' . $index;
        } elseif ($part->type === 'message/rfc822' && !str_ends_with(strtolower($name), '.eml')) {
            $name .= '.eml';
        }

        return new self($part->id, $name, $part->type, $part->size());
    }

    /** A file name safe for every system: no folders, control or reserved characters. */
    public static function cleanName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $slash = strrpos($name, '/');
        if ($slash !== false) {
            $name = substr($name, $slash + 1); // basename() is locale- and OS-dependent
        }
        $name = (string) preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '_', $name);
        $name = trim($name, " .\t");
        if (mb_strlen($name) > 150) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $name = mb_substr($name, 0, 140) . ($extension !== '' && mb_strlen($extension) <= 8 ? '.' . $extension : '');
        }

        return $name;
    }

    public function previewable(): bool
    {
        return in_array($this->type, self::PREVIEW_TYPES, true);
    }

    /** Short label for the type badge. */
    public function badge(): string
    {
        $extension = strtoupper((string) pathinfo($this->name, PATHINFO_EXTENSION));
        if ($extension !== '' && strlen($extension) <= 4 && preg_match('/^[A-Z0-9]+$/', $extension) === 1) {
            return $extension;
        }

        return match (true) {
            str_starts_with($this->type, 'image/') => 'IMG',
            $this->type === 'application/pdf' => 'PDF',
            $this->type === 'message/rfc822' => 'EML',
            str_starts_with($this->type, 'text/') => 'TXT',
            default => 'DOSYA',
        };
    }
}
