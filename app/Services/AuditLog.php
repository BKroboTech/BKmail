<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Http\Request;

/**
 * Security events in the audit_log table (SPEC §6): sign-ins, failures, lockouts,
 * sign-outs and timeouts, with IP address and browser.
 */
final class AuditLog
{
    public const LOGIN_OK = 'login_ok';
    public const LOGIN_REMEMBERED = 'login_remembered';
    public const LOGIN_FAILED = 'login_failed';
    public const LOGIN_LOCKED = 'login_locked';
    public const LOGOUT = 'logout';
    public const TIMEOUT = 'session_timeout';
    public const SETTINGS_CHANGED = 'settings_changed';
    public const DEVICE_ADDED = 'device_added';
    public const DEVICE_REMOVED = 'device_removed';
    public const SESSIONS_CLOSED = 'sessions_closed';
    public const SIGN_INS = [self::LOGIN_OK, self::LOGIN_REMEMBERED, self::DEVICE_ADDED, self::LOGIN_FAILED, self::LOGIN_LOCKED];

    public function __construct(private Database $db)
    {
    }

    public function record(string $event, ?string $email, Request $request): void
    {
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('audit_log') . ' (email, event, ip, user_agent, created_at) VALUES (?, ?, ?, ?, ?)',
            [$email === null ? null : mb_substr($email, 0, 191), $event, $request->ip(), $request->userAgent() ?: null, Clock::sql()]
        );
    }

    /**
     * Latest events of one address, newest first.
     *
     * @param list<string> $events only these events; all when empty
     * @return list<array<string, mixed>>
     */
    public function recent(string $email, int $limit = 10, array $events = []): array
    {
        $where = $events === [] ? '' : ' AND event IN (' . implode(', ', array_fill(0, count($events), '?')) . ')';

        return $this->db->all(
            'SELECT event, ip, user_agent, created_at FROM ' . $this->db->table('audit_log')
            . ' WHERE email = ?' . $where . ' ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)),
            [$email, ...$events]
        );
    }
}
