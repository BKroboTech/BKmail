<?php

declare(strict_types=1);

namespace App\Setup;

/**
 * Validation for the mail server form (SPEC §11 step 3).
 */
final class MailSettings
{
    public const ENCRYPTIONS = ['ssl', 'starttls'];

    /** Host name or IP address. */
    public static function isValidHost(string $host): bool
    {
        if ($host === '' || strlen($host) > 253) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        return filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && preg_match('/^[a-z0-9.-]+$/i', $host) === 1;
    }

    public static function isValidPort(int $port): bool
    {
        return $port >= 1 && $port <= 65535;
    }

    public static function isValidEncryption(string $encryption): bool
    {
        return in_array($encryption, self::ENCRYPTIONS, true);
    }

    /**
     * "ornek.com, Example.org\nornek.com" → ["ornek.com", "example.org"].
     * Returns null when any entry is not a valid mail domain.
     *
     * @return list<string>|null
     */
    public static function parseDomains(string $input): ?array
    {
        $domains = [];
        foreach (preg_split('/[\s,;]+/', strtolower($input)) ?: [] as $domain) {
            $domain = trim($domain);
            if ($domain === '') {
                continue;
            }
            $domain = ltrim($domain, '@');
            if (!str_contains($domain, '.') || !self::isValidHost($domain) || filter_var($domain, FILTER_VALIDATE_IP) !== false) {
                return null;
            }
            $domains[$domain] = true;
        }

        return array_keys($domains);
    }

    /** @param list<string> $domains */
    public static function isAllowedAddress(string $email, array $domains): bool
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $domain = strtolower(substr($email, (int) strrpos($email, '@') + 1));

        return in_array($domain, $domains, true);
    }
}
