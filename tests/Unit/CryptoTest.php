<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\App;
use App\Core\Config;
use App\Core\I18n;
use App\Core\Paths;
use App\Services\Crypto;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CryptoTest extends TestCase
{
    public function testRoundTripWithTurkishText(): void
    {
        $key = Crypto::randomKey();
        $box = Crypto::encrypt('Şifre: çğıöşü İ 🔐', $key);
        self::assertSame('Şifre: çğıöşü İ 🔐', Crypto::decrypt($box, $key));
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $box);
    }

    public function testEveryEncryptionUsesAFreshNonce(): void
    {
        $key = Crypto::randomKey();
        self::assertNotSame(Crypto::encrypt('same', $key), Crypto::encrypt('same', $key));
    }

    public function testWrongKeyOrTamperingFails(): void
    {
        $key = Crypto::randomKey();
        $box = Crypto::encrypt('secret', $key);
        self::assertNull(Crypto::decrypt($box, Crypto::randomKey()));
        self::assertNull(Crypto::decrypt($box, 'short'));
        $raw = (string) Crypto::b64decode($box);
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
        self::assertNull(Crypto::decrypt(Crypto::b64encode($raw), $key));
        self::assertNull(Crypto::decrypt('not base64!', $key));
        self::assertNull(Crypto::decrypt('', $key));
        self::assertNull(Crypto::decrypt('AAAA', $key));
    }

    public function testDerivedKeysDependOnContext(): void
    {
        $key = Crypto::randomKey();
        $a = Crypto::deriveKey($key, 'remember:a');
        self::assertSame(Crypto::KEY_BYTES, strlen($a));
        self::assertSame($a, Crypto::deriveKey($key, 'remember:a'));
        self::assertNotSame($a, Crypto::deriveKey($key, 'remember:b'));
        self::assertNotSame($a, Crypto::deriveKey(Crypto::randomKey(), 'remember:a'));
    }

    public function testMasterKeyMustBeValid(): void
    {
        App::init(new Config(['app' => ['key' => base64_encode(str_repeat('x', 32))]]), new I18n(Paths::root('lang')));
        self::assertSame(str_repeat('x', 32), Crypto::masterKey());

        App::init(new Config(['app' => ['key' => base64_encode('too short')]]), new I18n(Paths::root('lang')));
        try {
            Crypto::masterKey();
            self::fail('Expected an exception');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        } finally {
            App::init(new Config(), new I18n(Paths::root('lang'), 'tr'));
        }
    }

    public function testBase64UrlHelpers(): void
    {
        $raw = random_bytes(33);
        self::assertSame($raw, Crypto::b64decode(Crypto::b64encode($raw)));
        self::assertNull(Crypto::b64decode('a+b/'));
    }
}
