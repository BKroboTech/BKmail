<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\DeviceLabel;
use App\Services\ImapMailStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeviceAndQuotaTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function userAgents(): array
    {
        return [
            'iPhone Safari' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Version/18.0 Mobile/15E148 Safari/604.1', 'iPhone · Safari'],
            'iPhone Chrome' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) CriOS/130.0 Mobile/15E148 Safari/604.1', 'iPhone · Chrome'],
            'Windows Edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130.0 Safari/537.36 Edg/130.0', 'Windows · Edge'],
            'Mac Firefox' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:131.0) Gecko/20100101 Firefox/131.0', 'Mac · Firefox'],
            'Android Chrome' => ['Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile Safari/537.36', 'Android · Chrome'],
        ];
    }

    #[DataProvider('userAgents')]
    public function testDeviceLabel(string $userAgent, string $label): void
    {
        self::assertSame($label, DeviceLabel::of($userAgent));
    }

    public function testQuotaIsReadFromTheStorageResource(): void
    {
        $lines = ['QUOTAROOT INBOX "User quota"', 'QUOTA "User quota" (STORAGE 421888 3145728 MESSAGE 12 1000)', 'OK done'];
        self::assertSame(['used' => 421888, 'limit' => 3145728], ImapMailStore::parseQuota($lines));
    }

    public function testNoQuotaWithoutAStorageLimit(): void
    {
        self::assertNull(ImapMailStore::parseQuota(['QUOTAROOT INBOX', 'OK done']));
        self::assertNull(ImapMailStore::parseQuota(['QUOTA "" (MESSAGE 3 100)']));
        self::assertNull(ImapMailStore::parseQuota(['QUOTA "" (STORAGE 3 0)']));
        self::assertNull(ImapMailStore::parseQuota(null));
    }
}
