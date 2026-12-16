<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Sending failed: connect (server unreachable), auth (login refused),
 * recipient (an address was refused) or other.
 */
final class MailSendException extends RuntimeException
{
    public const CONNECT = 'connect';
    public const AUTH = 'auth';
    public const RECIPIENT = 'recipient';
    public const OTHER = 'other';

    public function __construct(public readonly string $kind, string $message = '', ?\Throwable $previous = null)
    {
        parent::__construct($message !== '' ? $message : $kind, 0, $previous);
    }
}
