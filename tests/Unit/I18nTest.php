<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\I18n;
use App\Core\Paths;
use PHPUnit\Framework\TestCase;

final class I18nTest extends TestCase
{
    public function testCatalogsHaveTheSameNonEmptyKeys(): void
    {
        $i18n = new I18n(Paths::root('lang'));
        $tr = $i18n->catalog('tr');
        self::assertNotEmpty($tr);
        foreach (I18n::LOCALES as $code) {
            $catalog = $i18n->catalog($code);
            self::assertSame([], array_values(array_diff(array_keys($tr), array_keys($catalog))), 'Missing in ' . $code . '.json');
            self::assertSame([], array_values(array_diff(array_keys($catalog), array_keys($tr))), 'Extra in ' . $code . '.json');
            foreach ($catalog as $key => $text) {
                self::assertNotSame('', trim($text), 'Empty text in ' . $code . ': ' . $key);
            }
        }
    }

    public function testPlaceholdersMatchBetweenLanguages(): void
    {
        $i18n = new I18n(Paths::root('lang'));
        foreach (['en', 'de'] as $code) {
            $other = $i18n->catalog($code);
            foreach ($i18n->catalog('tr') as $key => $text) {
                preg_match_all('/\{[a-z_]+\}/', $text, $a);
                preg_match_all('/\{[a-z_]+\}/', $other[$key] ?? '', $b);
                sort($a[0]);
                sort($b[0]);
                self::assertSame($a[0], $b[0], 'Placeholders differ in ' . $code . ': ' . $key);
            }
        }
    }

    public function testEveryLiteralKeyUsedInCodeExists(): void
    {
        $catalog = (new I18n(Paths::root('lang')))->catalog('tr');
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(Paths::root('app'), \FilesystemIterator::SKIP_DOTS));
        $missing = [];
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            preg_match_all("/\\bt\\('([a-z0-9_.]+)'\\s*[,)]/", (string) file_get_contents($file->getPathname()), $m);
            foreach ($m[1] as $key) {
                if (!str_ends_with($key, '.') && !isset($catalog[$key])) {
                    $missing[] = $key;
                }
            }
        }
        self::assertSame([], array_values(array_unique($missing)));
    }

    public function testDynamicKeysExist(): void
    {
        $catalog = (new I18n(Paths::root('lang')))->catalog('en');
        $keys = [];
        foreach ([404, 405, 419, 500] as $status) {
            $keys[] = 'error.' . $status . '.title';
            $keys[] = 'error.' . $status . '.message';
        }
        for ($i = 1; $i <= 6; $i++) {
            $keys[] = 'setup.step' . $i . '.title';
            $keys[] = 'setup.step' . $i . '.intro';
        }
        foreach (['php.fail', 'ext.fail', 'ext_gmp.warn', 'ext_intl.warn', 'storage.fail', 'config.fail', 'https.warn'] as $suffix) {
            $keys[] = 'setup.env.' . $suffix;
        }
        foreach (['imap', 'smtp'] as $kind) {
            foreach (['connect', 'auth'] as $result) {
                $keys[] = 'setup.mail.result.' . $kind . '_' . $result;
            }
            $keys[] = 'setup.mail.error.' . $kind . '_host';
            $keys[] = 'setup.mail.error.' . $kind . '_port';
            $keys[] = 'setup.mail.' . $kind;
        }
        foreach (['ssl', 'starttls'] as $enc) {
            $keys[] = 'setup.mail.encryption.' . $enc;
        }
        foreach (I18n::LOCALES as $code) {
            $keys[] = 'lang.' . $code;
        }
        foreach ($keys as $key) {
            self::assertArrayHasKey($key, $catalog);
        }
    }

    public function testFallbackAndParameters(): void
    {
        $i18n = new I18n(Paths::root('lang'), 'xx');
        self::assertSame('tr', $i18n->locale());
        self::assertSame('Adım 2 / 6', $i18n->t('setup.progress', ['step' => 2, 'steps' => 6]));
        $i18n->setLocale('en');
        self::assertSame('Step 2 of 6', $i18n->t('setup.progress', ['step' => 2, 'steps' => 6]));
        $i18n->setLocale('de');
        self::assertSame('Schritt 2 von 6', $i18n->t('setup.progress', ['step' => 2, 'steps' => 6]));
        self::assertSame('no.such.key', $i18n->t('no.such.key'));
    }
}
