<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Crypto;
use App\Services\WebPush;
use PHPUnit\Framework\TestCase;

/**
 * Web Push message encryption and VAPID signing (SPEC §9B), against the example of RFC 8291 appendix A.
 */
final class WebPushTest extends TestCase
{
    private static function b64(string $value): string
    {
        return (string) Crypto::b64decode($value);
    }

    public function testEncryptionMatchesTheRfc8291Example(): void
    {
        $body = WebPush::encrypt(
            'When I grow up, I want to be a watermelon',
            self::b64('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'),
            self::b64('BTBZMqHH6r4Tts7J_aSIgg'),
            self::b64('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'),
            self::b64('DGv6ra1nlYgDCS1FRnbzlw'),
        );
        self::assertSame(
            'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
            Crypto::b64encode($body),
        );
    }

    public function testPublicKeyIsDerivedFromThePrivateScalar(): void
    {
        $keys = WebPush::generateKeys();
        self::assertSame(65, strlen($keys['public']));
        self::assertSame(32, strlen($keys['private']));
        self::assertSame($keys['public'], WebPush::publicFromPrivate($keys['private']));
    }

    public function testRoundTripWithAFreshBrowserKey(): void
    {
        $browser = WebPush::generateKeys();
        $auth = random_bytes(16);
        $message = '{"title":"Merhaba","body":"Ayşe: Toplantı"}';
        $body = WebPush::encrypt($message, $browser['public'], $auth);

        $salt = substr($body, 0, 16);
        self::assertSame(4096, unpack('N', substr($body, 16, 4))[1]);
        self::assertSame(65, ord($body[20]));
        $senderPublic = substr($body, 21, 65);
        $cipher = substr($body, 86, -16);
        $tag = substr($body, -16);

        // The browser's side: its private key and the sender's public key give the same secret.
        $shared = self::agree($browser['private'], $browser['public'], $senderPublic);
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $browser['public'] . $senderPublic, $auth);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $plain = openssl_decrypt($cipher, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);

        self::assertSame($message . "\x02", $plain);
    }

    public function testEveryMessageUsesNewKeysAndSalt(): void
    {
        $browser = WebPush::generateKeys();
        $auth = random_bytes(16);
        self::assertNotSame(WebPush::encrypt('x', $browser['public'], $auth), WebPush::encrypt('x', $browser['public'], $auth));
    }

    public function testRejectsBrokenSubscriptionKeys(): void
    {
        $this->expectException(\RuntimeException::class);
        WebPush::encrypt('x', 'short', random_bytes(16));
    }

    public function testVapidHeaderCarriesAVerifiableEs256Token(): void
    {
        $keys = WebPush::generateKeys();
        $push = new WebPush($keys['public'], $keys['private'], 'https://mail.example.com');
        $header = $push->authorization('https://push.example.net:8443/send/abc', 1_700_000_000);

        self::assertMatchesRegularExpression('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', $header);
        preg_match('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', $header, $m);
        self::assertSame($keys['public'], Crypto::b64decode($m[4]));
        self::assertSame(['typ' => 'JWT', 'alg' => 'ES256'], json_decode((string) Crypto::b64decode($m[1]), true));
        self::assertSame(
            ['aud' => 'https://push.example.net:8443', 'exp' => 1_700_000_000 + 43200, 'sub' => 'https://mail.example.com'],
            json_decode((string) Crypto::b64decode($m[2]), true),
        );

        // The raw r||s signature turns back into DER that OpenSSL verifies with the public key.
        $raw = (string) Crypto::b64decode($m[3]);
        self::assertSame(64, strlen($raw));
        $der = self::rawToDer($raw);
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode((string) hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $keys['public']), 64, "\n") . "-----END PUBLIC KEY-----\n";
        self::assertSame(1, openssl_verify($m[1] . '.' . $m[2], $der, $pem, OPENSSL_ALGO_SHA256));
    }

    public function testSendPostsEncryptedBodyWithHeadersAndReturnsTheStatus(): void
    {
        $keys = WebPush::generateKeys();
        $browser = WebPush::generateKeys();
        $seen = [];
        $push = new WebPush($keys['public'], $keys['private'], 'https://mail.example.com', function (string $url, array $headers, string $body) use (&$seen): int {
            $seen = [$url, $headers, $body];

            return 201;
        });
        $status = $push->send([
            'endpoint' => 'https://push.example.net/send/xyz',
            'p256dh' => Crypto::b64encode($browser['public']),
            'auth' => Crypto::b64encode(random_bytes(16)),
        ], '{"title":"x"}');

        self::assertSame(201, $status);
        self::assertSame('https://push.example.net/send/xyz', $seen[0]);
        self::assertSame('aes128gcm', $seen[1]['Content-Encoding']);
        self::assertSame('86400', $seen[1]['TTL']);
        self::assertStringStartsWith('vapid t=', $seen[1]['Authorization']);
        self::assertGreaterThan(100, strlen($seen[2]));
    }

    private static function agree(string $privateScalar, string $ownPublic, string $peerPublic): string
    {
        $call = new \ReflectionMethod(WebPush::class, 'privateKey');
        $call->setAccessible(true);
        $pub = new \ReflectionMethod(WebPush::class, 'publicKey');
        $pub->setAccessible(true);
        $shared = openssl_pkey_derive($pub->invoke(null, $peerPublic), $call->invoke(null, $privateScalar, $ownPublic), 32);
        self::assertIsString($shared);

        return $shared;
    }

    private static function rawToDer(string $raw): string
    {
        $int = static function (string $part): string {
            $part = ltrim($part, "\0");
            if ($part === '' || ord($part[0]) > 127) {
                $part = "\0" . $part;
            }

            return "\x02" . chr(strlen($part)) . $part;
        };
        $body = $int(substr($raw, 0, 32)) . $int(substr($raw, 32));

        return "\x30" . chr(strlen($body)) . $body;
    }
}
