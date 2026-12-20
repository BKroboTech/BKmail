<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;

/**
 * Storage for background work (SPEC §9B): the server's VAPID keys, push
 * subscriptions of the user's devices, the consent to read mail in the background
 * (the mailbox password, encrypted with the app key) and the cron key.
 */
final class PushStore
{
    /** Push services a subscription may point to; anything else is refused (no server-side requests to arbitrary hosts). */
    private const PUSH_HOSTS = ['fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com', 'web.push.apple.com'];
    public const MAX_SUBSCRIPTIONS = 10;
    public const MAX_FAILS = 3;

    public function __construct(private Database $db)
    {
    }

    // ---------- settings ----------

    public function setting(string $name): ?string
    {
        $row = $this->db->first('SELECT value FROM ' . $this->db->table('settings') . ' WHERE name = ?', [$name]);

        return $row === null ? null : (string) $row['value'];
    }

    public function setSetting(string $name, string $value): void
    {
        $now = Clock::sql();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('settings') . ' (name, value, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = ?, updated_at = ?',
            [$name, $value, $now, $value, $now]
        );
    }

    /** @return array{public: string, private: string} raw VAPID keys; created on first use */
    public function vapid(): array
    {
        $public = $this->setting('vapid_public');
        $private = $this->setting('vapid_private');
        $key = Crypto::deriveKey(Crypto::masterKey(), 'vapid');
        if ($public !== null && $private !== null) {
            $rawPublic = Crypto::b64decode($public);
            $rawPrivate = Crypto::decrypt($private, $key);
            if ($rawPublic !== null && $rawPrivate !== null) {
                return ['public' => $rawPublic, 'private' => $rawPrivate];
            }
        }
        $keys = WebPush::generateKeys();
        $this->setSetting('vapid_public', Crypto::b64encode($keys['public']));
        $this->setSetting('vapid_private', Crypto::encrypt($keys['private'], $key));

        return $keys;
    }

    /** Secret of /cron/tick; created on first use. */
    public function cronKey(bool $renew = false): string
    {
        $key = $renew ? null : $this->setting('cron_key');
        if ($key === null || $key === '') {
            $key = bin2hex(random_bytes(16));
            $this->setSetting('cron_key', $key);
        }

        return $key;
    }

    // ---------- subscriptions ----------

    public static function validEndpoint(string $endpoint): bool
    {
        if (strlen($endpoint) > 1024) {
            return false;
        }
        $parts = parse_url($endpoint);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || !isset($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower($parts['host']);
        foreach (self::PUSH_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
                return true;
            }
        }

        return false;
    }

    public function addSubscription(string $email, string $endpoint, string $p256dh, string $auth, string $label): bool
    {
        $point = Crypto::b64decode($p256dh);
        $secret = Crypto::b64decode($auth);
        if (!self::validEndpoint($endpoint) || $point === null || strlen($point) !== 65 || $secret === null || strlen($secret) !== 16) {
            return false;
        }
        $hash = hash('sha256', $endpoint);
        $count = (int) $this->db->scalar('SELECT COUNT(*) FROM ' . $this->db->table('push_subscriptions') . ' WHERE email = ? AND endpoint_hash <> ?', [$email, $hash]);
        if ($count >= self::MAX_SUBSCRIPTIONS) {
            return false;
        }
        $now = Clock::sql();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('push_subscriptions') . ' (email, endpoint_hash, endpoint, p256dh, auth, label, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE email = ?, endpoint = ?, p256dh = ?, auth = ?, label = ?',
            [$email, $hash, $endpoint, $p256dh, $auth, mb_substr($label, 0, 120), $now, $email, $endpoint, $p256dh, $auth, mb_substr($label, 0, 120)]
        );

        return true;
    }

    /** @return list<array{id: int, endpoint: string, p256dh: string, auth: string, label: string, created: string}> */
    public function subscriptions(string $email): array
    {
        $rows = $this->db->all('SELECT id, endpoint, p256dh, auth, label, created_at FROM ' . $this->db->table('push_subscriptions') . ' WHERE email = ? ORDER BY id', [$email]);

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'endpoint' => (string) $r['endpoint'], 'p256dh' => (string) $r['p256dh'],
            'auth' => (string) $r['auth'], 'label' => (string) $r['label'], 'created' => (string) $r['created_at'],
        ], $rows);
    }

    public function removeSubscription(string $email, int $id): bool
    {
        return $this->db->execute('DELETE FROM ' . $this->db->table('push_subscriptions') . ' WHERE email = ? AND id = ?', [$email, $id]) > 0;
    }

    public function removeByEndpoint(string $email, string $endpoint): void
    {
        $this->db->execute('DELETE FROM ' . $this->db->table('push_subscriptions') . ' WHERE email = ? AND endpoint_hash = ?', [$email, hash('sha256', $endpoint)]);
    }

    public function markDelivered(int $id): void
    {
        $this->db->execute('UPDATE ' . $this->db->table('push_subscriptions') . ' SET last_ok_at = ? WHERE id = ?', [Clock::sql(), $id]);
    }

    // ---------- background access ----------

    /** Consent: the password is kept encrypted until the user switches background access off. */
    public function enableAccount(string $email, string $password, int $uidnext): void
    {
        $secret = Crypto::encrypt($password, Crypto::deriveKey(Crypto::masterKey(), 'background'));
        $now = Clock::sql();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('push_accounts') . ' (email, secret, enabled, last_uidnext, fail_count, created_at, updated_at) VALUES (?, ?, 1, ?, 0, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE secret = ?, enabled = 1, last_uidnext = ?, fail_count = 0, updated_at = ?',
            [$email, $secret, $uidnext, $now, $now, $secret, $uidnext, $now]
        );
    }

    /** Withdraws the consent and deletes the stored password. */
    public function disableAccount(string $email): void
    {
        $this->db->execute('DELETE FROM ' . $this->db->table('push_accounts') . ' WHERE email = ?', [$email]);
    }

    /** @return array{enabled: bool, last_uidnext: ?int, fails: int, last_check: ?string}|null */
    public function account(string $email): ?array
    {
        $row = $this->db->first('SELECT enabled, last_uidnext, fail_count, last_check_at FROM ' . $this->db->table('push_accounts') . ' WHERE email = ?', [$email]);

        return $row === null ? null : [
            'enabled' => (int) $row['enabled'] === 1,
            'last_uidnext' => $row['last_uidnext'] === null ? null : (int) $row['last_uidnext'],
            'fails' => (int) $row['fail_count'],
            'last_check' => $row['last_check_at'] === null ? null : (string) $row['last_check_at'],
        ];
    }

    /** @return list<string> mailboxes whose background access is on */
    public function activeAccounts(): array
    {
        return array_map(static fn (array $r): string => (string) $r['email'], $this->db->all('SELECT email FROM ' . $this->db->table('push_accounts') . ' WHERE enabled = 1 ORDER BY email'));
    }

    public function password(string $email): ?string
    {
        $row = $this->db->first('SELECT secret FROM ' . $this->db->table('push_accounts') . ' WHERE email = ? AND enabled = 1', [$email]);

        return $row === null ? null : Crypto::decrypt((string) $row['secret'], Crypto::deriveKey(Crypto::masterKey(), 'background'));
    }

    public function recordCheck(string $email, ?int $uidnext): void
    {
        $this->db->execute(
            'UPDATE ' . $this->db->table('push_accounts') . ' SET last_check_at = ?, fail_count = 0, last_uidnext = COALESCE(?, last_uidnext) WHERE email = ?',
            [Clock::sql(), $uidnext, $email]
        );
    }

    /** Counts a failed check; after MAX_FAILS login failures the access is switched off. Returns true when it was. */
    public function recordFailure(string $email, bool $authFailure): bool
    {
        $table = $this->db->table('push_accounts');
        $this->db->execute("UPDATE {$table} SET fail_count = fail_count + 1, last_check_at = ? WHERE email = ?", [Clock::sql(), $email]);
        if ($authFailure && (int) $this->db->scalar("SELECT fail_count FROM {$table} WHERE email = ?", [$email]) >= self::MAX_FAILS) {
            $this->db->execute("UPDATE {$table} SET enabled = 0 WHERE email = ?", [$email]);

            return true;
        }

        return false;
    }
}
