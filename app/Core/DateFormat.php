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
