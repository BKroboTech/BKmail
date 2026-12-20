<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Logger;
use App\Models\Folder;
use App\Models\OutgoingMessage;

/**
 * Mail that waits a few seconds or minutes before it leaves, so it can be recalled
 * (SPEC §9B). The whole message is stored encrypted with a key derived from the app
 * key; it is deleted as soon as it is sent or taken back.
 *
 * Sending is done by whoever comes first: an open page of the same user (status
 * check every minute), or the background job when the user allowed it.
 *
 * @phpstan-type Context array{mode: string, folder: string, uid: int}
 * @phpstan-type Row array{id: int, token: string, subject: string, recipients: string, send_at: int, status: string, error: ?string}
 */
final class Outbox
{
    public const MAX_BYTES = 12_000_000;

    public function __construct(private Database $db)
    {
    }

    /**
     * Queues a message; null when it is too large to keep (it is then sent at once).
     *
     * @param array<string, mixed> $form the compose form (restored if the mail is taken back)
     * @param Context $context
     * @param list<int> $draftVersions UIDs of the stored drafts to delete after sending
     */
    public function queue(string $email, OutgoingMessage $message, array $form, array $context, array $draftVersions, int $delay): ?string
    {
        $attachments = [];
        foreach ($message->attachments as $file) {
            $bytes = isset($file['path']) ? (string) file_get_contents($file['path']) : ($file['bytes'] ?? '');
            $attachments[] = ['name' => $file['name'], 'type' => $file['type'], 'bytes' => base64_encode($bytes)];
        }
        $json = (string) json_encode([
            'from' => $message->from, 'to' => $message->to, 'cc' => $message->cc, 'bcc' => $message->bcc,
            'subject' => $message->subject, 'html' => $message->html, 'text' => $message->text,
            'attachments' => $attachments, 'inReplyTo' => $message->inReplyTo, 'references' => $message->references,
            'form' => $form, 'context' => $context, 'drafts' => $draftVersions,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (strlen($json) > self::MAX_BYTES) {
            return null;
        }
        $token = bin2hex(random_bytes(16));
        $recipients = implode(', ', array_map(static fn (array $a): string => $a['email'], [...$message->to, ...$message->cc, ...$message->bcc]));
        $now = Clock::now();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('outbox') . ' (email, token, payload, subject, recipients, send_at, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$email, $token, Crypto::encrypt($json, self::key()), mb_substr($message->subject, 0, 255), mb_substr($recipients, 0, 500), Clock::sql($now + $delay), 'pending', Clock::sql($now)]
        );

        return $token;
    }

    /** @return list<Row> what is waiting or failed for this mailbox, oldest first */
    public function items(string $email): array
    {
        $rows = $this->db->all(
            'SELECT id, token, subject, recipients, send_at, status, error FROM ' . $this->db->table('outbox') . " WHERE email = ? AND status IN ('pending', 'sending', 'failed') ORDER BY id",
            [$email]
        );

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'token' => (string) $r['token'], 'subject' => (string) $r['subject'], 'recipients' => (string) $r['recipients'],
            'send_at' => (int) strtotime((string) $r['send_at'] . ' UTC'), 'status' => (string) $r['status'], 'error' => $r['error'] === null ? null : (string) $r['error'],
        ], $rows);
    }

    public function pending(string $email): int
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM ' . $this->db->table('outbox') . " WHERE email = ? AND status IN ('pending', 'sending')", [$email]);
    }

    /**
     * Sends everything of this mailbox that is due (all of it with $all), once each.
     *
     * @return int how many were sent
     */
    public function sendDue(string $email, MailStore $store, MailSender $sender, bool $all = false, ?string $token = null): int
    {
        $table = $this->db->table('outbox');
        $sql = "SELECT id FROM {$table} WHERE email = ? AND status = 'pending'" . ($all ? '' : ' AND send_at <= ?') . ($token !== null ? ' AND token = ?' : '') . ' ORDER BY id LIMIT 20';
        $params = [$email];
        if (!$all) {
            $params[] = Clock::sql();
        }
        if ($token !== null) {
            $params[] = $token;
        }
        $sent = 0;
        foreach ($this->db->all($sql, $params) as $row) {
            if ($this->deliver((int) $row['id'], $email, $store, $sender)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Mailboxes with something due.
     *
     * @return list<string>
     */
    public function dueMailboxes(): array
    {
        return array_map(static fn (array $r): string => (string) $r['email'], $this->db->all(
            'SELECT DISTINCT email FROM ' . $this->db->table('outbox') . " WHERE status = 'pending' AND send_at <= ?",
            [Clock::sql()]
        ));
    }

    /** Takes the mail back: the content becomes a draft again. Returns the new draft's UID, or null when it already left. */
    public function recall(string $email, string $token, MailStore $store): ?int
    {
        $table = $this->db->table('outbox');
        if ($this->db->execute("UPDATE {$table} SET status = 'recalling' WHERE email = ? AND token = ? AND status IN ('pending', 'failed')", [$email, $token]) !== 1) {
            return null;
        }
        $id = (int) $this->db->scalar("SELECT id FROM {$table} WHERE token = ?", [$token]);
        $data = $this->load($id);
        $uid = null;
        try {
            $drafts = self::folderByRole($store->folders(), 'drafts');
            if ($data !== null && $drafts !== null) {
                $form = $data['form'] + ['to' => '', 'cc' => '', 'bcc' => '', 'subject' => '', 'quote' => true, 'forward_parts' => []];
                $key = Draft::newKey();
                $attachments = array_map(static fn (array $a): array => ['name' => $a['name'], 'type' => $a['type'], 'bytes' => (string) base64_decode($a['bytes'], true)], $data['attachments']);
                $raw = Draft::build($key, $email, $form, $data['context'], $data['html'], $data['text'], $attachments, Clock::now());
                $store->append($drafts->path, $raw, true, true);
                $found = $store->findByHeader($drafts->path, Draft::KEY_HEADER, $key);
                $uid = $found === [] ? null : max($found);
            }
        } catch (MailStoreException $e) {
            // The message stays in the outbox as failed; the user can try again.
            $this->db->execute("UPDATE {$table} SET status = 'failed', error = 'store' WHERE id = ?", [$id]);
            throw $e;
        }
        if ($uid === null) {
            $this->db->execute("UPDATE {$table} SET status = 'failed', error = 'draft' WHERE id = ?", [$id]);

            return null;
        }
        $this->db->execute("DELETE FROM {$table} WHERE id = ?", [$id]);

        return $uid;
    }

    /** Deletes sent entries and failed ones older than a week. */
    public function purge(): void
    {
        $table = $this->db->table('outbox');
        $this->db->execute("DELETE FROM {$table} WHERE status = 'sent' OR (status IN ('failed', 'recalling') AND created_at < ?)", [Clock::sql(Clock::now() - 7 * 86400)]);
    }

    private function deliver(int $id, string $email, MailStore $store, MailSender $sender): bool
    {
        $table = $this->db->table('outbox');
        if ($this->db->execute("UPDATE {$table} SET status = 'sending' WHERE id = ? AND status = 'pending'", [$id]) !== 1) {
            return false; // somebody else is sending it, or it was taken back
        }
        $data = $this->load($id);
        if ($data === null) {
            $this->db->execute("UPDATE {$table} SET status = 'failed', error = 'data' WHERE id = ?", [$id]);

            return false;
        }
        $attachments = array_map(static fn (array $a): array => ['name' => $a['name'], 'type' => $a['type'], 'bytes' => (string) base64_decode($a['bytes'], true)], $data['attachments']);
        $message = new OutgoingMessage($data['from'], $data['to'], $data['cc'], $data['bcc'], $data['subject'], $data['html'], $data['text'], $attachments, $data['inReplyTo'], $data['references']);
        try {
            $raw = $sender->send($message);
        } catch (MailSendException $e) {
            $this->db->execute("UPDATE {$table} SET status = 'failed', error = ? WHERE id = ?", [mb_substr($e->kind, 0, 40), $id]);
            Logger::warning('Outbox send failed', ['kind' => $e->kind]);

            return false;
        }
        // The mail is out. Everything below is housekeeping and must not undo that.
        $this->db->execute("UPDATE {$table} SET status = 'sent', sent_at = ?, payload = '' WHERE id = ?", [Clock::sql(), $id]);
        try {
            $folders = $store->folders();
            $sent = self::folderByRole($folders, 'sent');
            if ($sent !== null) {
                $store->append($sent->path, $raw, true);
            }
            $context = $data['context'];
            if ($context['mode'] !== 'new' && $context['mode'] !== 'forward' && $context['uid'] > 0 && $context['folder'] !== '') {
                $store->setFlag($context['folder'], [$context['uid']], 'answered', true);
            }
            $drafts = self::folderByRole($folders, 'drafts');
            if ($drafts !== null && $data['drafts'] !== []) {
                $store->expunge($drafts->path, $data['drafts']);
            }
        } catch (MailStoreException $e) {
            Logger::warning('Outbox housekeeping failed', ['kind' => $e->kind]);
        }

        return true;
    }

    /**
     * @return array{from: string, to: list<array{name: string, email: string}>, cc: list<array{name: string, email: string}>, bcc: list<array{name: string, email: string}>, subject: string, html: string, text: string, attachments: list<array{name: string, type: string, bytes: string}>, inReplyTo: ?string, references: list<string>, form: array<string, mixed>, context: Context, drafts: list<int>}|null
     */
    private function load(int $id): ?array
    {
        $row = $this->db->first('SELECT payload FROM ' . $this->db->table('outbox') . ' WHERE id = ?', [$id]);
        $plain = $row === null ? null : Crypto::decrypt((string) $row['payload'], self::key());
        $data = $plain === null ? null : json_decode($plain, true);
        if (!is_array($data) || !isset($data['to'], $data['subject'], $data['html'])) {
            return null;
        }
        /** @var array{from: string, to: list<array{name: string, email: string}>, cc: list<array{name: string, email: string}>, bcc: list<array{name: string, email: string}>, subject: string, html: string, text: string, attachments: list<array{name: string, type: string, bytes: string}>, inReplyTo: ?string, references: list<string>, form: array<string, mixed>, context: Context, drafts: list<int>} $data */
        return $data;
    }

    /** @param list<Folder> $folders */
    private static function folderByRole(array $folders, string $role): ?Folder
    {
        foreach ($folders as $folder) {
            if ($folder->role === $role) {
                return $folder;
            }
        }

        return null;
    }

    private static function key(): string
    {
        return Crypto::deriveKey(Crypto::masterKey(), 'outbox');
    }
}
