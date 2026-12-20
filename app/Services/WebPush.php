<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use RuntimeException;

/**
 * Web Push without extra libraries (SPEC §9B): message encryption of RFC 8291
 * (aes128gcm, RFC 8188) and VAPID signatures of RFC 8292 (ES256), both through
 * the openssl extension. The HTTP call is injectable for tests.
 */
final class WebPush
{
    private const CURVE = 'prime256v1';
    /** SubjectPublicKeyInfo header of an uncompressed P-256 point. */
    private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';
    private const RECORD_SIZE = 4096;

    /** @var Closure(string, array<string, string>, string): int */
    private Closure $transport;

    /**
     * @param string $vapidPublic uncompressed point, 65 raw bytes
     * @param string $vapidPrivate raw private scalar, 32 bytes
     * @param string $subject "https://…" or "mailto:…" contact of the sender (RFC 8292)
     * @param (Closure(string, array<string, string>, string): int)|null $transport url, headers, body → HTTP status
     */
    public function __construct(
        private string $vapidPublic,
        private string $vapidPrivate,
        private string $subject,
        ?Closure $transport = null,
    ) {
        $this->transport = $transport ?? self::post(...);
    }

    /** @return array{public: string, private: string} raw keys */
    public static function generateKeys(): array
    {
        $key = openssl_pkey_new(['curve_name' => self::CURVE, 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false) {
            throw new RuntimeException('Cannot create an EC key.');
        }
        $ec = openssl_pkey_get_details($key)['ec'] ?? null;
        if (!is_array($ec)) {
            throw new RuntimeException('Cannot read the EC key.');
        }

        return ['public' => "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT), 'private' => str_pad($ec['d'], 32, "\0", STR_PAD_LEFT)];
    }

    /**
     * Sends one notification; returns the HTTP status of the push service
     * (201 = accepted, 404/410 = the subscription is gone).
     *
     * @param array{endpoint: string, p256dh: string, auth: string} $subscription keys base64url as the browser gives them
     */
    public function send(array $subscription, string $payload, int $ttl = 86400, string $urgency = 'normal'): int
    {
        $body = self::encrypt($payload, (string) Crypto::b64decode($subscription['p256dh']), (string) Crypto::b64decode($subscription['auth']));
        $headers = [
            'Authorization' => $this->authorization($subscription['endpoint']),
            'Content-Encoding' => 'aes128gcm',
            'Content-Type' => 'application/octet-stream',
            'TTL' => (string) $ttl,
            'Urgency' => $urgency,
        ];

        return ($this->transport)($subscription['endpoint'], $headers, $body);
    }

    /** RFC 8291 §3.4 body: salt, record size, key id (the sender's public key) and one encrypted record. */
    public static function encrypt(string $payload, string $userPublic, string $authSecret, ?string $senderPrivate = null, ?string $salt = null): string
    {
        if (strlen($userPublic) !== 65 || $userPublic[0] !== "\x04" || strlen($authSecret) !== 16) {
            throw new RuntimeException('Invalid subscription keys.');
        }
        if ($senderPrivate === null) {
            $generated = self::generateKeys();
            $senderPrivate = $generated['private'];
            $senderPublic = $generated['public'];
        } else {
            $senderPublic = self::publicFromPrivate($senderPrivate);
        }
        $shared = openssl_pkey_derive(self::publicKey($userPublic), self::privateKey($senderPrivate, $senderPublic), 32);
        if (!is_string($shared)) {
            throw new RuntimeException('Key agreement failed.');
        }
        $salt ??= random_bytes(16);
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $userPublic . $senderPublic, $authSecret);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $tag = '';
        $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if (!is_string($cipher)) {
            throw new RuntimeException('Encryption failed.');
        }

        return $salt . pack('N', self::RECORD_SIZE) . chr(65) . $senderPublic . $cipher . $tag;
    }

    /** VAPID header value (RFC 8292): a signed JWT for the push service's origin plus the public key. */
    public function authorization(string $endpoint, ?int $now = null): string
    {
        $parts = parse_url($endpoint);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            throw new RuntimeException('Invalid push endpoint.');
        }
        $audience = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $now ??= time();
        $claims = ['aud' => $audience, 'exp' => $now + 12 * 3600, 'sub' => $this->subject];
        $input = Crypto::b64encode((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . Crypto::b64encode((string) json_encode($claims));
        $der = '';
        if (!openssl_sign($input, $der, self::privateKey($this->vapidPrivate, $this->vapidPublic), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signing failed.');
        }

        return 'vapid t=' . $input . '.' . Crypto::b64encode(self::derToRaw($der)) . ', k=' . Crypto::b64encode($this->vapidPublic);
    }

    public static function publicFromPrivate(string $private): string
    {
        // OpenSSL computes the public point of a key that holds only the scalar.
        $key = openssl_pkey_get_private(self::derPrivate($private, null));
        if ($key === false) {
            throw new RuntimeException('Invalid private key.');
        }
        $ec = openssl_pkey_get_details($key)['ec'] ?? null;
        if (!is_array($ec) || !isset($ec['x'], $ec['y'])) {
            throw new RuntimeException('Cannot read the EC key.');
        }

        return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    /** ECDSA signature DER (SEQUENCE of two INTEGERs) → 64 bytes r||s. */
    public static function derToRaw(string $der): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? (ord($der[1]) & 0x7F) : 0);
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $int = substr($der, $offset + 2, $length);
            $parts[] = str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $parts[0] . $parts[1];
    }

    private static function publicKey(string $point): \OpenSSLAsymmetricKey
    {
        $der = (string) hex2bin(self::SPKI_PREFIX) . $point;
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new RuntimeException('Invalid public key.');
        }

        return $key;
    }

    private static function privateKey(string $private, ?string $public): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_private(self::derPrivate($private, $public));
        if ($key === false) {
            throw new RuntimeException('Invalid private key.');
        }

        return $key;
    }

    /** PEM of an EC private key (RFC 5915) built from the raw scalar, optionally with its public point. */
    private static function derPrivate(string $private, ?string $public): string
    {
        $oid = (string) hex2bin('06082a8648ce3d030107');
        $body = "\x02\x01\x01" . "\x04\x20" . $private . "\xa0" . chr(strlen($oid)) . $oid;
        if ($public !== null) {
            $bits = "\x03" . chr(strlen($public) + 1) . "\x00" . $public;
            $body .= "\xa1" . chr(strlen($bits)) . $bits;
        }
        $der = "\x30" . self::length(strlen($body)) . $body;

        return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
    }

    private static function length(int $length): string
    {
        return $length < 128 ? chr($length) : "\x81" . chr($length);
    }

    /** @param array<string, string> $headers */
    private static function post(string $url, array $headers, string $body): int
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        if (function_exists('curl_init')) {
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $lines,
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            ]);
            curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            curl_close($curl);

            return $status;
        }
        $context = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $lines), 'content' => $body, 'timeout' => 15, 'ignore_errors' => true]]);
        @file_get_contents($url, false, $context);
        $first = $http_response_header[0] ?? '';

        return preg_match('#\s(\d{3})\s#', $first, $m) === 1 ? (int) $m[1] : 0;
    }
}
