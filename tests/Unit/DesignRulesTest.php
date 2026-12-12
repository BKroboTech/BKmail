<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Paths;
use PHPUnit\Framework\TestCase;

/**
 * CLAUDE.md rules 6–7 and SPEC §10: colors and sizes only from tokens.css, no
 * inline styles or scripts (strict CSP), no external CDN, fonts self-hosted.
 */
final class DesignRulesTest extends TestCase
{
    /** @return list<string> */
    private static function files(string $dir, string $extension): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(Paths::root($dir), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === $extension) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    public function testComponentCssUsesOnlyTokens(): void
    {
        foreach (self::files('public_html/assets/css', 'css') as $file) {
            if (basename($file) === 'tokens.css') {
                continue;
            }
            $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($file));
            self::assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b|rgba?\(|hsla?\(/', $css, basename($file) . ' must use tokens.css colors');
        }
    }

    public function testEveryCssVariableIsDefined(): void
    {
        $tokens = (string) file_get_contents(Paths::root('public_html/assets/css/tokens.css'));
        preg_match_all('/(--[a-z0-9-]+)\s*:/', $tokens, $defined);
        $defined = array_unique($defined[1]);
        foreach (self::files('public_html/assets/css', 'css') as $file) {
            preg_match_all('/var\((--[a-z0-9-]+)/', (string) file_get_contents($file), $used);
            foreach (array_unique($used[1]) as $name) {
                self::assertContains($name, $defined, basename($file) . ' uses undefined ' . $name);
            }
        }
    }

    public function testTokensDefineEveryColorForBothThemes(): void
    {
        $tokens = (string) file_get_contents(Paths::root('public_html/assets/css/tokens.css'));
        $blocks = preg_split('/@media \(prefers-color-scheme: dark\)|:root\[data-theme="dark"\]/', $tokens) ?: [];
        self::assertCount(3, $blocks);
        // Each dark block ends at its first closing brace of the :root rule.
        preg_match_all('/(--[a-z0-9-]+):/', explode('}', $blocks[1])[0], $autoDark);
        preg_match_all('/(--[a-z0-9-]+):/', explode('}', $blocks[2])[0], $forcedDark);
        self::assertSame($autoDark[1], $forcedDark[1], 'Automatic and forced dark mode must define the same tokens');
    }

    public function testViewsHaveNoInlineStylesOrScripts(): void
    {
        foreach (self::files('app/Views', 'php') as $file) {
            $html = (string) file_get_contents($file);
            $name = substr($file, strlen(Paths::root('app/Views')) + 1);
            self::assertStringNotContainsString('style="', $html, $name);
            self::assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)[^>]*>/i', $html, $name . ': inline script');
            self::assertDoesNotMatchRegularExpression('/\son[a-z]+="/i', $html, $name . ': inline event handler');
        }
    }

    public function testNoExternalResources(): void
    {
        $files = array_merge(
            self::files('app/Views', 'php'),
            self::files('public_html/assets/css', 'css'),
            self::files('public_html/assets/js', 'js'),
        );
        foreach ($files as $file) {
            self::assertDoesNotMatchRegularExpression('#(src|href)=["\']?(https?:)?//|url\(["\']?(https?:)?//|import\s.*from\s+["\']https?:#i', (string) file_get_contents($file), basename($file));
        }
    }

    public function testPoppinsIsSelfHostedWithItsLicense(): void
    {
        self::assertFileExists(Paths::root('public_html/assets/fonts/poppins/OFL.txt'));
        $css = (string) file_get_contents(Paths::root('public_html/assets/css/fonts.css'));
        preg_match_all('#url\("\.\./fonts/poppins/([a-z0-9-]+\.woff2)"\)#', $css, $m);
        self::assertCount(10, $m[1]);
        foreach ($m[1] as $font) {
            self::assertFileExists(Paths::root('public_html/assets/fonts/poppins/' . $font));
        }
        foreach ([400, 500, 600, 700, 800] as $weight) {
            self::assertStringContainsString('font-weight: ' . $weight . ';', $css);
        }
    }
}
