<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Paths;
use App\Setup\ConfigWriter;
use PHPUnit\Framework\TestCase;
use Tests\Support\TempDirs;

final class ConfigWriterTest extends TestCase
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

    public function testWritesLoadableConfigAtomically(): void
    {
        $config = ['app' => ['name' => "O'Reilly \\ BKmail", 'debug' => false], 'db' => ['password' => "p'a\"ss"]];
        ConfigWriter::write(Paths::configFile(), $config);

        self::assertSame($config, require Paths::configFile());
        self::assertSame(['config.php'], array_values(array_diff(scandir(Paths::config()) ?: [], ['.', '..'])));
        self::assertStringStartsWith("<?php\n\ndeclare(strict_types=1);", (string) file_get_contents(Paths::configFile()));
    }
}
