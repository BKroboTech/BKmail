<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use App\Core\Paths;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testDotNotationAndTypedGetters(): void
    {
        $c = new Config(['db' => ['host' => 'localhost', 'port' => 3306], 'app' => ['debug' => false]]);
        self::assertSame('localhost', $c->get('db.host'));
        self::assertSame('3306', $c->string('db.port'));
        self::assertNull($c->get('db.missing'));
        self::assertSame('x', $c->get('a.b.c', 'x'));
        self::assertFalse($c->bool('app.debug', true));
        self::assertTrue($c->bool('app.nope', true));
        self::assertSame('', $c->string('db'));
    }

    public function testMissingFileGivesEmptyConfig(): void
    {
        self::assertTrue(Config::load('/nonexistent/config.php')->isEmpty());
    }

    public function testSampleConfigLoads(): void
    {
        $c = Config::load(Paths::root('config/config.example.php'));
        self::assertSame('bkm_', $c->get('db.prefix'));
        self::assertSame('ssl', $c->get('mail.imap.encryption'));
        self::assertFalse($c->bool('app.debug', true));
    }
}
