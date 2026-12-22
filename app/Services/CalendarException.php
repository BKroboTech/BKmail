<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** A failed Google call. Carries only a kind and a status: never tokens or response bodies. */
final class CalendarException extends RuntimeException
{
    public const AUTH = 'auth';       // the grant expired or was revoked: reconnect
    public const CONFLICT = 'conflict'; // changed at Google since it was read (412)
    public const GONE = 'gone';       // sync token no longer valid (410)
    public const MISSING = 'missing'; // 404
    public const FAILED = 'failed';   // network, server or unreadable answer

    public function __construct(public readonly string $kind, int $status = 0)
    {
        parent::__construct('Google request failed: ' . $kind . ' ' . $status, $status);
    }
}
