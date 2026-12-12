<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\RateLimiter;
use PHPUnit\Framework\TestCase;

/** Wait times; the counting against the database is in tests/Integration/AuthFlowTest.php. */
final class RateLimiterTest extends TestCase
{
    public function testFourFailuresAreFree(): void
    {
        self::assertSame(0, RateLimiter::delayFor(0, 1000, 1000));
        self::assertSame(0, RateLimiter::delayFor(4, 1000, 1000));
    }

    public function testDelaysGrowOneFiveFifteenMinutes(): void
    {
        self::assertSame(60, RateLimiter::delayFor(5, 1000, 1000));
        self::assertSame(300, RateLimiter::delayFor(6, 1000, 1000));
        self::assertSame(900, RateLimiter::delayFor(7, 1000, 1000));
        self::assertSame(900, RateLimiter::delayFor(30, 1000, 1000));
    }

    public function testDelayCountsFromTheLastFailure(): void
    {
        self::assertSame(20, RateLimiter::delayFor(5, 1000, 1040));
        self::assertSame(0, RateLimiter::delayFor(5, 1000, 1060));
        self::assertSame(0, RateLimiter::delayFor(5, 1000, 5000));
    }
}
