<?php

declare(strict_types=1);

namespace App\Setup;

use App\Services\ImapService;
use App\Services\SmtpService;

/**
 * Tests against the real IMAP and SMTP servers.
 */
final class LiveMailServerTester implements MailServerTester
{
    public function __construct(private string $heloHost = 'localhost')
    {
    }

    public function imap(array $server, string $email, string $password): string
    {
        return ImapService::verifyLogin($server, $email, $password);
    }

    public function smtp(array $server, string $email, string $password): string
    {
        return SmtpService::verifyLogin($server, $email, $password, $this->heloHost);
    }
}
