<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

/**
 * Start times of a repeating event (RFC 5545 RRULE) inside a window. Calculated on
 * the local clock of the event's time zone, so summer time keeps the hour.
 */
final class Recurrence
{
    private const MAX_PERIODS = 40000;
    private const DAYS = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];
    private const KNOWN = ['FREQ', 'INTERVAL', 'COUNT', 'UNTIL', 'BYDAY', 'BYMONTHDAY', 'BYMONTH', 'BYSETPOS', 'WKST'];

    /**
     * Occurrences from $start that are before $before. A rule this class does not
     * understand yields only the first one.
     *
     * @return list<DateTimeImmutable>
     */
    public static function starts(string $rule, DateTimeImmutable $start, DateTimeImmutable $before): array
    {
        $r = [];
        foreach (explode(';', strtoupper($rule)) as $part) {
            [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
            if ($k !== '') {
                $r[$k] = $v;
            }
        }
        $freq = $r['FREQ'] ?? '';
        if (!in_array($freq, ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], true) || array_diff(array_keys($r), self::KNOWN) !== []) {
            return $start < $before ? [$start] : [];
        }
        $interval = max(1, (int) ($r['INTERVAL'] ?? 1));
        $count = isset($r['COUNT']) ? (int) $r['COUNT'] : PHP_INT_MAX;
        $until = self::until($r['UNTIL'] ?? '', $start);
        $byDay = [];
        foreach (array_filter(explode(',', $r['BYDAY'] ?? '')) as $value) {
            if (preg_match('/^([+-]?\d{1,2})?(MO|TU|WE|TH|FR|SA|SU)$/', $value, $m) === 1) {
                $byDay[] = [(int) $m[1], self::DAYS[$m[2]]];
            }
        }
        $list = static fn (string $k): array => array_map('intval', array_filter(explode(',', $r[$k] ?? ''), static fn (string $v): bool => $v !== ''));
        [$byMonthDay, $byMonth, $bySetPos] = [$list('BYMONTHDAY'), $list('BYMONTH'), $list('BYSETPOS')];
        $weekStart = self::DAYS[$r['WKST'] ?? 'MO'] ?? 1;

        $day = $start->setTime(0, 0);
        $first = match ($freq) {
            'DAILY' => $day,
            'WEEKLY' => $day->modify('-' . (((int) $day->format('N') - $weekStart + 7) % 7) . ' days'),
            'MONTHLY' => $day->modify('first day of this month'),
            default => $day->setDate((int) $day->format('Y'), 1, 1),
        };
        $unit = ['DAILY' => 'days', 'WEEKLY' => 'weeks', 'MONTHLY' => 'months', 'YEARLY' => 'years'][$freq];
        [$h, $i, $s] = [(int) $start->format('H'), (int) $start->format('i'), (int) $start->format('s')];
        $out = [];
        for ($n = 0; $n < self::MAX_PERIODS && count($out) < $count; $n++) {
            $period = $first->modify('+' . ($n * $interval) . ' ' . $unit);
            if ($period >= $before || ($until !== null && $period > $until)) {
                break;
            }
            $days = self::candidates($freq, $period, $start, $byDay, $byMonthDay, $byMonth);
            if ($bySetPos !== []) {
                $picked = [];
                foreach ($bySetPos as $pos) {
                    $one = $days[$pos > 0 ? $pos - 1 : count($days) + $pos] ?? null;
                    if ($one !== null) {
                        $picked[$one->format('Ymd')] = $one;
                    }
                }
                ksort($picked);
                $days = array_values($picked);
            }
            foreach ($days as $d) {
                $at = $d->setTime($h, $i, $s);
                if ($at < $start) {
                    continue;
                }
                if (count($out) >= $count || $at >= $before || ($until !== null && $at > $until)) {
                    break;
                }
                $out[] = $at;
            }
        }

        return $out;
    }

    /**
     * @param list<array{int, int}> $byDay
     * @param list<int> $byMonthDay
     * @param list<int> $byMonth
     * @return list<DateTimeImmutable> sorted days of one period
     */
    private static function candidates(string $freq, DateTimeImmutable $period, DateTimeImmutable $start, array $byDay, array $byMonthDay, array $byMonth): array
    {
        $weekdays = array_column($byDay, 1);
        $monthOk = static fn (DateTimeImmutable $d): bool => $byMonth === [] || in_array((int) $d->format('n'), $byMonth, true);
        if ($freq === 'DAILY') {
            $ok = $monthOk($period)
                && ($weekdays === [] || in_array((int) $period->format('N'), $weekdays, true))
                && ($byMonthDay === [] || self::matchesMonthDay($period, $byMonthDay));

            return $ok ? [$period] : [];
        }
        if ($freq === 'WEEKLY') {
            $wanted = $weekdays === [] ? [(int) $start->format('N')] : $weekdays;
            $out = [];
            for ($i = 0; $i < 7; $i++) {
                $d = $period->modify("+{$i} days");
                if (in_array((int) $d->format('N'), $wanted, true) && $monthOk($d)) {
                    $out[] = $d;
                }
            }

            return $out;
        }
        if ($freq === 'YEARLY' && $byMonth === [] && $byDay !== [] && $byMonthDay === []) {
            return self::weekdaysIn($period, $period->setDate((int) $period->format('Y'), 12, 31), $byDay);
        }
        $months = $freq === 'MONTHLY' ? [(int) $period->format('n')] : ($byMonth !== [] ? $byMonth : [(int) $start->format('n')]);
        sort($months);
        $out = [];
        foreach ($months as $month) {
            $from = $period->setDate((int) $period->format('Y'), $month, 1);
            if (!$monthOk($from)) {
                continue;
            }
            $last = (int) $from->format('t');
            if ($byDay !== [] && $byMonthDay === []) {
                array_push($out, ...self::weekdaysIn($from, $from->modify('last day of this month'), $byDay));
                continue;
            }
            $numbers = [];
            foreach ($byMonthDay !== [] ? $byMonthDay : [(int) $start->format('j')] as $n) {
                $n = $n < 0 ? $last + $n + 1 : $n;
                if ($n >= 1 && $n <= $last) {
                    $numbers[$n] = $n;
                }
            }
            sort($numbers);
            foreach ($numbers as $n) {
                $d = $from->setDate((int) $from->format('Y'), $month, $n);
                if ($weekdays === [] || in_array((int) $d->format('N'), $weekdays, true)) {
                    $out[] = $d;
                }
            }
        }

        return $out;
    }

    /**
     * @param list<array{int, int}> $byDay ordinal (0 = every) and ISO weekday
     * @return list<DateTimeImmutable>
     */
    private static function weekdaysIn(DateTimeImmutable $from, DateTimeImmutable $to, array $byDay): array
    {
        $out = [];
        foreach ($byDay as [$ordinal, $weekday]) {
            $matches = [];
            $d = $from->modify('+' . (($weekday - (int) $from->format('N') + 7) % 7) . ' days');
            for (; $d <= $to; $d = $d->modify('+7 days')) {
                $matches[] = $d;
            }
            if ($ordinal !== 0) {
                $one = $matches[$ordinal > 0 ? $ordinal - 1 : count($matches) + $ordinal] ?? null;
                $matches = $one === null ? [] : [$one];
            }
            foreach ($matches as $m) {
                $out[$m->format('Ymd')] = $m;
            }
        }
        ksort($out);

        return array_values($out);
    }

    /** @param list<int> $days */
    private static function matchesMonthDay(DateTimeImmutable $d, array $days): bool
    {
        return in_array((int) $d->format('j'), $days, true) || in_array((int) $d->format('j') - (int) $d->format('t') - 1, $days, true);
    }

    private static function until(string $value, DateTimeImmutable $start): ?DateTimeImmutable
    {
        if (preg_match('/^(\d{8})(T(\d{6})(Z?))?$/', $value, $m) !== 1) {
            return null;
        }
        $zone = ($m[4] ?? '') === 'Z' ? new \DateTimeZone('UTC') : $start->getTimezone();
        $at = DateTimeImmutable::createFromFormat('!Ymd His', $m[1] . ' ' . (($m[3] ?? '') === '' ? '235959' : $m[3]), $zone);

        return $at === false ? null : $at;
    }
}
