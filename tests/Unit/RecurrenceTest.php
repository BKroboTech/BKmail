<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Recurrence;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RecurrenceTest extends TestCase
{
    /** @return iterable<string, array{string, string, list<string>}> */
    public static function rules(): iterable
    {
        yield 'every second day' => ['FREQ=DAILY;INTERVAL=2;COUNT=3', '2026-01-30', ['2026-01-30', '2026-02-01', '2026-02-03']];
        yield 'two weekdays' => ['FREQ=WEEKLY;BYDAY=MO,TH;COUNT=4', '2026-06-04', ['2026-06-04', '2026-06-08', '2026-06-11', '2026-06-15']];
        yield 'day 31 skips short months' => ['FREQ=MONTHLY;COUNT=3', '2026-01-31', ['2026-01-31', '2026-03-31', '2026-05-31']];
        yield 'second Tuesday' => ['FREQ=MONTHLY;BYDAY=2TU;COUNT=2', '2026-06-09', ['2026-06-09', '2026-07-14']];
        yield 'last workday' => ['FREQ=MONTHLY;BYDAY=MO,TU,WE,TH,FR;BYSETPOS=-1;COUNT=2', '2026-05-29', ['2026-05-29', '2026-06-30']];
        yield 'leap day' => ['FREQ=YEARLY;COUNT=2', '2024-02-29', ['2024-02-29', '2028-02-29']];
        yield 'fourth Thursday of November' => ['FREQ=YEARLY;BYMONTH=11;BYDAY=4TH;COUNT=2', '2026-11-26', ['2026-11-26', '2027-11-25']];
        yield 'until' => ['FREQ=DAILY;UNTIL=20260103T235959Z', '2026-01-01', ['2026-01-01', '2026-01-02', '2026-01-03']];
        yield 'unknown rule keeps the first' => ['FREQ=YEARLY;BYWEEKNO=2', '2026-01-05', ['2026-01-05']];
    }

    /** @param list<string> $expected */
    #[DataProvider('rules')]
    public function testStarts(string $rule, string $start, array $expected): void
    {
        $zone = new DateTimeZone('Europe/Berlin');
        $starts = Recurrence::starts($rule, new DateTimeImmutable($start . ' 09:00', $zone), new DateTimeImmutable('2030-01-01', $zone));
        self::assertSame($expected, array_map(static fn (DateTimeImmutable $d): string => $d->format('Y-m-d'), $starts));
    }
}
