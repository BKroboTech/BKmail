<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Folder;

/**
 * Builds and checks folder names for the user's own folders (SPEC §9A). Server
 * names are modified UTF-7; the delimiter and the "INBOX." namespace prefix come
 * from the server's own folder list.
 */
final class FolderPaths
{
    public const MAX_NAME = 60;

    /** A readable folder name: no delimiter, wildcards, control characters or edge spaces. */
    public static function validName(string $name, string $delimiter): bool
    {
        if ($name === '' || mb_strlen($name) > self::MAX_NAME || $name !== trim($name) || $name === '.' || $name === '..') {
            return false;
        }
        if (preg_match('/[\x00-\x1F\x7F%*&#\\\\\/]/u', $name) === 1 || ($delimiter !== '' && str_contains($name, $delimiter))) {
            return false;
        }

        return mb_check_encoding($name, 'UTF-8');
    }

    /** True when the server keeps user folders below INBOX ("INBOX.Name"). */
    /** @param list<Folder> $folders */
    public static function inboxPrefixed(array $folders, string $delimiter): bool
    {
        foreach ($folders as $folder) {
            if (strncasecmp($folder->path, 'INBOX' . $delimiter, 6) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Server path of a new folder below $parent (a folder path) or at the top level.
     *
     * @param list<Folder> $folders
     */
    public static function build(array $folders, string $delimiter, ?string $parent, string $name): string
    {
        $encoded = self::encode($name);
        if ($parent !== null && $parent !== '') {
            return $parent . $delimiter . $encoded;
        }

        return self::inboxPrefixed($folders, $delimiter) ? 'INBOX' . $delimiter . $encoded : $encoded;
    }

    /** Path of a folder after it gets a new last segment. */
    public static function renamed(string $path, string $delimiter, string $name): string
    {
        $pos = strrpos($path, $delimiter);
        $parent = $pos === false ? '' : substr($path, 0, $pos);

        return ($parent !== '' ? $parent . $delimiter : '') . self::encode($name);
    }

    public static function encode(string $name): string
    {
        return mb_convert_encoding($name, 'UTF7-IMAP', 'UTF-8');
    }

    /** True when a sibling of the same parent already has this name (any case). */
    /** @param list<Folder> $folders */
    public static function exists(array $folders, string $path): bool
    {
        foreach ($folders as $folder) {
            if (strcasecmp($folder->path, $path) === 0) {
                return true;
            }
        }

        return false;
    }
}
