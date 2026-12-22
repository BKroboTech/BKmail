<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\DateFormat;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The local copy of one mailbox's Google calendars (SPEC §9I). Every query is bound
 * to the mailbox address; secrets are stored encrypted with a key of their own.
 */
final class CalendarStore
{
    public function __construct(private Database $db)
    {
    }

    /** @return array{client_id: string, connected: bool, needs_reconnect: bool, expires_at: int, last_sync: int}|null */
    public function account(string $email): ?array
    {
        $row = $this->db->first('SELECT * FROM ' . $this->db->table('cal_accounts') . ' WHERE email = ?', [$email]);

        return $row === null ? null : [
            'client_id' => (string) $row['client_id'],
            'connected' => $row['refresh_token'] !== null,
            'needs_reconnect' => (int) $row['needs_reconnect'] === 1,
            'expires_at' => (int) $row['expires_at'],
            'last_sync' => (int) $row['last_sync'],
        ];
    }

    /** Collection URLs are iCloud calendars, everything else is Google's id. */
    public static function isICloud(string $calendarId): bool
    {
        return str_starts_with($calendarId, 'https://');
    }

    /** @return array{apple_id: string, needs_reconnect: bool, last_sync: int}|null */
    public function icloud(string $email): ?array
    {
        $row = $this->db->first('SELECT * FROM ' . $this->db->table('icloud_accounts') . ' WHERE email = ?', [$email]);

        return $row === null ? null : [
            'apple_id' => Crypto::decrypt((string) $row['apple_id'], self::key()) ?? '',
            'needs_reconnect' => (int) $row['needs_reconnect'] === 1,
            'last_sync' => (int) $row['last_sync'],
        ];
    }

    public function icloudClient(string $email): ICloudCalendar
    {
        $row = $this->db->first('SELECT * FROM ' . $this->db->table('icloud_accounts') . ' WHERE email = ? AND needs_reconnect = 0', [$email]);
        $appleId = $row === null ? null : Crypto::decrypt((string) $row['apple_id'], self::key());
        $password = $row === null ? null : Crypto::decrypt((string) $row['password'], self::key());
        if ($appleId === null || $password === null) {
            throw new CalendarException(CalendarException::AUTH);
        }

        return new ICloudCalendar($appleId, $password, $this, $email);
    }

    public function saveICloud(string $email, string $appleId, string $password): void
    {
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('icloud_accounts') . ' (email, apple_id, password) VALUES (?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE apple_id = VALUES(apple_id), password = VALUES(password), needs_reconnect = 0',
            [$email, self::seal($appleId), self::seal($password)]
        );
    }

    public function icloudNeedsReconnect(string $email): void
    {
        $this->db->execute('UPDATE ' . $this->db->table('icloud_accounts') . ' SET needs_reconnect = 1 WHERE email = ?', [$email]);
    }

    public function icloudSynced(string $email): void
    {
        $this->db->execute('UPDATE ' . $this->db->table('icloud_accounts') . ' SET last_sync = ? WHERE email = ?', [Clock::now(), $email]);
    }

    public function disconnectICloud(string $email): void
    {
        $this->forget($email, true);
        $this->db->execute('DELETE FROM ' . $this->db->table('icloud_accounts') . ' WHERE email = ?', [$email]);
    }

    /** Whether writing to and reading this calendar works at the moment. */
    public function usable(string $email, string $calendarId): bool
    {
        $account = self::isICloud($calendarId) ? $this->icloud($email) : $this->account($email);

        return $account !== null && !$account['needs_reconnect'] && ($account['connected'] ?? true);
    }

    public function calendarId(string $email, string $providerId): int
    {
        $row = $this->db->first('SELECT id FROM ' . $this->db->table('calendars') . ' WHERE email = ? AND google_id = ?', [$email, $providerId]);

        return (int) ($row['id'] ?? 0);
    }

    public function saveObject(string $email, int $calendarId, string $eventId, string $href, string $etag, string $ics): void
    {
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('cal_objects') . ' (email, calendar_id, event_id, href, etag, ics) VALUES (?, ?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE href = VALUES(href), etag = VALUES(etag), ics = VALUES(ics)',
            [$email, $calendarId, $eventId, $href, $etag, $ics]
        );
    }

    /** @return array{href: string, etag: string, ics: string}|null */
    public function object(string $email, int $calendarId, string $eventId): ?array
    {
        $row = $this->db->first('SELECT href, etag, ics FROM ' . $this->db->table('cal_objects') . ' WHERE email = ? AND calendar_id = ? AND event_id = ?', [$email, $calendarId, $eventId]);

        return $row === null ? null : ['href' => (string) $row['href'], 'etag' => (string) $row['etag'], 'ics' => (string) $row['ics']];
    }

    /** @return list<array<string, mixed>> */
    public function objects(string $email, int $calendarId): array
    {
        return $this->db->all('SELECT event_id, etag, ics FROM ' . $this->db->table('cal_objects') . ' WHERE email = ? AND calendar_id = ?', [$email, $calendarId]);
    }

    public function removeObject(string $email, int $calendarId, string $eventId): void
    {
        $this->db->execute('DELETE FROM ' . $this->db->table('cal_objects') . ' WHERE email = ? AND calendar_id = ? AND event_id = ?', [$email, $calendarId, $eventId]);
    }

    /** @return list<string> mailboxes with a working connection */
    public function connected(): array
    {
        $rows = $this->db->all(
            'SELECT email FROM ' . $this->db->table('cal_accounts') . ' WHERE refresh_token IS NOT NULL AND needs_reconnect = 0'
            . ' UNION SELECT email FROM ' . $this->db->table('icloud_accounts') . ' WHERE needs_reconnect = 0'
        );

        return array_map(static fn (array $r): string => (string) $r['email'], $rows);
    }

    public function saveClient(string $email, string $clientId, string $secret): void
    {
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('cal_accounts') . ' (email, client_id, client_secret) VALUES (?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE client_id = VALUES(client_id), client_secret = VALUES(client_secret)',
            [$email, $clientId, self::seal($secret)]
        );
    }

    public function secret(string $email, string $column): ?string
    {
        if (!in_array($column, ['client_secret', 'refresh_token', 'access_token'], true)) {
            return null;
        }
        $row = $this->db->first("SELECT {$column} AS v FROM " . $this->db->table('cal_accounts') . ' WHERE email = ?', [$email]);

        return $row === null || $row['v'] === null ? null : Crypto::decrypt((string) $row['v'], self::key());
    }

    /** @param array{access: string, refresh: string, expires: int} $token */
    public function saveToken(string $email, array $token): void
    {
        $table = $this->db->table('cal_accounts');
        $this->db->execute(
            "UPDATE {$table} SET access_token = ?, expires_at = ?, needs_reconnect = 0 WHERE email = ?",
            [self::seal($token['access']), Clock::now() + $token['expires'], $email]
        );
        if ($token['refresh'] !== '') {
            $this->db->execute("UPDATE {$table} SET refresh_token = ? WHERE email = ?", [self::seal($token['refresh']), $email]);
        }
    }

    public function needsReconnect(string $email): void
    {
        $this->db->execute('UPDATE ' . $this->db->table('cal_accounts') . ' SET needs_reconnect = 1 WHERE email = ?', [$email]);
    }

    public function synced(string $email): void
    {
        $this->db->execute('UPDATE ' . $this->db->table('cal_accounts') . ' SET last_sync = ? WHERE email = ?', [Clock::now(), $email]);
    }

    /** Removes the local copy and the access data only; nothing at Google is touched. */
    public function disconnect(string $email): void
    {
        $this->forget($email, false);
        $this->db->execute('DELETE FROM ' . $this->db->table('cal_accounts') . ' WHERE email = ?', [$email]);
    }

    private function forget(string $email, bool $icloud): void
    {
        $table = $this->db->table('calendars');
        foreach ($this->db->all("SELECT id, google_id FROM {$table} WHERE email = ?", [$email]) as $row) {
            if (self::isICloud((string) $row['google_id']) !== $icloud) {
                continue;
            }
            foreach (['cal_events', 'cal_objects'] as $data) {
                $this->db->execute('DELETE FROM ' . $this->db->table($data) . ' WHERE email = ? AND calendar_id = ?', [$email, $row['id']]);
            }
            $this->db->execute("DELETE FROM {$table} WHERE email = ? AND id = ?", [$email, $row['id']]);
        }
    }

    /** @return array<int, array{id: int, google_id: string, name: string, color: int, writable: bool, primary: bool, selected: bool, sync_token: string, window_key: string}> */
    public function calendars(string $email): array
    {
        $rows = $this->db->all('SELECT * FROM ' . $this->db->table('calendars') . ' WHERE email = ? AND missing = 0 ORDER BY is_primary DESC, name, id', [$email]);
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['id']] = [
                'id' => (int) $row['id'], 'google_id' => (string) $row['google_id'], 'name' => (string) $row['name'],
                'color' => (int) $row['color'], 'writable' => (int) $row['writable'] === 1, 'primary' => (int) $row['is_primary'] === 1,
                'selected' => (int) $row['selected'] === 1, 'sync_token' => (string) $row['sync_token'], 'window_key' => (string) $row['window_key'],
            ];
        }

        return $out;
    }

    /** @param list<array<string, mixed>> $list calendarList items; a calendar no longer listed is only hidden */
    public function saveCalendars(string $email, array $list): void
    {
        if ($list === []) {
            return;
        }
        $table = $this->db->table('calendars');
        $known = [];
        $icloud = self::isICloud((string) ($list[0]['id'] ?? ''));
        foreach ($this->db->all("SELECT id, google_id FROM {$table} WHERE email = ?", [$email]) as $row) {
            $known[(string) $row['google_id']] = (int) $row['id'];
            if (self::isICloud((string) $row['google_id']) === $icloud) {
                $this->db->execute("UPDATE {$table} SET missing = 1 WHERE id = ?", [$row['id']]);
            }
        }
        foreach ($list as $item) {
            $id = (string) ($item['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $values = [
                mb_substr((string) ($item['summaryOverride'] ?? $item['summary'] ?? $id), 0, 200),
                self::colorSlot((string) ($item['backgroundColor'] ?? '')),
                in_array($item['accessRole'] ?? '', ['owner', 'writer'], true) ? 1 : 0,
                !empty($item['primary']) ? 1 : 0,
            ];
            if (isset($known[$id])) {
                $this->db->execute("UPDATE {$table} SET name = ?, color = ?, writable = ?, is_primary = ?, missing = 0 WHERE id = ?", [...$values, $known[$id]]);
            } else {
                $this->db->execute(
                    "INSERT INTO {$table} (name, color, writable, is_primary, selected, email, google_id) VALUES (?, ?, ?, ?, ?, ?, ?)",
                    [...$values, !empty($item['selected']) || !empty($item['primary']) ? 1 : 0, $email, $id]
                );
            }
        }
    }

    /** @param list<int> $ids */
    public function select(string $email, array $ids): void
    {
        foreach ($this->calendars($email) as $id => $calendar) {
            $this->db->execute('UPDATE ' . $this->db->table('calendars') . ' SET selected = ? WHERE id = ? AND email = ?', [in_array($id, $ids, true) ? 1 : 0, $id, $email]);
        }
    }

    public function setSyncToken(string $email, int $calendarId, string $token): void
    {
        $this->db->execute('UPDATE ' . $this->db->table('calendars') . ' SET sync_token = ? WHERE id = ? AND email = ?', [$token, $calendarId, $email]);
    }

    public function setWindow(string $email, int $calendarId, string $key): void
    {
        $this->db->execute('UPDATE ' . $this->db->table('calendars') . ' SET window_key = ? WHERE id = ? AND email = ?', [$key, $calendarId, $email]);
    }

    /**
     * Stores one event resource; a cancelled one is removed, nothing else ever is.
     *
     * @param array<string, mixed> $item
     */
    public function apply(string $email, int $calendarId, array $item, bool $instance = false): void
    {
        $eventId = (string) ($item['id'] ?? '');
        if ($eventId === '') {
            return;
        }
        if (($item['status'] ?? '') === 'cancelled') {
            $this->remove($email, $calendarId, $eventId);

            return;
        }
        $start = self::moment($item['start'] ?? null);
        $end = self::moment($item['end'] ?? null) ?? $start;
        if ($start === null) {
            return;
        }
        $row = [
            'email' => $email, 'calendar_id' => $calendarId, 'event_id' => $eventId, 'is_instance' => $instance ? 1 : 0,
            'series_id' => (string) ($item['recurringEventId'] ?? ''), 'recurring' => isset($item['recurrence']) || isset($item['recurringEventId']) ? 1 : 0,
            'title' => mb_substr((string) ($item['summary'] ?? ''), 0, 500), 'location' => mb_substr((string) ($item['location'] ?? ''), 0, 500),
            'description' => mb_strcut((string) ($item['description'] ?? ''), 0, 60000), 'all_day' => $start['date'] !== '' ? 1 : 0,
            'start_ts' => $start['ts'], 'end_ts' => $end['ts'], 'start_date' => $start['date'], 'end_date' => $end['date'],
            'etag' => (string) ($item['etag'] ?? ''),
        ];
        $columns = array_keys($row);
        $update = implode(', ', array_map(static fn (string $c): string => "{$c} = VALUES({$c})", array_slice($columns, 4)));
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('cal_events') . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')'
            . ' ON DUPLICATE KEY UPDATE ' . $update,
            array_values($row)
        );
    }

    /** One event, and for a series its expanded copies too. */
    public function remove(string $email, int $calendarId, string $eventId): void
    {
        $this->db->execute(
            'DELETE FROM ' . $this->db->table('cal_events') . ' WHERE email = ? AND calendar_id = ? AND (event_id = ? OR series_id = ?)',
            [$email, $calendarId, $eventId, $eventId]
        );
    }

    /**
     * After a complete full sync: drops rows Google no longer knows. Not called with an empty set.
     *
     * @param list<string> $ids
     */
    public function keepOnly(string $email, int $calendarId, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $keep = array_flip($ids);
        $rows = $this->db->all('SELECT event_id FROM ' . $this->db->table('cal_events') . ' WHERE email = ? AND calendar_id = ? AND is_instance = 0', [$email, $calendarId]);
        foreach ($rows as $row) {
            if (!isset($keep[(string) $row['event_id']])) {
                $this->remove($email, $calendarId, (string) $row['event_id']);
            }
        }
    }

    /**
     * Replaces the derived copies of repeating events after they were read completely.
     *
     * @param list<array<string, mixed>> $items
     */
    public function replaceInstances(string $email, int $calendarId, array $items): void
    {
        $this->db->execute('DELETE FROM ' . $this->db->table('cal_events') . ' WHERE email = ? AND calendar_id = ? AND is_instance = 1', [$email, $calendarId]);
        foreach ($items as $item) {
            if (isset($item['recurringEventId']) && ($item['status'] ?? '') !== 'cancelled') {
                $this->apply($email, $calendarId, $item, true);
            }
        }
    }

    public function hasSeries(string $email, int $calendarId): bool
    {
        return $this->db->first('SELECT id FROM ' . $this->db->table('cal_events') . " WHERE email = ? AND calendar_id = ? AND is_instance = 0 AND (recurring = 1 OR series_id <> '') LIMIT 1", [$email, $calendarId]) !== null;
    }

    /** @return array<string, mixed>|null */
    public function event(string $email, int $id): ?array
    {
        return $this->db->first('SELECT * FROM ' . $this->db->table('cal_events') . ' WHERE id = ? AND email = ?', [$id, $email]);
    }

    /**
     * Events of the selected calendars grouped by local day, from $from to $to (Y-m-d, inclusive).
     * Series masters and stored exceptions are skipped: their expanded copies are shown.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function days(string $email, string $from, string $to): array
    {
        $zone = DateFormat::zone();
        $first = new DateTimeImmutable($from . ' 00:00', $zone);
        $after = (new DateTimeImmutable($to . ' 00:00', $zone))->modify('+1 day');
        $rows = $this->db->all(
            'SELECT e.*, c.color, c.name AS calendar FROM ' . $this->db->table('cal_events') . ' e JOIN ' . $this->db->table('calendars') . ' c ON c.id = e.calendar_id'
            . " WHERE e.email = ? AND c.selected = 1 AND c.missing = 0 AND (e.is_instance = 1 OR (e.recurring = 0 AND e.series_id = ''))"
            . ' AND ((e.all_day = 0 AND e.start_ts < ? AND e.end_ts >= ?) OR (e.all_day = 1 AND e.start_date <= ? AND e.end_date > ?))'
            . ' ORDER BY e.all_day DESC, e.start_ts, e.title, e.id',
            [$email, $after->getTimestamp(), $first->getTimestamp(), $to, $from]
        );
        $days = [];
        foreach ($rows as $row) {
            if ((int) $row['all_day'] === 1) {
                $day = new DateTimeImmutable($row['start_date'] . ' 00:00', $zone);
                $end = new DateTimeImmutable($row['end_date'] . ' 00:00', $zone);
            } else {
                $day = (new DateTimeImmutable('@' . $row['start_ts']))->setTimezone($zone);
                $end = (new DateTimeImmutable('@' . max((int) $row['start_ts'] + 1, (int) $row['end_ts'])))->setTimezone($zone);
                $day = $day->setTime(0, 0);
            }
            for ($d = max($day, $first); $d < $end && $d < $after; $d = $d->modify('+1 day')) {
                $days[$d->format('Y-m-d')][] = $row;
            }
        }

        return $days;
    }

    /** @return array{ts: int, date: string}|null from a Google start/end object */
    private static function moment(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($value['date'] ?? '')) === 1) {
            return ['ts' => (new DateTimeImmutable($value['date'], new DateTimeZone('UTC')))->getTimestamp(), 'date' => (string) $value['date']];
        }
        $time = strtotime((string) ($value['dateTime'] ?? ''));

        return $time === false ? null : ['ts' => $time, 'date' => ''];
    }

    /** The nearest of the six label colours (tokens.css) to Google's calendar colour. */
    public static function colorSlot(string $hex): int
    {
        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $hex, $m) !== 1) {
            return 1;
        }
        [$r, $g, $b] = [hexdec($m[1]), hexdec($m[2]), hexdec($m[3])];
        $max = max($r, $g, $b);
        $d = $max - min($r, $g, $b);
        if ($d === 0) {
            return 1;
        }
        $hue = 60 * match ($max) {
            $r => fmod(($g - $b) / $d + 6, 6),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };
        $hues = [1 => 205, 2 => 140, 3 => 30, 4 => 5, 5 => 270, 6 => 50];
        $best = 1;
        $distance = 360.0;
        foreach ($hues as $slot => $target) {
            $gap = min(abs($hue - $target), 360 - abs($hue - $target));
            if ($gap < $distance) {
                [$best, $distance] = [$slot, $gap];
            }
        }

        return $best;
    }

    private static function seal(string $plain): string
    {
        return Crypto::encrypt($plain, self::key());
    }

    private static function key(): string
    {
        return Crypto::deriveKey(Crypto::masterKey(), 'calendar');
    }
}
