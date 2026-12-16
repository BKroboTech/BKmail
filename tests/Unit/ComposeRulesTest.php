<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\App;
use App\Core\Config;
use App\Core\I18n;
use App\Core\Paths;
use App\Models\Message;
use App\Services\Compose;
use App\Services\Sanitizer;
use App\Services\Uploads;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TempDirs;

/**
 * Subjects, recipients, address fields, thread headers and the compose body
 * cleaning (SPEC §6, §8.4).
 */
final class ComposeRulesTest extends TestCase
{
    use TempDirs;

    protected function setUp(): void
    {
        $this->useTempDirs();
        App::init(new Config(['app' => ['timezone' => 'Europe/Istanbul']]), new I18n(Paths::root('lang'), 'tr'));
    }

    protected function tearDown(): void
    {
        $this->removeTempDirs();
    }

    private static function message(string $headers): Message
    {
        return Message::fromRaw(1, str_replace("\n", "\r\n", $headers . "\n\nMetin"), true, false, 0);
    }

    public function testSubjectPrefixes(): void
    {
        self::assertSame('Kurs', Compose::subject('new', 'Kurs'));
        self::assertSame('Ynt: Kurs', Compose::subject('reply', 'Kurs'));
        self::assertSame('Ynt: Kurs', Compose::subject('reply_all', 'Kurs'));
        self::assertSame('RE: Kurs', Compose::subject('reply', 'RE: Kurs'));
        self::assertSame('Ynt: Kurs', Compose::subject('reply', 'Ynt: Kurs'));
        self::assertSame('İlt: Kurs', Compose::subject('forward', 'Kurs'));

        App::init(new Config([]), new I18n(Paths::root('lang'), 'en'));
        self::assertSame('Re: Course', Compose::subject('reply', 'Course'));
        self::assertSame('Fwd: Course', Compose::subject('forward', 'Course'));
    }

    public function testReplyRecipients(): void
    {
        $m = self::message("From: Ayşe <ayse@ornek.com>\nTo: info@ornek.com, can@ornek.com\nCc: ece@ornek.com, can@ornek.com, ayse@ornek.com");
        $reply = Compose::recipients('reply', $m, 'info@ornek.com');
        self::assertSame(['ayse@ornek.com'], array_column($reply['to'], 'email'));
        self::assertSame([], $reply['cc']);
        $all = Compose::recipients('reply_all', $m, 'INFO@ornek.com');
        self::assertSame(['ayse@ornek.com'], array_column($all['to'], 'email'));
        self::assertSame(['can@ornek.com', 'ece@ornek.com'], array_column($all['cc'], 'email'));
        self::assertSame(['to' => [], 'cc' => []], Compose::recipients('forward', $m, 'info@ornek.com'));
    }

    public function testReplyToWinsAndOwnMailGoesToItsRecipients(): void
    {
        $m = self::message("From: ayse@ornek.com\nReply-To: ofis@ornek.com\nTo: info@ornek.com");
        self::assertSame(['ofis@ornek.com'], array_column(Compose::recipients('reply', $m, 'info@ornek.com')['to'], 'email'));
        $own = self::message("From: info@ornek.com\nTo: can@ornek.com");
        self::assertSame(['can@ornek.com'], array_column(Compose::recipients('reply', $own, 'info@ornek.com')['to'], 'email'));
    }

    public function testParse(): void
    {
        $parsed = Compose::parse('"Yılmaz, Ayşe" <ayse@ornek.com>; can@ornek.com, bozuk');
        self::assertSame(['ayse@ornek.com', 'can@ornek.com'], array_column($parsed['valid'], 'email'));
        self::assertSame('Yılmaz, Ayşe', $parsed['valid'][0]['name']);
        self::assertCount(1, $parsed['invalid']);
        self::assertSame(['valid' => [], 'invalid' => []], Compose::parse('  '));
    }

    public function testParseNeverLetsLineBreaksThrough(): void
    {
        $parsed = Compose::parse("ayse@ornek.com\r\nBcc: kurban@example.com");
        self::assertSame([], $parsed['valid']);
        self::assertCount(1, $parsed['invalid']);
    }

    public function testFormatQuotesSpecialNames(): void
    {
        self::assertSame('"Yılmaz, Ayşe" <ayse@ornek.com>, can@ornek.com', Compose::format([
            ['name' => 'Yılmaz, Ayşe', 'email' => 'ayse@ornek.com'], ['name' => '', 'email' => 'can@ornek.com'],
        ]));
    }

    public function testCleanSubject(): void
    {
        self::assertSame('Konu Bcc: kurban@example.com', Compose::cleanSubject("  Konu\r\nBcc: kurban@example.com\0 "));
        self::assertSame(400, mb_strlen(Compose::cleanSubject(str_repeat('ş', 500))));
    }

    public function testThread(): void
    {
        $m = self::message("Message-ID: <b@ornek.com>\nReferences: <a@ornek.com> <b@ornek.com>");
        self::assertSame(['inReplyTo' => '<b@ornek.com>', 'references' => ['<a@ornek.com>', '<b@ornek.com>']], Compose::thread($m));
        self::assertSame(['inReplyTo' => null, 'references' => []], Compose::thread(self::message('Subject: kimliksiz')));
        $many = implode(' ', array_map(static fn (int $i): string => "<r{$i}@ornek.com>", range(1, 40)));
        $long = Compose::thread(self::message("Message-ID: <son@ornek.com>\nReferences: {$many}"));
        self::assertCount(20, $long['references']);
        self::assertSame('<son@ornek.com>', $long['references'][19]);
    }

    /** @return array<string, array{string, string}> */
    public static function composeHtml(): array
    {
        return [
            'script' => ['<p>a</p><script>alert(1)</script>', '<p>a</p>'],
            'event handler' => ['<p onclick="x()">a</p>', '<p>a</p>'],
            'remote image' => ['a<img src="https://izleme.example.com/p.gif">', 'a'],
            'javascript link' => ['<a href="javascript:alert(1)">a</a>', '<a>a</a>'],
            'style' => ['<b style="color:red">a</b>', '<b>a</b>'],
            'allowed' => ['<ul><li><i>a</i></li></ul><blockquote><u>b</u></blockquote>', '<ul><li><i>a</i></li></ul><blockquote><u>b</u></blockquote>'],
        ];
    }

    #[DataProvider('composeHtml')]
    public function testSanitizerCompose(string $input, string $expected): void
    {
        self::assertSame($expected, (string) preg_replace('/>\s+</', '><', Sanitizer::compose($input)));
    }

    public function testToText(): void
    {
        self::assertSame("bir\niki", Sanitizer::toText("bir<br>\niki"));
        self::assertSame("bir\niki", Sanitizer::toText('bir<br/>iki'));
        self::assertSame('site (https://ornek.com)', Sanitizer::toText('<a href="https://ornek.com">site</a>'));
        self::assertSame('https://ornek.com', Sanitizer::toText('<a href="https://ornek.com">https://ornek.com</a>'));
        self::assertSame('a & b', Sanitizer::toText('<style>p{}</style><p>a &amp; b</p>'));
        self::assertStringContainsString("- bir\n", Sanitizer::toText('<ul><li>bir</li><li>iki</li></ul>') . "\n");
    }

    public function testUploadBytes(): void
    {
        self::assertSame(0, Uploads::bytes(''));
        self::assertSame(0, Uploads::bytes('-1'));
        self::assertSame(512, Uploads::bytes('512'));
        self::assertSame(2048, Uploads::bytes('2K'));
        self::assertSame(8 * 1024 ** 2, Uploads::bytes(' 8M '));
        self::assertSame(1536 * 1024 ** 2, Uploads::bytes('1.5g'));
    }
}
