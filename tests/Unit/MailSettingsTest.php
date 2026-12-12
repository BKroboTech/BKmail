<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Setup\MailSettings;
use PHPUnit\Framework\TestCase;

final class MailSettingsTest extends TestCase
{
    public function testHosts(): void
    {
        self::assertTrue(MailSettings::isValidHost('mail.ornek.com'));
        self::assertTrue(MailSettings::isValidHost('localhost'));
        self::assertTrue(MailSettings::isValidHost('192.0.2.10'));
        self::assertFalse(MailSettings::isValidHost(''));
        self::assertFalse(MailSettings::isValidHost('mail ornek.com'));
        self::assertFalse(MailSettings::isValidHost('ssl://mail.ornek.com'));
        self::assertFalse(MailSettings::isValidHost('mail.ornek.com:993'));
        self::assertFalse(MailSettings::isValidHost("mail.ornek.com\r\n"));
    }

    public function testPortsAndEncryption(): void
    {
        self::assertTrue(MailSettings::isValidPort(993));
        self::assertFalse(MailSettings::isValidPort(0));
        self::assertFalse(MailSettings::isValidPort(70000));
        self::assertTrue(MailSettings::isValidEncryption('ssl'));
        self::assertTrue(MailSettings::isValidEncryption('starttls'));
        self::assertFalse(MailSettings::isValidEncryption('none'));
        self::assertFalse(MailSettings::isValidEncryption(''));
    }

    public function testDomainsAreNormalizedAndDeduplicated(): void
    {
        self::assertSame(['ornek.com', 'example.org'], MailSettings::parseDomains(" Ornek.com, @example.org\nornek.com; "));
        self::assertSame([], MailSettings::parseDomains(''));
        self::assertNull(MailSettings::parseDomains('ornek.com, not a domain!'));
        self::assertNull(MailSettings::parseDomains('localhost'));
        self::assertNull(MailSettings::parseDomains('192.0.2.1'));
    }

    public function testAllowedAddresses(): void
    {
        self::assertTrue(MailSettings::isAllowedAddress('info@ornek.com', ['ornek.com']));
        self::assertTrue(MailSettings::isAllowedAddress('Info@ORNEK.com', ['ornek.com']));
        self::assertFalse(MailSettings::isAllowedAddress('info@example.com', ['ornek.com']));
        self::assertFalse(MailSettings::isAllowedAddress('info@sub.ornek.com', ['ornek.com']));
        self::assertFalse(MailSettings::isAllowedAddress('not-an-address', ['ornek.com']));
        self::assertFalse(MailSettings::isAllowedAddress('a@ornek.com@example.com', ['example.com']));
    }
}
