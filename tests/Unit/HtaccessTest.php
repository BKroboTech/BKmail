<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Paths;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Private folders must never be served, even if they end up inside the web root (SPEC §4).
 */
final class HtaccessTest extends TestCase
{
    /** @return list<array{string}> */
    public static function privateFolders(): array
    {
        return [['app'], ['config'], ['storage'], ['vendor'], ['cron'], ['database']];
    }

    #[DataProvider('privateFolders')]
    public function testPrivateFolderDeniesAll(string $folder): void
    {
        $file = Paths::root($folder . '/.htaccess');
        self::assertFileExists($file);
        $text = (string) file_get_contents($file);
        self::assertStringContainsString('Require all denied', $text);
        self::assertStringContainsString('Deny from all', $text);
    }

    public function testWebRootHasOnlyTheFrontController(): void
    {
        $php = glob(Paths::root('public_html') . '/*.php') ?: [];
        self::assertSame(['index.php'], array_map('basename', $php));
        $text = (string) file_get_contents(Paths::root('public_html/.htaccess'));
        self::assertStringContainsString('Options -Indexes', $text);
        self::assertStringContainsString('RewriteRule ^ index.php [L]', $text);
        self::assertStringContainsString('RewriteRule ^ https://', $text);
    }

    public function testProjectRootForwardsIntoWebRoot(): void
    {
        $text = (string) file_get_contents(Paths::root('.htaccess'));
        self::assertStringContainsString('public_html/$1', $text);
        self::assertMatchesRegularExpression('#\^\(app\|config\|storage#', $text);
    }
}
