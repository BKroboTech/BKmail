<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Models\OutgoingMessage;
use App\Services\SmtpMailSender;
use PHPUnit\Framework\TestCase;
use Tests\Support\TempDirs;

/**
 * Sending over STARTTLS to a real SMTP server (Mailpit in CI), read back through
 * its HTTP API (SPEC §8.4, §13).
 */
final class SmtpMailSenderTest extends TestCase
{
    use TempDirs;

    private string $api = '';

    protected function setUp(): void
    {
        $api = getenv('BKM_TEST_MAILPIT_URL');
        if ($api === false || $api === '') {
            self::markTestSkipped('BKM_TEST_MAILPIT_URL is not set.');
        }
        $this->api = $api;
        $this->useTempDirs();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirs();
    }

    public function testSendsTextHtmlHeadersAndAttachments(): void
    {
        $subject = 'Deneme ' . bin2hex(random_bytes(6));
        $sender = new SmtpMailSender([
            'host' => getenv('BKM_TEST_SMTP_HOST') ?: '127.0.0.1',
            'port' => (int) (getenv('BKM_TEST_SMTP_PORT') ?: 1025),
            'encryption' => 'starttls',
            'verify_tls' => false,
        ], 'info@ornek.com', 'test-secret');

        $raw = $sender->send(new OutgoingMessage(
            'info@ornek.com',
            [['name' => 'Ayşe Yılmaz', 'email' => 'ayse@ornek.com']],
            [],
            [['name' => '', 'email' => 'gizli@ornek.com']],
            $subject,
            '<p>Merhaba <b>Ayşe</b></p>',
            'Merhaba Ayşe',
            [['name' => 'not.txt', 'type' => 'text/plain', 'bytes' => 'ek metni']],
            '<kayit-1@ornek.com>',
            ['<eski-1@ornek.com>', '<kayit-1@ornek.com>']
        ));

        self::assertStringStartsWith("Bcc: gizli@ornek.com\r\n", $raw);
        self::assertStringContainsString('In-Reply-To: <kayit-1@ornek.com>', $raw);

        $found = $this->get('/api/v1/search?query=' . rawurlencode('subject:"' . $subject . '"'));
        self::assertCount(1, $found['messages']);
        $id = (string) $found['messages'][0]['ID'];
        $message = $this->get('/api/v1/message/' . $id);
        self::assertSame('ayse@ornek.com', $message['To'][0]['Address']);
        self::assertSame('Ayşe Yılmaz', $message['To'][0]['Name']);
        self::assertStringContainsString('Merhaba Ayşe', $message['Text']);
        self::assertStringContainsString('<b>Ayşe</b>', $message['HTML']);
        self::assertSame('not.txt', $message['Attachments'][0]['FileName']);
        $headers = $this->get('/api/v1/message/' . $id . '/headers');
        self::assertSame(['<kayit-1@ornek.com>'], $headers['In-Reply-To']);
    }

    /** @return array<mixed> */
    private function get(string $path): array
    {
        $body = file_get_contents($this->api . $path);
        self::assertIsString($body);
        $data = json_decode($body, true);
        self::assertIsArray($data);

        return $data;
    }
}
