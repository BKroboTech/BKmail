<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Folder;
use App\Models\MessagePage;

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

    /** @param 'all'|'unread'|'flagged' $filter */
    public function messages(string $folder, int $page, int $size, string $filter = 'all'): MessagePage;

    /**
     * @param list<int> $uids
     * @param 'seen'|'flagged' $flag
     */
    public function setFlag(string $folder, array $uids, string $flag, bool $on): void;

    /** Marks every message of the folder as read; returns how many were unread. */
    public function markAllSeen(string $folder): int;

    /** @param list<int> $uids */
    public function move(string $folder, array $uids, string $target): void;

    /**
     * Deletes for good (STORE \Deleted + EXPUNGE).
     *
     * @param list<int> $uids
     */
    public function expunge(string $folder, array $uids): void;

    public function close(): void;
}
