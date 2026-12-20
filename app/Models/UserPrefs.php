<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Clock;
use App\Core\Database;
use App\Core\I18n;

/**
 * Per-mailbox preferences in the user_prefs table, keyed by e-mail address (SPEC §5, §7).
 *
 * @phpstan-type Prefs array{lang: string, theme: string}
 */
final class UserPrefs
{
    public const THEMES = ['auto', 'light', 'dark'];
    public const PAGE_SIZE = 50;
    public const PAGE_SIZES = [25, 50, 100];
    /** Idle timeout choices in minutes (SPEC §5). */
    public const TIMEOUTS = [15, 30, 60];
    public const TIMEOUT = 30;
    public const MAX_IMAGE_SENDERS = 1000;
    /** Seconds a sent mail can still be recalled (SPEC §9B). 5 = the countdown in the compose screen. */
    public const UNDO_DELAYS = [0, 5, 10, 30, 60, 300];
    public const UNDO_DELAY = 5;
    public const MAX_SIGNATURE = 2000;

    public function __construct(private Database $db)
    {
    }

    /** @return Prefs|null */
    public function get(string $email): ?array
    {
        $row = $this->db->first('SELECT lang, theme FROM ' . $this->db->table('user_prefs') . ' WHERE email = ?', [$email]);
        if ($row === null) {
            return null;
        }
        $lang = (string) $row['lang'];
        $theme = (string) $row['theme'];

        return [
            'lang' => I18n::isSupported($lang) ? $lang : I18n::FALLBACK,
            'theme' => in_array($theme, self::THEMES, true) ? $theme : 'auto',
        ];
    }

    /** Messages per list page (SPEC §8.2: 50 unless changed in settings). */
    public function pageSize(string $email): int
    {
        $row = $this->db->first('SELECT page_size FROM ' . $this->db->table('user_prefs') . ' WHERE email = ?', [$email]);
        $size = $row === null ? self::PAGE_SIZE : (int) $row['page_size'];

        return max(10, min(200, $size));
    }

    /** @return array{timeout: int, epoch: int} idle timeout in seconds and the session epoch */
    public function sessionState(string $email): array
    {
        $row = $this->db->first('SELECT session_timeout, session_epoch FROM ' . $this->db->table('user_prefs') . ' WHERE email = ?', [$email]);
        $minutes = (int) ($row['session_timeout'] ?? self::TIMEOUT);

        return [
            'timeout' => (in_array($minutes, self::TIMEOUTS, true) ? $minutes : self::TIMEOUT) * 60,
            'epoch' => (int) ($row['session_epoch'] ?? 0),
        ];
    }

    public function bumpSessionEpoch(string $email): void
    {
        $now = Clock::sql();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('user_prefs') . ' (email, session_epoch, created_at, updated_at) VALUES (?, 1, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE session_epoch = session_epoch + 1, updated_at = ?',
            [$email, $now, $now, $now]
        );
    }

    /**
     * Page size and idle timeout from the settings screen; values that are not offered are refused.
     *
     * @param Prefs $defaults used when the mailbox has no row yet
     */
    public function saveMailbox(string $email, int $pageSize, int $minutes, array $defaults): bool
    {
        if (!in_array($pageSize, self::PAGE_SIZES, true) || !in_array($minutes, self::TIMEOUTS, true)) {
            return false;
        }
        $now = Clock::sql();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('user_prefs') . ' (email, lang, theme, page_size, session_timeout, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE page_size = ?, session_timeout = ?, updated_at = ?',
            [$email, $defaults['lang'], $defaults['theme'], $pageSize, $minutes, $now, $now, $pageSize, $minutes, $now]
        );

        return true;
    }

    public function undoDelay(string $email): int
    {
        $row = $this->db->first('SELECT undo_delay FROM ' . $this->db->table('user_prefs') . ' WHERE email = ?', [$email]);
        $seconds = $row === null ? self::UNDO_DELAY : (int) $row['undo_delay'];

        return in_array($seconds, self::UNDO_DELAYS, true) ? $seconds : self::UNDO_DELAY;
    }

    /** Hide sender and subject in notifications (SPEC §9B). */
    public function pushPrivacy(string $email): bool
    {
        $row = $this->db->first('SELECT push_privacy FROM ' . $this->db->table('user_prefs') . ' WHERE email = ?', [$email]);

        return $row !== null && (int) $row['push_privacy'] === 1;
    }

    /**
     * @param Prefs $defaults used when the mailbox has no row yet
     */
    public function saveSending(string $email, ?int $undoDelay, ?bool $privacy, array $defaults): bool
    {
        if ($undoDelay !== null && !in_array($undoDelay, self::UNDO_DELAYS, true)) {
            return false;
        }
        $now = Clock::sql();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('user_prefs') . ' (email, lang, theme, created_at, updated_at) VALUES (?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE updated_at = updated_at',
            [$email, $defaults['lang'], $defaults['theme'], $now, $now]
        );
        if ($undoDelay !== null) {
            $this->db->execute('UPDATE ' . $this->db->table('user_prefs') . ' SET undo_delay = ?, updated_at = ? WHERE email = ?', [$undoDelay, $now, $email]);
        }
        if ($privacy !== null) {
            $this->db->execute('UPDATE ' . $this->db->table('user_prefs') . ' SET push_privacy = ?, updated_at = ? WHERE email = ?', [$privacy ? 1 : 0, $now, $email]);
        }

        return true;
    }

    /** Signature HTML, or '' (SPEC §8.4). */
    public function signature(string $email): string
    {
        $row = $this->db->first('SELECT signature_html FROM ' . $this->db->table('user_prefs') . ' WHERE email = ?', [$email]);

        return $row === null ? '' : (string) $row['signature_html'];
    }

    /**
     * Saves the signature typed as plain text (stored as HTML).
     *
     * @param Prefs $defaults used when the mailbox has no row yet
     */
    public function saveSignature(string $email, string $text, array $defaults): void
    {
        $text = trim(str_replace("\r\n", "\n", mb_substr($text, 0, self::MAX_SIGNATURE)));
        $html = $text === '' ? '' : nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), false);
        $table = $this->db->table('user_prefs');
        $now = Clock::sql();
        if ($this->get($email) === null) {
            $this->db->execute(
                "INSERT INTO {$table} (email, lang, theme, signature_html, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)",
                [$email, $defaults['lang'], $defaults['theme'], $html, $now, $now]
            );

            return;
        }
        $this->db->execute("UPDATE {$table} SET signature_html = ?, updated_at = ? WHERE email = ?", [$html, $now, $email]);
    }

    /**
     * Senders whose external images are always shown (SPEC §6).
     *
     * @return list<string>
     */
    public function imageSenders(string $email): array
    {
        $row = $this->db->first('SELECT show_images_senders FROM ' . $this->db->table('user_prefs') . ' WHERE email = ?', [$email]);
        $list = $row === null ? null : json_decode((string) $row['show_images_senders'], true);

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    /** @param Prefs $defaults used when the mailbox has no row yet */
    public function allowImagesFrom(string $email, string $sender, array $defaults): void
    {
        $sender = mb_strtolower(trim($sender));
        if (filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $list = $this->imageSenders($email);
        if (in_array($sender, $list, true)) {
            return;
        }
        $list[] = $sender;
        $json = (string) json_encode(array_slice($list, -self::MAX_IMAGE_SENDERS), JSON_UNESCAPED_UNICODE);
        $table = $this->db->table('user_prefs');
        $now = Clock::sql();
        if ($this->get($email) === null) {
            $this->db->execute(
                "INSERT INTO {$table} (email, lang, theme, show_images_senders, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)",
                [$email, $defaults['lang'], $defaults['theme'], $json, $now, $now]
            );

            return;
        }
        $this->db->execute("UPDATE {$table} SET show_images_senders = ?, updated_at = ? WHERE email = ?", [$json, $now, $email]);
    }

    public function disallowImagesFrom(string $email, string $sender): bool
    {
        $list = $this->imageSenders($email);
        $rest = array_values(array_filter($list, static fn (string $s): bool => $s !== $sender));
        if (count($rest) === count($list)) {
            return false;
        }
        $this->db->execute(
            'UPDATE ' . $this->db->table('user_prefs') . ' SET show_images_senders = ?, updated_at = ? WHERE email = ?',
            [(string) json_encode($rest, JSON_UNESCAPED_UNICODE), Clock::sql(), $email]
        );

        return true;
    }

    /**
     * Saves some preferences; a new row starts from $defaults.
     *
     * @param array{lang?: string, theme?: string} $changes
     * @param Prefs $defaults
     */
    public function save(string $email, array $changes, array $defaults): void
    {
        $changes = array_filter([
            'lang' => isset($changes['lang']) && I18n::isSupported($changes['lang']) ? $changes['lang'] : null,
            'theme' => isset($changes['theme']) && in_array($changes['theme'], self::THEMES, true) ? $changes['theme'] : null,
        ], static fn (?string $v): bool => $v !== null);
        if ($changes === []) {
            return;
        }
        $table = $this->db->table('user_prefs');
        $now = Clock::sql();
        if ($this->get($email) === null) {
            $row = $changes + $defaults;
            $this->db->execute(
                "INSERT INTO {$table} (email, lang, theme, created_at, updated_at) VALUES (?, ?, ?, ?, ?)",
                [$email, $row['lang'], $row['theme'], $now, $now]
            );

            return;
        }
        $sets = [];
        $params = [];
        foreach ($changes as $column => $value) {
            $sets[] = $column . ' = ?';
            $params[] = $value;
        }
        $params[] = $now;
        $params[] = $email;
        $this->db->execute("UPDATE {$table} SET " . implode(', ', $sets) . ', updated_at = ? WHERE email = ?', $params);
    }
}
