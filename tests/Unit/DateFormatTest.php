<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\App;
use App\Core\Config;
use App\Core\DateFormat;
use App\Core\I18n;
use App\Core\Paths;
use PHPUnit\Framework\TestCase;

/**
 * Dates of the message list in the configured time zone (SPEC §8.2).
 */
final class DateFormatTest extends TestCase
{
    private const NOW = 1_797_024_660; // Saturday 12 December 2026, 00:31 Istanbul time

    protected function setUp(): void
    {
        App::init(new Config(['app' => ['timezone' => 'Europe/Istanbul']]), new I18n(Paths::root('lang'), 'tr'));
    }

    public function testListTimeAndGroups(): void
    {
        $hour = 3600;
        self::assertSame('00:31', DateFormat::listTime(self::NOW, self::NOW));
        self::assertSame('today', DateFormat::group(self::NOW - 20 * 60, self::NOW));
        // 23:50 the evening before is yesterday in Istanbul, although the same UTC day.
        self::assertSame('Dün', DateFormat::listTime(self::NOW - 41 * 60, self::NOW));
        self::assertSame('yesterday', DateFormat::group(self::NOW - 41 * 60, self::NOW));
        self::assertSame('Salı', DateFormat::listTime(self::NOW - 4 * 24 * $hour, self::NOW));
        self::assertSame('week', DateFormat::group(self::NOW - 4 * 24 * $hour, self::NOW));
        self::assertSame('2 Ara', DateFormat::listTime(self::NOW - 10 * 24 * $hour, self::NOW));
        self::assertSame('older', DateFormat::group(self::NOW - 10 * 24 * $hour, self::NOW));
        self::assertSame('12.12.2025', DateFormat::listTime(self::NOW - 365 * 24 * $hour, self::NOW));
        self::assertSame('00:31', DateFormat::clock(self::NOW));
        self::assertSame('Cumartesi, 12 Aralık', DateFormat::long(self::NOW));
    }

    public function testEnglishNames(): void
    {
        App::i18n()->setLocale('en');
        self::assertSame('Yesterday', DateFormat::listTime(self::NOW - 41 * 60, self::NOW));
        self::assertSame('2 Dec', DateFormat::listTime(self::NOW - 10 * 24 * 3600, self::NOW));
    }
}
