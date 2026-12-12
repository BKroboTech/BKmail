<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * A mailbox operation failed. $kind tells the controller what to show:
 * connect (server unreachable), auth (password no longer valid), folder
 * (no such folder) or operation (the server refused the command).
 */
final class MailStoreException extends RuntimeException
{
    public const CONNECT = 'connect';
    public const AUTH = 'auth';
    public const FOLDER = 'folder';
    public const OPERATION = 'operation';

    public function __construct(public readonly string $kind, string $message = '', ?\Throwable $previous = null)
    {
        parent::__construct($message !== '' ? $message : $kind, 0, $previous);
    }
}
