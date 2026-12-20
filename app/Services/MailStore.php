<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Folder;
use App\Models\MessagePage;
use App\Models\SearchQuery;

/**
 * Mailbox operations of the signed-in user (SPEC §8.2). ImapMailStore talks to the
 * real server; tests use an in-memory fake. Every method may throw MailStoreException.
 */
interface MailStore
{
    public const FILTERS = ['all', 'unread', 'flagged'];

    /** @return list<Folder> every folder, without counts */
    public function folders(): array;

    /** @return array{unread: int, total: int, uidnext: int} */
    public function status(string $folder): array;

    /** @param string $filter all, unread, flagged, attachment or label:<id> */
    public function messages(string $folder, int $page, int $size, string $filter = 'all'): MessagePage;

    /** Messages of one folder that match the query, newest first (SPEC §8.5). */
    public function search(string $folder, SearchQuery $query, int $page, int $size): MessagePage;

    /**
     * The whole source of one message without marking it read (BODY.PEEK[]);
     * null when the message is gone.
     *
     * @return array{raw: string, seen: bool, flagged: bool, date: int}|null
     */
    public function raw(string $folder, int $uid): ?array;

    /**
     * @param list<int> $uids
     * @param 'seen'|'flagged'|'answered' $flag
     */
    public function setFlag(string $folder, array $uids, string $flag, bool $on): void;

    /**
     * Every UID of a folder that matches the filter, newest first (for "select all").
     *
     * @param string $filter all, unread, flagged, attachment or label:<id>
     * @return list<int>
     */
    public function uids(string $folder, string $filter = 'all'): array;

    /** Deletes every message of a folder for good (Trash and Spam, SPEC §9A); returns how many. */
    public function emptyFolder(string $folder): int;

    /** Creates a folder; $path is the server's name (modified UTF-7). */
    public function createFolder(string $path): void;

    /** Renames a folder together with its subfolders. */
    public function renameFolder(string $from, string $to): void;

    /** Deletes a folder together with its subfolders and everything in them. */
    public function deleteFolder(string $path): void;

    /** The hierarchy delimiter of the server's folder names ('/' or '.'). */
    public function delimiter(): string;

    /** Marks every message of the folder as read; returns how many were unread. */
    public function markAllSeen(string $folder): int;

    /**
     * Adds or removes an IMAP keyword (a label).
     *
     * @param list<int> $uids
     */
    public function setKeyword(string $folder, array $uids, string $keyword, bool $on): void;

    /** @param list<int> $uids */
    public function move(string $folder, array $uids, string $target): void;

    /**
     * Deletes for good (STORE \Deleted + EXPUNGE).
     *
     * @param list<int> $uids
     */
    public function expunge(string $folder, array $uids): void;

    /** Stores a raw message in a folder (Sent copies and drafts, SPEC §8.4). */
    public function append(string $folder, string $raw, bool $seen = true, bool $draft = false): void;

    /**
     * UIDs of the messages whose header contains the value, oldest first.
     *
     * @return list<int>
     */
    public function findByHeader(string $folder, string $header, string $value): array;

    /**
     * Addresses of the To and Cc headers of the newest messages of a folder,
     * newest first, without duplicates (for autocomplete).
     *
     * @return list<array{name: string, email: string}>
     */
    public function recipients(string $folder, int $limit): array;

    /**
     * Storage quota of the mailbox in KB, or null when the server reports none.
     *
     * @return array{used: int, limit: int}|null
     */
    public function quota(): ?array;

    public function close(): void;
}
