<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use Throwable;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Exceptions\ConnectionFailedException;

/**
 * IMAP access through webklex/php-imap in its own socket mode (no ext-imap, SPEC §2).
 * v0.1.0 only verifies a login; mailbox operations follow in later versions.
 *
 * @phpstan-type Server array{host: string, port: int, encryption: string, verify_tls: bool}
 */
final class ImapService
{
    public const OK = 'ok';
    public const CONNECT_FAILED = 'connect';
    public const AUTH_FAILED = 'auth';

    private const TIMEOUT = 15;

    /**
     * Tries LOGIN and logs out again. Details go to the log only.
     *
     * @param Server $server
     * @return self::OK|self::CONNECT_FAILED|self::AUTH_FAILED
     */
    public static function verifyLogin(array $server, string $email, string $password): string
    {
        try {
            $client = (new ClientManager())->make([
                'host' => $server['host'],
                'port' => $server['port'],
                'encryption' => $server['encryption'] === 'starttls' ? 'starttls' : 'ssl',
                'validate_cert' => $server['verify_tls'],
                'username' => $email,
                'password' => $password,
                'protocol' => 'imap',
                'timeout' => self::TIMEOUT,
            ]);
            @$client->connect(); // socket warnings become ConnectionFailedException
            $client->disconnect();

            return self::OK;
        } catch (ConnectionFailedException $e) {
            Logger::warning('IMAP connection failed', ['error' => self::describe($e)]);

            return self::CONNECT_FAILED;
        } catch (Throwable $e) {
            Logger::warning('IMAP login failed', ['error' => self::describe($e)]);

            return self::AUTH_FAILED;
        }
    }

    private static function describe(Throwable $e): string
    {
        $text = get_class($e) . ': ' . $e->getMessage();
        if ($e->getPrevious() !== null) {
            $text .= ' / ' . $e->getPrevious()->getMessage();
        }

        return mb_substr($text, 0, 500);
    }
}
