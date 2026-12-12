<?php

declare(strict_types=1);

namespace App\Setup;

/**
 * Real connection test for setup step 3 (SPEC §11). Results are "ok", "connect"
 * or "auth". Replaced by a fake in tests.
 *
 * @phpstan-type Server array{host: string, port: int, encryption: string, verify_tls: bool}
 */
interface MailServerTester
{
    /** @param Server $server */
    public function imap(array $server, string $email, string $password): string;

    /** @param Server $server */
    public function smtp(array $server, string $email, string $password): string;
}
