<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Paths;
use App\Http\Request;
use App\Setup\Requirements;
use PHPUnit\Framework\TestCase;
use Tests\Support\TempDirs;

final class RequirementsTest extends TestCase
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

    /**
     * @param list<array{key: string, status: string, detail: string}> $checks
     */
    private static function statusOf(array $checks, string $key, ?string $detail = null): string
    {
        foreach ($checks as $c) {
            if ($c['key'] === $key && ($detail === null || $c['detail'] === $detail)) {
                return $c['status'];
            }
        }
        self::fail('No check ' . $key);
    }

    public function testThisEnvironmentPassesAndCreatesStorageFolders(): void
    {
        $checks = Requirements::check(new Request('GET', '/', server: ['HTTPS' => 'on']));
        self::assertTrue(Requirements::passes($checks));
        self::assertSame('ok', self::statusOf($checks, 'https'));
        foreach (Requirements::STORAGE_DIRS as $dir) {
            self::assertDirectoryExists(Paths::storage($dir));
        }
    }

    public function testOldPhpBlocks(): void
    {
        $checks = Requirements::check(new Request('GET', '/'), '8.1.27');
        self::assertSame('fail', self::statusOf($checks, 'php'));
        self::assertFalse(Requirements::passes($checks));
    }

    public function testPlainHttpOnlyWarns(): void
    {
        $checks = Requirements::check(new Request('GET', '/'));
        self::assertSame('warn', self::statusOf($checks, 'https'));
        self::assertTrue(Requirements::passes($checks));
    }

    public function testMissingConfigFolderBlocks(): void
    {
        rmdir(Paths::config());
        $checks = Requirements::check(new Request('GET', '/'));
        self::assertSame('fail', self::statusOf($checks, 'config'));
        self::assertFalse(Requirements::passes($checks));
    }

    public function testRequiredExtensionsAreListed(): void
    {
        foreach (['openssl', 'sodium', 'mbstring', 'pdo_mysql', 'zip'] as $ext) {
            self::assertContains($ext, Requirements::REQUIRED_EXTENSIONS);
        }
    }
}
