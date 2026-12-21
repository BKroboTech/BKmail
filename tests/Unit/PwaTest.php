<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Paths;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Installable web app files (SPEC §8.7).
 */
final class PwaTest extends TestCase
{
    private static function read(string $path): string
    {
        return (string) file_get_contents(Paths::root('public_html/' . $path));
    }

    public function testManifest(): void
    {
        $manifest = json_decode(self::read('manifest.webmanifest'), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('BKmail', $manifest['name']);
        self::assertSame('standalone', $manifest['display']);
        self::assertSame('/', $manifest['start_url']);
        foreach ($manifest['icons'] as $icon) {
            self::assertFileExists(Paths::root('public_html' . strtok($icon['src'], '?')));
        }
        self::assertContains('maskable', array_column($manifest['icons'], 'purpose'));
    }

    /** @return list<array{string, int}> */
    public static function icons(): array
    {
        return [['apple-touch-icon.png', 180], ['icon-192.png', 192], ['icon-512.png', 512], ['icon-maskable-512.png', 512]];
    }

    #[DataProvider('icons')]
    public function testIconSize(string $file, int $size): void
    {
        $info = getimagesize(Paths::root('public_html/assets/icons/' . $file));
        self::assertIsArray($info);
        self::assertSame([$size, $size, IMAGETYPE_PNG], array_slice($info, 0, 3));
    }

    public function testHeadLinksManifestAndIcons(): void
    {
        $head = (string) file_get_contents(Paths::root('app/Views/partials/head.php'));
        foreach (['rel="manifest"', 'rel="apple-touch-icon"', 'apple-mobile-web-app-capable', 'apple-mobile-web-app-status-bar-style', 'icons/favicon.svg'] as $needle) {
            self::assertStringContainsString($needle, $head);
        }
    }

    public function testServiceWorkerCachesOnlyAssetsAndTheOfflinePage(): void
    {
        $sw = self::read('sw.js');
        // Exactly two writes: an asset response, and the offline page at install time.
        self::assertSame(2, substr_count($sw, 'cache.put('));
        self::assertStringContainsString('cache.put(OFFLINE, page)', $sw);
        self::assertStringContainsString("url.pathname.startsWith('/assets/')", $sw);
        self::assertStringContainsString("event.respondWith(fetch(request).catch(", $sw);
        self::assertStringContainsString("request.method !== 'GET'", $sw);
    }

    public function testServiceWorkerIsNotHeldByTheHttpCache(): void
    {
        self::assertStringContainsString('<Files "sw.js">', self::read('.htaccess'));
    }
}
