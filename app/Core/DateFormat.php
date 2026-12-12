<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Dates in the interface language without ext-intl (it is optional on shared hosting).
 * Day and month names come from lang/*.json.
 */
final class DateFormat
{
    /** "Cumartesi, 12 Aralık" / "Saturday, 12 December" */
    public static function long(int $timestamp, ?string $timezone = null): string
    {
        $date = (new DateTimeImmutable('@' . $timestamp))->setTimezone(self::zone($timezone));

        return t('date.long', [
            'weekday' => t('date.weekday.' . $date->format('w')),
            'day' => $date->format('j'),
            'month' => t('date.month.' . $date->format('n')),
        ]);
    }

    /**
     * Time column of the message list: today → "00:31", yesterday → "Dün",
     * this week → weekday, this year → "12 Ara", older → "12.12.2025".
     */
    public static function listTime(int $timestamp, int $now, ?string $timezone = null): string
    {
        $zone = self::zone($timezone);
        $date = (new DateTimeImmutable('@' . $timestamp))->setTimezone($zone);
        $days = self::daysAgo($timestamp, $now, $timezone);
        if ($days <= 0) {
            return $date->format('H:i');
        }
        if ($days === 1) {
            return t('date.yesterday');
        }
        if ($days < 7) {
            return t('date.weekday.' . $date->format('w'));
        }
        $today = (new DateTimeImmutable('@' . $now))->setTimezone($zone);
        if ($date->format('Y') === $today->format('Y')) {
            return $date->format('j') . ' ' . t('date.month_short.' . $date->format('n'));
        }

        return $date->format('d.m.Y');
    }

    /** List group of a message: today, yesterday, week or older. */
    public static function group(int $timestamp, int $now, ?string $timezone = null): string
    {
        $days = self::daysAgo($timestamp, $now, $timezone);

        return match (true) {
            $days <= 0 => 'today',
            $days === 1 => 'yesterday',
            $days < 7 => 'week',
            default => 'older',
        };
    }

    /** "00:52" in the configured time zone. */
    public static function clock(int $timestamp, ?string $timezone = null): string
    {
        return (new DateTimeImmutable('@' . $timestamp))->setTimezone(self::zone($timezone))->format('H:i');
    }

    /** Calendar days between the two moments in the configured time zone. */
    private static function daysAgo(int $timestamp, int $now, ?string $timezone): int
    {
        $zone = self::zone($timezone);
        $day = (new DateTimeImmutable('@' . $timestamp))->setTimezone($zone)->setTime(0, 0);
        $today = (new DateTimeImmutable('@' . $now))->setTimezone($zone)->setTime(0, 0);

        return (int) round(($today->getTimestamp() - $day->getTimestamp()) / 86400);
    }

    public static function zone(?string $timezone = null): DateTimeZone
    {
        $name = $timezone ?? App::config()->string('app.timezone', 'UTC');
        try {
            return new DateTimeZone($name !== '' ? $name : 'UTC');
        } catch (Throwable) {
            return new DateTimeZone('UTC');
        }
    }
}
