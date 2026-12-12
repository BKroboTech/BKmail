<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;

/**
 * Brute-force protection for sign-in (SPEC §6). Failed attempts are counted per IP
 * address and per e-mail address within the 15 minutes up to the latest failure
 * (and after the last successful sign-in). From the 5th failure the next attempt
 * has to wait: 1 minute, then 5, then 15. Attempts are stored in the login_attempts table.
 */
final class RateLimiter
{
    public const WINDOW = 900;
    public const FREE_ATTEMPTS = 4;
    /** Wait after the 5th, 6th and 7th+ failure. */
    public const DELAYS = [60, 300, 900];

    public function __construct(private Database $db)
    {
    }

    /** Seconds before the next attempt is allowed; 0 when free. */
    public function retryAfter(string $ip, string $email): int
    {
        return max($this->retryAfterFor('ip', $ip), $this->retryAfterFor('email', $email));
    }

    public function hit(string $ip, string $email, bool $success): void
    {
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('login_attempts') . ' (ip, email, attempted_at, success) VALUES (?, ?, ?, ?)',
            [$ip, mb_substr($email, 0, 191), Clock::sql(), $success ? 1 : 0]
        );
        if (random_int(1, 50) === 1) {
            $this->prune();
        }
    }

    /** Removes attempts older than one day. */
    public function prune(): int
    {
        return $this->db->execute(
            'DELETE FROM ' . $this->db->table('login_attempts') . ' WHERE attempted_at < ?',
            [Clock::sql(Clock::now() - 86400)]
        );
    }

    /**
     * Wait in seconds, given the number of recent failures and the time of the last one.
     */
    public static function delayFor(int $failures, int $lastFailure, int $now): int
    {
        if ($failures <= self::FREE_ATTEMPTS) {
            return 0;
        }
        $index = min($failures - self::FREE_ATTEMPTS, count(self::DELAYS)) - 1;

        return max(0, $lastFailure + self::DELAYS[$index] - $now);
    }

    /** @param 'ip'|'email' $column */
    private function retryAfterFor(string $column, string $value): int
    {
        if ($value === '') {
            return 0;
        }
        $now = Clock::now();
        $table = $this->db->table('login_attempts');
        $last = $this->db->scalar(
            "SELECT MAX(attempted_at) FROM {$table} WHERE {$column} = ? AND success = 0 AND attempted_at >= ?",
            [$value, Clock::sql($now - max(self::DELAYS))]
        );
        $lastTime = is_string($last) ? strtotime($last . ' UTC') : false;
        if ($lastTime === false) {
            return 0;
        }
        // Failures in the 15 minutes up to the latest one, after the last success.
        $lastSuccess = $this->db->scalar(
            "SELECT MAX(attempted_at) FROM {$table} WHERE {$column} = ? AND success = 1",
            [$value]
        );
        $failures = (int) $this->db->scalar(
            "SELECT COUNT(*) FROM {$table} WHERE {$column} = ? AND success = 0 AND attempted_at >= ? AND attempted_at > ?",
            [$value, Clock::sql($lastTime - self::WINDOW), is_string($lastSuccess) ? $lastSuccess : '1970-01-01 00:00:00']
        );

        return self::delayFor($failures, $lastTime, $now);
    }
}
