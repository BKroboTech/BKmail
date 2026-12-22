<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Reads the first event of an invitation (.ics, text/calendar), for the card and "add to calendar" (SPEC §9E, §9I).
 * Nothing in the file is followed or executed; text is cut to a safe length.
 */
final class Calendar
{
    private const MAX_BYTES = 200_000;

    /** @return array{title: string, start: int, end: int|null, allDay: bool, location: string, organizer: string, uid: string, rrule: string, zone: string}|null */
    public static function parse(string $ics): ?array
    {
        if ($ics === '' || strlen($ics) > self::MAX_BYTES || stripos($ics, 'BEGIN:VEVENT') === false) {
            return null;
        }
        $lines = preg_split('/\r\n|\n|\r/', (string) preg_replace('/\r?\n[ \t]/', '', $ics)) ?: [];
        $inEvent = false;
        $props = [];
        foreach ($lines as $line) {
            $upper = strtoupper(trim($line));
            if ($upper === 'BEGIN:VEVENT') {
                $inEvent = true;
                continue;
            }
            if ($upper === 'END:VEVENT') {
                break;
            }
            if (!$inEvent || !str_contains($line, ':')) {
                continue;
            }
            [$head, $value] = explode(':', $line, 2);
            $parts = explode(';', $head);
            $name = strtoupper(trim(array_shift($parts)));
            $params = [];
            foreach ($parts as $part) {
                [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
                $params[strtoupper($k)] = trim($v, '"');
            }
            $props[$name] ??= ['value' => $value, 'params' => $params];
        }
        if (!isset($props['DTSTART'])) {
            return null;
        }
        $start = self::time($props['DTSTART']['value'], $props['DTSTART']['params']);
        if ($start === null) {
            return null;
        }
        $end = isset($props['DTEND']) ? self::time($props['DTEND']['value'], $props['DTEND']['params']) : null;
        $organizer = $props['ORGANIZER'] ?? null;
        $who = '';
        if ($organizer !== null) {
            $who = $organizer['params']['CN'] ?? '';
            if ($who === '') {
                $who = (string) preg_replace('/^mailto:/i', '', $organizer['value']);
            }
        }

        return [
            'title' => self::text($props['SUMMARY']['value'] ?? '', 200),
            'start' => $start['ts'],
            'end' => $end['ts'] ?? null,
            'allDay' => $start['allDay'],
            'location' => self::text($props['LOCATION']['value'] ?? '', 200),
            'organizer' => self::text($who, 120),
            'uid' => self::text($props['UID']['value'] ?? '', 250),
            'rrule' => preg_match('/^[A-Z0-9=;,+\-]{1,300}$/i', trim($props['RRULE']['value'] ?? '')) === 1 ? trim($props['RRULE']['value']) : '',
            'zone' => in_array($props['DTSTART']['params']['TZID'] ?? '', timezone_identifiers_list(), true) ? $props['DTSTART']['params']['TZID'] : 'UTC',
        ];
    }

    /**
     * @param array<string, string> $params
     * @return array{ts: int, allDay: bool}|null
     */
    private static function time(string $value, array $params): ?array
    {
        $value = trim($value);
        if (preg_match('/^(\d{8})$/', $value) === 1) {
            $date = DateTimeImmutable::createFromFormat('!Ymd', $value, new DateTimeZone('UTC'));

            return $date === false ? null : ['ts' => $date->getTimestamp(), 'allDay' => true];
        }
        if (preg_match('/^(\d{8}T\d{6})(Z?)$/', $value, $m) !== 1) {
            return null;
        }
        $zone = 'UTC';
        if ($m[2] === '' && isset($params['TZID']) && in_array($params['TZID'], timezone_identifiers_list(), true)) {
            $zone = $params['TZID'];
        }
        $date = DateTimeImmutable::createFromFormat('!Ymd\THis', $m[1], new DateTimeZone($zone));

        return $date === false ? null : ['ts' => $date->getTimestamp(), 'allDay' => false];
    }

    private static function text(string $value, int $max): string
    {
        $value = str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], [' ', ' ', ',', ';', '\\'], $value);
        $value = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_scrub($value, 'UTF-8'));

        return trim(mb_substr($value, 0, $max));
    }
}
