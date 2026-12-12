<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Setup\MailServerTester;

/**
 * Records the calls and answers with preset results.
 */
final class FakeMailServerTester implements MailServerTester
{
    /** @var list<array{kind: string, server: array<string, mixed>, email: string, password: string}> */
    public array $calls = [];

    public function __construct(public string $imapResult = 'ok', public string $smtpResult = 'ok')
    {
    }

    public function imap(array $server, string $email, string $password): string
    {
        $this->calls[] = ['kind' => 'imap', 'server' => $server, 'email' => $email, 'password' => $password];

        return $this->imapResult;
    }

    public function smtp(array $server, string $email, string $password): string
    {
        $this->calls[] = ['kind' => 'smtp', 'server' => $server, 'email' => $email, 'password' => $password];

        return $this->smtpResult;
    }
}
