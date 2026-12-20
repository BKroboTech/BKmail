<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Logger;
use App\Models\MessageSummary;
use App\Models\OutgoingMessage;

/**
 * Automatic reply while away (SPEC §9E). Runs in the background job only, so it needs the
 * background check consent. A sender gets at most one reply per week; mailing lists, bulk and
 * automatic mail, no-reply addresses and the mailbox itself never get one.
 */
final class AutoReply
{
    public const MAX_SUBJECT = 150;
    public const MAX_BODY = 2000;
    private const PER_SENDER_SECONDS = 604800;
    private const MAX_PER_RUN = 10;
    private const NO_REPLY = '/(^|[._+-])(no-?reply|do-?not-?reply|mailer-daemon|postmaster|bounce[sd]?|notifications?)([._+@-]|$)/i';

    public function __construct(private Database $db)
    {
    }

    /** @return array{enabled: bool, starts_on: string, ends_on: string, subject: string, body: string} */
    public function settings(string $email): array
    {
        $row = $this->db->first('SELECT enabled, starts_on, ends_on, subject, body FROM ' . $this->db->table('autoreply') . ' WHERE email = ?', [$email]);

        return [
            'enabled' => $row !== null && (int) $row['enabled'] === 1,
            'starts_on' => (string) ($row['starts_on'] ?? ''),
            'ends_on' => (string) ($row['ends_on'] ?? ''),
            'subject' => (string) ($row['subject'] ?? ''),
            'body' => (string) ($row['body'] ?? ''),
        ];
    }

    public function save(string $email, bool $enabled, string $startsOn, string $endsOn, string $subject, string $body): void
    {
        $now = Clock::sql();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('autoreply') . ' (email, enabled, starts_on, ends_on, subject, body, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE enabled = ?, starts_on = ?, ends_on = ?, subject = ?, body = ?, updated_at = ?',
            [$email, $enabled ? 1 : 0, $startsOn ?: null, $endsOn ?: null, $subject, $body, $now,
                $enabled ? 1 : 0, $startsOn ?: null, $endsOn ?: null, $subject, $body, $now]
        );
    }

    /** True when a valid Y-m-d date. */
    public static function validDay(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /** Whether the reply is on today (UTC day); the period is optional at both ends. */
    public function active(string $email): bool
    {
        $s = $this->settings($email);
        $today = gmdate('Y-m-d', Clock::now());

        return $s['enabled'] && trim($s['body']) !== ''
            && ($s['starts_on'] === '' || $today >= $s['starts_on'])
            && ($s['ends_on'] === '' || $today <= $s['ends_on']);
    }

    /**
     * Replies to the new messages that deserve it; returns how many replies went out.
     *
     * @param list<MessageSummary> $fresh
     */
    public function process(string $email, string $inbox, MailStore $mail, MailSender $sender, array $fresh): int
    {
        if ($fresh === [] || !$this->active($email)) {
            return 0;
        }
        $settings = $this->settings($email);
        $sent = 0;
        foreach ($fresh as $message) {
            if ($sent >= self::MAX_PER_RUN) {
                break;
            }
            $address = strtolower($message->fromEmail);
            if ($address === '' || $address === strtolower($email) || preg_match(self::NO_REPLY, $address) === 1 || $this->recentlyReplied($email, $address)) {
                continue;
            }
            $data = $mail->raw($inbox, $message->uid);
            if ($data === null) {
                continue;
            }
            $headers = MailHeader::parse(explode("\n\n", str_replace("\r\n", "\n", $data['raw']), 2)[0]);
            if (self::automatic($headers)) {
                continue;
            }
            $subject = trim($settings['subject']) !== '' ? $settings['subject'] : t('autoreply.default_subject', ['subject' => $message->subject]);
            $body = $settings['body'];
            $id = preg_match('/<[^<>\s]+>/', $headers['message-id'] ?? '', $m) === 1 ? $m[0] : null;
            $out = new OutgoingMessage(
                $email, [['name' => '', 'email' => $message->fromEmail]], [], [], $subject,
                '<div>' . nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) . '</div>', $body,
                [], $id, $id !== null ? [$id] : [],
                ['Auto-Submitted' => 'auto-replied', 'X-Auto-Response-Suppress' => 'All', 'Precedence' => 'bulk'],
            );
            try {
                $sender->send($out);
            } catch (MailSendException $e) {
                Logger::warning('Auto-reply failed', ['kind' => $e->kind]);
                continue;
            }
            $this->remember($email, $address);
            $sent++;
        }

        return $sent;
    }

    /** @param array<string, string> $headers lower-case names */
    public static function automatic(array $headers): bool
    {
        $auto = strtolower(trim($headers['auto-submitted'] ?? 'no'));
        $precedence = strtolower(trim($headers['precedence'] ?? ''));

        return ($auto !== '' && $auto !== 'no')
            || in_array($precedence, ['bulk', 'list', 'junk', 'auto_reply'], true)
            || isset($headers['list-id']) || isset($headers['list-unsubscribe'])
            || isset($headers['x-auto-response-suppress']) || isset($headers['x-autoreply']) || isset($headers['x-autorespond']);
    }

    private function recentlyReplied(string $email, string $address): bool
    {
        $at = $this->db->scalar(
            'SELECT replied_at FROM ' . $this->db->table('autoreply_log') . ' WHERE email = ? AND sender_hash = ?',
            [$email, hash('sha256', $address)]
        );

        return $at !== false && $at !== null && strtotime((string) $at . ' UTC') > Clock::now() - self::PER_SENDER_SECONDS;
    }

    private function remember(string $email, string $address): void
    {
        $now = Clock::sql();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('autoreply_log') . ' (email, sender_hash, replied_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE replied_at = ?',
            [$email, hash('sha256', $address), $now, $now]
        );
        // The log only needs the last week.
        $this->db->execute('DELETE FROM ' . $this->db->table('autoreply_log') . ' WHERE email = ? AND replied_at < ?', [$email, Clock::sql(Clock::now() - self::PER_SENDER_SECONDS)]);
    }
}
