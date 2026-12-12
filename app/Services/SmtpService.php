<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use PHPMailer\PHPMailer\SMTP;
use Throwable;

/**
 * SMTP access through PHPMailer (SPEC §3). v0.1.0 only verifies AUTH; sending
 * follows with the compose screen.
 *
 * @phpstan-type Server array{host: string, port: int, encryption: string, verify_tls: bool}
 */
final class SmtpService
{
    public const OK = 'ok';
    public const CONNECT_FAILED = 'connect';
    public const AUTH_FAILED = 'auth';

    private const TIMEOUT = 15;

    /**
     * Connects (implicit TLS or STARTTLS), authenticates and quits.
     *
     * @param Server $server
     * @return self::OK|self::CONNECT_FAILED|self::AUTH_FAILED
     */
    public static function verifyLogin(array $server, string $email, string $password, string $heloHost = 'localhost'): string
    {
        $smtp = new SMTP();
        $smtp->Timeout = self::TIMEOUT;
        $tls = ['ssl' => [
            'verify_peer' => $server['verify_tls'],
            'verify_peer_name' => $server['verify_tls'],
            'allow_self_signed' => !$server['verify_tls'],
        ]];
        $starttls = $server['encryption'] === 'starttls';
        try {
            $host = ($starttls ? '' : 'ssl://') . $server['host'];
            if (!$smtp->connect($host, $server['port'], self::TIMEOUT, $tls)) {
                return self::fail(self::CONNECT_FAILED, $smtp);
            }
            if (!$smtp->hello($heloHost)) {
                return self::fail(self::CONNECT_FAILED, $smtp);
            }
            if ($starttls && !self::upgradeToTls($smtp, $heloHost)) {
                return self::fail(self::CONNECT_FAILED, $smtp);
            }
            if (!$smtp->authenticate($email, $password)) {
                return self::fail(self::AUTH_FAILED, $smtp);
            }
            $smtp->quit();

            return self::OK;
        } catch (Throwable $e) {
            Logger::warning('SMTP check failed', ['error' => mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 500)]);

            return self::CONNECT_FAILED;
        } finally {
            $smtp->close();
        }
    }

    /** STARTTLS, then EHLO again on the encrypted channel (RFC 3207). */
    private static function upgradeToTls(SMTP $smtp, string $heloHost): bool
    {
        return $smtp->startTLS() && $smtp->hello($heloHost);
    }

    /**
     * @param self::CONNECT_FAILED|self::AUTH_FAILED $result
     * @return self::CONNECT_FAILED|self::AUTH_FAILED
     */
    private static function fail(string $result, SMTP $smtp): string
    {
        $error = $smtp->getError();
        Logger::warning('SMTP ' . ($result === self::AUTH_FAILED ? 'login' : 'connection') . ' failed', [
            'error' => mb_substr(trim((string) ($error['error'] ?? '') . ' ' . (string) ($error['smtp_code'] ?? '')), 0, 300),
        ]);

        return $result;
    }
}
