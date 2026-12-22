<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** SPEC 9H: the shared top bar and the common page start on phones. */
final class TopbarTest extends TestCase
{
    private static function source(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function testMainTabsUseTheSharedTopBar(): void
    {
        foreach (['app/Views/mail/index.php', 'app/Views/mail/folders.php'] as $view) {
            self::assertStringContainsString('partials/topbar.php', self::source($view), $view);
        }
    }

    public function testControlsWorkWithoutScriptAndAreLabelled(): void
    {
        $bar = self::source('app/Views/partials/topbar.php');
        self::assertStringContainsString('method="get"', $bar);
        self::assertStringContainsString('action="/theme"', $bar);
        self::assertStringContainsString('csrf_field()', $bar);
        self::assertStringContainsString('aria-pressed=', $bar);
        self::assertStringContainsString('href="/settings"', $bar);
    }

    public function testPagesStartAtTheSameHeight(): void
    {
        $css = self::source('public_html/assets/css/app.css');
        $top = 'calc(var(--space-5) + var(--space-2) + env(safe-area-inset-top))';
        self::assertSame(2, substr_count($css, 'padding: ' . $top));
    }
}
