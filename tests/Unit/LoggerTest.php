<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Logger;
use App\Core\Paths;
use PHPUnit\Framework\TestCase;
use Tests\Support\TempDirs;

final class LoggerTest extends TestCase
{
    use TempDirs;

    protected function setUp(): void
    {
        $this->useTempDirs();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirs();
    }

    public function testEmailAddressesAreMasked(): void
    {
        self::assertSame('i***@ornek.com', Logger::maskEmail('info@ornek.com'));
        self::assertSame('From a***@example.com to b***@ornek.com', Logger::maskEmail('From ayse.yilmaz@Example.com to b@ornek.com'));
        self::assertSame('no address here', Logger::maskEmail('no address here'));
    }

    public function testMysqlQuotedValuesAreRemoved(): void
    {
        self::assertSame(
            "SQLSTATE[23000]: Duplicate entry '[value]' for key 'PRIMARY'",
            Logger::redact("SQLSTATE[23000]: Duplicate entry 'info@ornek.com' for key 'PRIMARY'")
        );
    }

    public function testLogLineIsMaskedAndSingleLine(): void
    {
        Logger::warning("Login failed for info@ornek.com\nsecond line", ['user' => 'ali@example.org']);
        $files = glob(Paths::storage('logs') . '/app-*.log') ?: [];
        self::assertCount(1, $files);
        $log = (string) file_get_contents($files[0]);
        self::assertStringNotContainsString('info@ornek.com', $log);
        self::assertStringNotContainsString('ali@example.org', $log);
        self::assertStringContainsString('i***@ornek.com', $log);
        self::assertStringContainsString('a***@example.org', $log);
        self::assertSame(1, substr_count($log, "\n"));
        self::assertStringContainsString('WARNING', $log);
    }
}
