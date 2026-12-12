<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Recognises special folders: RFC 6154 SPECIAL-USE attributes first, then common
 * names (English and Turkish) for servers without SPECIAL-USE (SPEC §8.2).
 */
final class FolderRoles
{
    public const ORDER = ['inbox', 'drafts', 'sent', 'archive', 'junk', 'trash'];

    private const FLAGS = [
        '\\drafts' => 'drafts',
        '\\sent' => 'sent',
        '\\archive' => 'archive',
        '\\junk' => 'junk',
        '\\trash' => 'trash',
    ];

    private const NAMES = [
        'drafts' => ['drafts', 'draft', 'taslaklar', 'taslak'],
        'sent' => ['sent', 'sent items', 'sent messages', 'sent mail', 'gönderilmiş', 'gönderilmiş öğeler', 'gönderilenler', 'gönderilen', 'giden', 'giden kutusu'],
        'archive' => ['archive', 'archives', 'arşiv'],
        'junk' => ['junk', 'spam', 'junk e-mail', 'junk email', 'bulk mail', 'istenmeyen', 'istenmeyen e-posta', 'gereksiz'],
        'trash' => ['trash', 'deleted', 'deleted items', 'deleted messages', 'bin', 'çöp', 'çöp kutusu', 'silinmiş öğeler', 'silinenler'],
    ];

    /**
     * @param list<string> $flags LIST attributes, e.g. ["\HasNoChildren", "\Sent"]
     */
    public static function fromFlags(array $flags): ?string
    {
        foreach ($flags as $flag) {
            $role = self::FLAGS[strtolower($flag)] ?? null;
            if ($role !== null) {
                return $role;
            }
        }

        return null;
    }

    public static function fromName(string $name): ?string
    {
        $name = mb_strtolower(trim($name));
        foreach (self::NAMES as $role => $names) {
            if (in_array($name, $names, true)) {
                return $role;
            }
        }

        return null;
    }

    /** Sort position: special folders in ORDER, then user folders. */
    public static function rank(?string $role): int
    {
        $index = $role === null ? false : array_search($role, self::ORDER, true);

        return $index === false ? count(self::ORDER) : (int) $index;
    }
}
