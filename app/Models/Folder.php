<?php

declare(strict_types=1);

namespace App\Models;

/**
 * One IMAP folder. $path is the server's name (modified UTF-7), $name the
 * readable last segment. Counts are filled in only where they are shown.
 */
final class Folder
{
    public function __construct(
        public readonly string $path,
        public readonly string $name,
        public readonly ?string $role = null,
        public readonly int $depth = 0,
        public readonly bool $selectable = true,
        public int $unread = 0,
        public int $total = 0,
    ) {
    }

    /** Special folders get a translated name; user folders keep their own. */
    public function label(): string
    {
        return $this->role !== null ? t('folder.' . $this->role) : $this->name;
    }

    /** @return array{path: string, name: string, role: ?string, depth: int, selectable: bool} */
    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'name' => $this->name,
            'role' => $this->role,
            'depth' => $this->depth,
            'selectable' => $this->selectable,
        ];
    }

    /** @param array{path: string, name: string, role: ?string, depth: int, selectable: bool} $data */
    public static function fromArray(array $data): self
    {
        return new self($data['path'], $data['name'], $data['role'], $data['depth'], $data['selectable']);
    }
}
