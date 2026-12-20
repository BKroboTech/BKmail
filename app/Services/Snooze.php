<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Logger;

/**
 * "Remind me later" (SPEC §9E): the message waits in the Snoozed folder and comes back to the
 * Inbox as unread when its time is due. The wait is recorded by Message-ID, so it survives moves.
 */
final class Snooze
{
    public const DELAYS = [3600, 10800, 86400, 259200, 604800];

    public function __construct(private Database $db)
    {
    }

    public function add(string $email, string $messageId, string $folder, int $delay): void
    {
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('snooze') . ' (email, message_id, folder, due_at) VALUES (?, ?, ?, ?)',
            [$email, mb_substr($messageId, 0, 255), mb_substr($folder, 0, 255), Clock::sql(Clock::now() + $delay)]
        );
    }

    public function waiting(string $email): int
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM ' . $this->db->table('snooze') . ' WHERE email = ?', [$email]);
    }

    /** Brings back everything that is due; returns how many messages returned to the Inbox. */
    public function wake(string $email, MailStore $mail): int
    {
        $table = $this->db->table('snooze');
        $due = $this->db->all("SELECT id, message_id, folder FROM {$table} WHERE email = ? AND due_at <= ? ORDER BY due_at LIMIT 50", [$email, Clock::sql()]);
        if ($due === []) {
            return 0;
        }
        $inbox = 'INBOX';
        foreach ($mail->folders() as $folder) {
            if ($folder->role === 'inbox') {
                $inbox = $folder->path;
            }
        }
        $woken = 0;
        foreach ($due as $row) {
            try {
                $uids = $mail->findByHeader((string) $row['folder'], 'Message-ID', (string) $row['message_id']);
                if ($uids !== []) {
                    $mail->move((string) $row['folder'], [$uids[0]], $inbox);
                    $newest = $mail->uids($inbox, 'all')[0] ?? null;
                    if ($newest !== null) {
                        $mail->setFlag($inbox, [$newest], 'seen', false);
                    }
                    $woken++;
                }
            } catch (MailStoreException $e) {
                Logger::warning('Snooze wake-up failed: ' . $e->kind);
                continue; // try again on the next run
            }
            $this->db->execute("DELETE FROM {$table} WHERE id = ? AND email = ?", [(int) $row['id'], $email]);
        }

        return $woken;
    }
}
