<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DateFormat;
use DateTimeImmutable;
use DateTimeZone;

/**
 * iCalendar objects of iCloud (SPEC §9I): read into the Google event shape, create,
 * and change single lines so that everything unknown stays as it was.
 */
final class ICalendar
{
    private const MAX_INSTANCES = 500;

    /**
     * The stored event of an object: the series master, or the only event.
     *
     * @return array<string, mixed>|null
     */
    public static function item(string $ics, string $id, string $etag, DateTimeZone $zone): ?array
    {
        $events = self::events($ics);
        if ($events === []) {
            return null;
        }
        $master = self::master($events) ?? $events[0];
        $item = self::shape($master, $zone);
        if ($item === null) {
            return null;
        }
        if (self::repeats($events)) {
            $item['recurrence'] = ['RRULE:' . ($master['RRULE'][0]['value'] ?? '')];
        }

        return ['id' => $id, 'etag' => $etag] + $item;
    }

    /**
     * The occurrences of a repeating object that touch the window.
     *
     * @return list<array<string, mixed>>
     */
    public static function instances(string $ics, string $id, string $etag, DateTimeZone $zone, DateTimeImmutable $from, DateTimeImmutable $before): array
    {
        $events = self::events($ics);
        if (!self::repeats($events)) {
            return [];
        }
        $master = self::master($events);
        $occurrences = [];
        $start = $master === null ? null : self::moment($master['DTSTART'][0] ?? null, $zone);
        if ($master !== null && $start !== null && ($master['STATUS'][0]['value'] ?? '') !== 'CANCELLED') {
            $length = self::length($master, $start, $zone);
            $starts = isset($master['RRULE']) ? Recurrence::starts($master['RRULE'][0]['value'], $start['at'], $before) : [$start['at']];
            foreach (['RDATE' => true, 'EXDATE' => false] as $name => $add) {
                foreach ($master[$name] ?? [] as $line) {
                    foreach (explode(',', $line['value']) as $value) {
                        $date = self::moment(['value' => $value, 'params' => $line['params']], $zone);
                        if ($date === null) {
                            continue;
                        }
                        $key = self::key($date['at'], $start['allDay']);
                        $starts = array_values(array_filter($starts, static fn (DateTimeImmutable $s): bool => self::key($s, $start['allDay']) !== $key));
                        if ($add) {
                            $starts[] = $date['at'];
                        }
                    }
                }
            }
            foreach ($starts as $at) {
                $end = $start['allDay'] ? $at->modify('+' . intdiv($length, 86400) . ' days') : $at->setTimestamp($at->getTimestamp() + $length);
                if ($at < $before && $end >= $from) {
                    $occurrences[self::key($at, $start['allDay'])] = [
                        'start' => self::stamp($at, $start['allDay']), 'end' => self::stamp($end, $start['allDay']),
                    ] + self::texts($master);
                }
            }
        }
        // Single occurrences that were moved or changed replace the calculated ones.
        foreach ($events as $event) {
            $original = self::moment($event['RECURRENCE-ID'][0] ?? null, $zone);
            if ($original === null) {
                continue;
            }
            $key = self::key($original['at'], $original['allDay']);
            unset($occurrences[$key]);
            $item = ($event['STATUS'][0]['value'] ?? '') === 'CANCELLED' ? null : self::shape($event, $zone);
            $moved = self::moment($event['DTSTART'][0] ?? null, $zone);
            if ($item !== null && $moved !== null && $moved['at'] < $before && $moved['at'] >= $from->modify('-31 days')) {
                $occurrences[$key] = $item;
            }
        }
        $out = [];
        foreach (array_slice($occurrences, 0, self::MAX_INSTANCES, true) as $key => $item) {
            $out[] = ['id' => $id . '_' . $key, 'recurringEventId' => $id, 'etag' => $etag] + $item;
        }

        return $out;
    }

    /**
     * A new object for the given fields.
     *
     * @param array<string, mixed> $event
     */
    public static function create(array $event, string $uid, int $now): string
    {
        $empty = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//BKroboTech//BKmail//EN\r\nBEGIN:VEVENT\r\nUID:" . $uid . "\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

        return self::change($empty, $event, $now);
    }

    /**
     * Replaces only the lines of the changed fields in the (single or master) event.
     *
     * @param array<string, mixed> $changes
     */
    public static function change(string $ics, array $changes, int $now): string
    {
        $lines = self::unfold($ics);
        $new = [];
        $drop = ['DTSTAMP', 'LAST-MODIFIED'];
        $new[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z', $now);
        $new[] = 'LAST-MODIFIED:' . gmdate('Ymd\THis\Z', $now);
        foreach (['summary' => 'SUMMARY', 'location' => 'LOCATION', 'description' => 'DESCRIPTION'] as $field => $name) {
            if (array_key_exists($field, $changes)) {
                $drop[] = $name;
                if ((string) $changes[$field] !== '') {
                    $new[] = $name . ':' . self::escape((string) $changes[$field]);
                }
            }
        }
        foreach (['start' => 'DTSTART', 'end' => 'DTEND'] as $field => $name) {
            if (is_array($changes[$field] ?? null)) {
                array_push($drop, $name, 'DURATION');
                $new[] = $name . self::when($changes[$field]);
            }
        }
        $blocks = [];
        $open = null;
        $depth = 0;
        foreach ($lines as $i => $line) {
            $upper = strtoupper($line);
            if ($upper === 'BEGIN:VEVENT') {
                $open = ['from' => $i, 'exception' => false];
                $depth = 0;
            } elseif ($open !== null && str_starts_with($upper, 'BEGIN:')) {
                $depth++;
            } elseif ($open !== null && $upper === 'END:VEVENT') {
                $blocks[] = $open + ['to' => $i];
                $open = null;
            } elseif ($open !== null && str_starts_with($upper, 'END:')) {
                $depth--;
            } elseif ($open !== null && $depth === 0 && str_starts_with($upper, 'RECURRENCE-ID')) {
                $open['exception'] = true;
            }
        }
        $target = array_values(array_filter($blocks, static fn (array $b): bool => !$b['exception']))[0] ?? null;
        if ($target === null) {
            return $ics;
        }
        $body = [];
        $depth = 0;
        $sequence = 0;
        for ($i = $target['from'] + 1; $i < $target['to']; $i++) {
            $line = $lines[$i];
            $upper = strtoupper($line);
            $depth += str_starts_with($upper, 'BEGIN:') ? 1 : 0;
            $name = (string) preg_replace('/[;:].*$/s', '', $upper);
            if ($depth === 0 && $name === 'SEQUENCE') {
                $sequence = (int) substr($line, 9);
            } elseif ($depth > 0 || !in_array($name, $drop, true)) {
                $body[] = $line;
            }
            $depth -= str_starts_with($upper, 'END:') ? 1 : 0;
        }
        $new[] = 'SEQUENCE:' . ($sequence + (isset($changes['start']) ? 1 : 0));
        // Own properties go before the alarms.
        $at = 0;
        while ($at < count($body) && !str_starts_with(strtoupper($body[$at]), 'BEGIN:')) {
            $at++;
        }
        array_splice($body, $at, 0, $new);
        array_splice($lines, $target['from'] + 1, $target['to'] - $target['from'] - 1, $body);

        return self::fold($lines);
    }

    /** An invitation as a calendar object: nobody is to be written to by the server. */
    public static function invitation(string $ics, string $uid): string
    {
        $lines = array_values(array_filter(
            self::unfold($ics),
            static fn (string $l): bool => preg_match('/^(METHOD|ORGANIZER|ATTENDEE)[;:]/i', $l) !== 1
        ));
        $inEvent = false;
        $hasUid = false;
        foreach ($lines as $i => $line) {
            $inEvent = $inEvent || strcasecmp($line, 'BEGIN:VEVENT') === 0;
            $hasUid = $hasUid || ($inEvent && stripos($line, 'UID:') === 0);
        }
        if (!$hasUid) {
            foreach ($lines as $i => $line) {
                if (strcasecmp($line, 'BEGIN:VEVENT') === 0) {
                    array_splice($lines, $i + 1, 0, ['UID:' . $uid]);
                    break;
                }
            }
        }

        return self::fold($lines);
    }

    /** @return list<array<string, list<array{value: string, params: array<string, string>}>>> */
    private static function events(string $ics): array
    {
        $events = [];
        $props = null;
        $depth = 0;
        foreach (self::unfold($ics) as $line) {
            $upper = strtoupper($line);
            if ($upper === 'BEGIN:VEVENT') {
                $props = [];
                $depth = 0;
            } elseif ($props === null) {
                continue;
            } elseif (str_starts_with($upper, 'BEGIN:')) {
                $depth++;
            } elseif ($upper === 'END:VEVENT') {
                $events[] = $props;
                $props = null;
            } elseif (str_starts_with($upper, 'END:')) {
                $depth--;
            } elseif ($depth === 0 && preg_match('/^([A-Za-z0-9-]+)((?:;[^=;:]+=(?:"[^"]*"|[^;:]*))*):(.*)$/s', $line, $m) === 1) {
                $params = [];
                preg_match_all('/;([^=;:]+)=("[^"]*"|[^;:]*)/', $m[2], $found, PREG_SET_ORDER);
                foreach ($found as $p) {
                    $params[strtoupper($p[1])] = trim($p[2], '"');
                }
                $props[strtoupper($m[1])][] = ['value' => $m[3], 'params' => $params];
            }
        }

        return $events;
    }

    /**
     * @param list<array<string, list<array{value: string, params: array<string, string>}>>> $events
     * @return array<string, list<array{value: string, params: array<string, string>}>>|null
     */
    private static function master(array $events): ?array
    {
        foreach ($events as $event) {
            if (!isset($event['RECURRENCE-ID'])) {
                return $event;
            }
        }

        return null;
    }

    /** @param list<array<string, list<array{value: string, params: array<string, string>}>>> $events */
    private static function repeats(array $events): bool
    {
        foreach ($events as $event) {
            if (isset($event['RRULE']) || isset($event['RDATE']) || isset($event['RECURRENCE-ID'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, list<array{value: string, params: array<string, string>}>> $event
     * @return array<string, mixed>|null
     */
    private static function shape(array $event, DateTimeZone $zone): ?array
    {
        $start = self::moment($event['DTSTART'][0] ?? null, $zone);
        if ($start === null) {
            return null;
        }
        $length = self::length($event, $start, $zone);
        $end = $start['allDay'] ? $start['at']->modify('+' . intdiv($length, 86400) . ' days') : $start['at']->setTimestamp($start['at']->getTimestamp() + $length);

        return ['start' => self::stamp($start['at'], $start['allDay']), 'end' => self::stamp($end, $start['allDay'])] + self::texts($event);
    }

    /**
     * @param array<string, list<array{value: string, params: array<string, string>}>> $event
     * @return array{summary: string, location: string, description: string}
     */
    private static function texts(array $event): array
    {
        $text = static fn (string $name): string => mb_scrub((string) preg_replace_callback(
            '/\\\\(.)/s',
            static fn (array $m): string => strtolower($m[1]) === 'n' ? "\n" : $m[1],
            $event[$name][0]['value'] ?? ''
        ), 'UTF-8');

        return ['summary' => $text('SUMMARY'), 'location' => $text('LOCATION'), 'description' => $text('DESCRIPTION')];
    }

    /**
     * Seconds; whole days for all-day events.
     *
     * @param array<string, list<array{value: string, params: array<string, string>}>> $event
     * @param array{at: DateTimeImmutable, allDay: bool} $start
     */
    private static function length(array $event, array $start, DateTimeZone $zone): int
    {
        $end = self::moment($event['DTEND'][0] ?? null, $zone);
        if ($end !== null) {
            return $start['allDay']
                ? max(1, (int) $start['at']->diff($end['at'])->days) * 86400
                : max(0, $end['at']->getTimestamp() - $start['at']->getTimestamp());
        }
        if (preg_match('/^\+?P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', $event['DURATION'][0]['value'] ?? '', $m) === 1) {
            return (int) ($m[1] ?? 0) * 604800 + (int) ($m[2] ?? 0) * 86400 + (int) ($m[3] ?? 0) * 3600 + (int) ($m[4] ?? 0) * 60 + (int) ($m[5] ?? 0);
        }

        return $start['allDay'] ? 86400 : 0;
    }

    /**
     * @param array{value: string, params: array<string, string>}|null $line
     * @return array{at: DateTimeImmutable, allDay: bool}|null
     */
    private static function moment(?array $line, DateTimeZone $zone): ?array
    {
        $value = trim($line['value'] ?? '');
        if (preg_match('/^\d{8}$/', $value) === 1) {
            $at = DateTimeImmutable::createFromFormat('!Ymd', $value, $zone);

            return $at === false ? null : ['at' => $at, 'allDay' => true];
        }
        if (preg_match('/^(\d{8}T\d{6})(Z?)$/', $value, $m) !== 1) {
            return null;
        }
        if ($m[2] === 'Z') {
            $own = new DateTimeZone('UTC');
        } else {
            // A floating or unknown zone is read in the application's zone.
            $id = $line['params']['TZID'] ?? '';
            $own = in_array($id, timezone_identifiers_list(), true) ? new DateTimeZone($id) : $zone;
        }
        $at = DateTimeImmutable::createFromFormat('!Ymd\THis', $m[1], $own);

        return $at === false ? null : ['at' => $at, 'allDay' => false];
    }

    private static function key(DateTimeImmutable $at, bool $allDay): string
    {
        return $allDay ? $at->format('Ymd') : gmdate('Ymd\THis\Z', $at->getTimestamp());
    }

    /** @return array<string, string> */
    private static function stamp(DateTimeImmutable $at, bool $allDay): array
    {
        return $allDay ? ['date' => $at->format('Y-m-d')] : ['dateTime' => $at->format(DATE_RFC3339)];
    }

    /** @param array<string, string|null> $value a Google start/end object */
    private static function when(array $value): string
    {
        if (($value['date'] ?? null) !== null) {
            return ';VALUE=DATE:' . str_replace('-', '', (string) $value['date']);
        }
        $zone = DateFormat::zone((string) ($value['timeZone'] ?? 'UTC'));

        return ':' . gmdate('Ymd\THis\Z', (new DateTimeImmutable((string) ($value['dateTime'] ?? 'now'), $zone))->getTimestamp());
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n', ''], $text);
    }

    /** @return list<string> */
    private static function unfold(string $ics): array
    {
        $lines = preg_split('/\r\n|\n|\r/', (string) preg_replace('/(\r\n|\n|\r)[ \t]/', '', $ics)) ?: [];

        return array_values(array_filter($lines, static fn (string $l): bool => $l !== ''));
    }

    /** @param list<string> $lines */
    private static function fold(array $lines): string
    {
        $out = '';
        foreach ($lines as $line) {
            $limit = 75;
            while (strlen($line) > $limit) {
                $part = mb_strcut($line, 0, $limit, 'UTF-8');
                $out .= $part . "\r\n ";
                $line = substr($line, strlen($part));
                $limit = 74;
            }
            $out .= $line . "\r\n";
        }

        return $out;
    }
}
