<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Repository hygiene (SPEC §17): every tracked file is written as if the repository
 * were already public, so nothing personal or secret may ever be committed.
 *
 * Extra personal phrases are read from `local/hygiene-patterns.txt` (git-ignored,
 * one phrase per line). Without that file only the general rules apply.
 */
final class RepoHygieneTest extends TestCase
{
    /** Allowed e-mail domains: sample domains and GitHub noreply only. */
    private const ALLOWED_MAIL = '/@(([a-z0-9-]+\.)*ornek\.com|([a-z0-9-]+\.)*example\.(com|org|net)|users\.noreply\.github\.com)$/i';

    /** Binary-ish or third-party paths that are not scanned for content. */
    /** The one published contact address (SPEC §17), allowed only in these files. */
    private const PUBLIC_CONTACT = 'info@bahadirkondur.com';
    private const CONTACT_FILES = '#^(README(\.[a-z]{2})?\.md|SECURITY\.md|tests/Unit/RepoHygieneTest\.php)$#';
    private const SKIP = '#^(composer\.lock|public_html/assets/(fonts|icons|img)/)#';

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> */
    private static function files(): array
    {
        $root = self::root();
        if (!is_dir($root . '/.git')) {
            self::markTestSkipped('Not a git checkout.');
        }
        $out = @shell_exec('git -C ' . escapeshellarg($root) . ' ls-files -z');
        if (!is_string($out) || $out === '') {
            self::markTestSkipped('git is not available.');
        }

        return array_values(array_filter(explode("\0", $out), static fn (string $f): bool => $f !== ''));
    }

    /** @return list<string> */
    private static function personalPatterns(): array
    {
        $file = self::root() . '/local/hygiene-patterns.txt';
        if (!is_file($file)) {
            return [];
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return [];
        }
        $patterns = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '' && !str_starts_with($line, '#')) {
                $patterns[] = $line;
            }
        }

        return $patterns;
    }

    public function testNoSecretFilesAreTracked(): void
    {
        $tracked = self::files();
        foreach (['config/config.php', '.env', 'storage/install.lock'] as $forbidden) {
            self::assertNotContains($forbidden, $tracked);
        }
        foreach ($tracked as $f) {
            self::assertDoesNotMatchRegularExpression('#^local/#', $f, 'local/ must stay untracked.');
            self::assertDoesNotMatchRegularExpression('#(^|/)\.env(\.(?!example$).+)?$#', $f, '.env file tracked: ' . $f);
            self::assertDoesNotMatchRegularExpression('#^storage/(?!(.*\.gitkeep|\.htaccess)$)#', $f, 'storage/ must stay untracked.');
            self::assertDoesNotMatchRegularExpression('#^vendor/(?!\.htaccess$)#', $f, 'vendor/ must stay untracked.');
            self::assertDoesNotMatchRegularExpression('/\.(pem|key|p12|pfx|sql\.gz|zip)$/i', $f, 'Key or dump file tracked: ' . $f);
        }
    }

    public function testNoSecretsOrPersonalDataInContent(): void
    {
        $root = self::root();
        $patterns = self::personalPatterns();
        $problems = [];
        foreach (self::files() as $f) {
            $path = $root . '/' . $f;
            if (preg_match(self::SKIP, $f) === 1 || !is_file($path) || filesize($path) > 2_000_000) {
                continue;
            }
            $text = (string) file_get_contents($path);
            if (str_contains($text, "\0")) {
                continue; // binary
            }
            // A real key block has its base64 body right after the header; code that only builds a header does not.
            if (preg_match('/-----BEGIN [A-Z ]*PRIVATE KEY-----\s*[A-Za-z0-9+\/=]{20,}/', $text) === 1) {
                $problems[] = $f . ': private key block';
            }
            if (preg_match(self::CONTACT_FILES, $f) === 1) {
                $text = str_ireplace(self::PUBLIC_CONTACT, 'contact@example.com', $text);
            }
            if (preg_match_all('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $text, $m) > 0) {
                foreach (array_unique($m[0]) as $mail) {
                    if (preg_match(self::ALLOWED_MAIL, $mail) !== 1) {
                        $problems[] = $f . ': e-mail address ' . $mail;
                    }
                }
            }
            if (!str_starts_with($f, 'tests/')
                && preg_match_all("/['\"](password|pass|secret|private_key|vapid_private|api_key|token)['\"]\\s*=>\\s*'([^']{6,})'/i", $text, $m, PREG_SET_ORDER) > 0
            ) {
                foreach ($m as $hit) {
                    if (preg_match('/^(CHANGE_ME|change-me|your[_-].*|example.*|placeholder|\.\.\.)$/i', $hit[2]) !== 1) {
                        $problems[] = $f . ': value for ' . $hit[1];
                    }
                }
            }
            // A generated master key (32 bytes, base64) in a "key" entry.
            if (preg_match("/['\"]key['\"]\\s*=>\\s*'[A-Za-z0-9+\\/]{40,}={0,2}'/", $text) === 1) {
                $problems[] = $f . ': value for key';
            }
            foreach ($patterns as $i => $pattern) {
                if (mb_stripos($text, $pattern) !== false) {
                    // Report the pattern's line number only, never the phrase itself.
                    $problems[] = $f . ': personal phrase #' . ($i + 1) . ' from local/hygiene-patterns.txt';
                }
            }
        }
        self::assertSame([], $problems);
    }

    public function testSampleConfigHoldsOnlyPlaceholders(): void
    {
        $config = require self::root() . '/config/config.example.php';
        self::assertIsArray($config);
        self::assertSame('', $config['app']['key']);
        self::assertSame('', $config['db']['password']);
        self::assertTrue($config['mail']['imap']['verify_tls']);
        self::assertTrue($config['mail']['smtp']['verify_tls']);
    }
}
