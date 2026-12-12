<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\MessageSummary;
use App\Services\FolderRoles;
use App\Services\ImapMailStore;
use App\Services\MailHeader;
use App\Services\MessagePreview;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Header, charset and preview decoding for the message list (SPEC §13).
 */
final class MailParsingTest extends TestCase
{
    public function testHeadersAreUnfoldedAndLowerCased(): void
    {
        $headers = MailHeader::parse("From: Ayşe <ayse@ornek.com>\r\nSubject: uzun\r\n konu\r\nX-Empty:\r\nsubject: ikinci\r\n");
        self::assertSame('Ayşe <ayse@ornek.com>', $headers['from']);
        self::assertSame('uzun konu', $headers['subject']);
        self::assertSame('', $headers['x-empty']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function encodedWords(): iterable
    {
        yield 'utf-8 base64' => ['=?UTF-8?B?QXJkdWlubyBrdXJzdSBrYXlkxLE=?=', 'Arduino kursu kaydı'];
        yield 'utf-8 q' => ['=?utf-8?Q?=C3=87=C4=B1k=C4=B1=C5=9F_yap?=', 'Çıkış yap'];
        yield 'iso-8859-9' => ['=?ISO-8859-9?Q?=DE=FEk_=FD=F0?=', 'Şşk ığ'];
        yield 'windows-1254' => ['=?windows-1254?B?' . base64_encode("G\xFCnayd\xFDn") . '?=', 'Günaydın'];
        yield 'adjacent words' => ['=?UTF-8?Q?Robotik?= =?UTF-8?Q?_at=C3=B6lye?=', 'Robotik atölye'];
        yield 'mixed with text' => ['Re: =?UTF-8?B?' . base64_encode('Ör') . '?= teklif', 'Re: Ör teklif'];
    }

    #[DataProvider('encodedWords')]
    public function testEncodedWords(string $raw, string $expected): void
    {
        self::assertSame($expected, MailHeader::decode($raw));
    }

    public function testRawEightBitTurkishHeaderBecomesUtf8(): void
    {
        self::assertSame('Ödeme hatırlatması', MailHeader::decode("\xD6deme hat\xFDrlatmas\xFD"));
        self::assertTrue(mb_check_encoding(MailHeader::decode("\xFF\xFE broken"), 'UTF-8'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function addresses(): iterable
    {
        yield 'name and address' => ['"Ayşe Yılmaz" <Ayse@Ornek.com>', 'Ayşe Yılmaz', 'ayse@ornek.com'];
        yield 'bare address' => ['info@ornek.com', '', 'info@ornek.com'];
        yield 'angle only' => ['<info@ornek.com>', '', 'info@ornek.com'];
        yield 'encoded name' => ['=?UTF-8?B?' . base64_encode('Bilim Ortaokulu') . '?= <okul@ornek.com>', 'Bilim Ortaokulu', 'okul@ornek.com'];
        yield 'escaped quote' => ['"Kurs \"Scratch\"" <kurs@example.com>', 'Kurs "Scratch"', 'kurs@example.com'];
        yield 'list takes first' => ['a@ornek.com, b@ornek.com', '', 'a@ornek.com'];
        yield 'name equals address' => ['"x@ornek.com" <x@ornek.com>', '', 'x@ornek.com'];
    }

    #[DataProvider('addresses')]
    public function testAddresses(string $raw, string $name, string $email): void
    {
        self::assertSame(['name' => $name, 'email' => $email], MailHeader::address($raw));
    }

    public function testContentType(): void
    {
        self::assertSame(
            ['type' => 'multipart/alternative', 'params' => ['boundary' => 'a;b', 'charset' => 'utf-8']],
            MailHeader::contentType('Multipart/Alternative; boundary="a;b"; charset=utf-8')
        );
        self::assertSame('text/plain', MailHeader::contentType('')['type']);
    }

    public function testPlainPreviewIsQuotedPrintableDecodedAndTrimmed(): void
    {
        $headers = ['content-type' => 'text/plain; charset=utf-8', 'content-transfer-encoding' => 'quoted-printable'];
        $body = "Merhaba Hocam,=0A=0Ao=C4=9Flum Can i=C3=A7in kay=C4=B1t\n> eski alıntı\nyapmak istiyoruz.=";
        self::assertSame('Merhaba Hocam, oğlum Can için kayıt yapmak istiyoruz.', MessagePreview::from($headers, $body));

        $long = str_repeat('kelime ', 60);
        $preview = MessagePreview::from(['content-type' => 'text/plain'], $long);
        self::assertSame(MessagePreview::LENGTH, mb_strlen($preview));
        self::assertStringEndsWith('…', $preview);
    }

    public function testMultipartPrefersPlainTextAndSurvivesCutBase64(): void
    {
        $text = base64_encode('Bahar dönemi için 8 haftalık bir atölye öneriyoruz.');
        $body = "preamble\r\n--b1\r\nContent-Type: multipart/alternative; boundary=b2\r\n\r\n"
            . "--b2\r\nContent-Type: text/html; charset=utf-8\r\n\r\n<p>HTML sürüm</p>\r\n"
            . "--b2\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split($text, 20) . "\r\n--b2--\r\n--b1\r\nContent-Type: application/pdf\r\nContent-Disposition: attachment\r\n\r\nJVBERi0";
        $headers = ['content-type' => 'multipart/mixed; boundary="b1"'];
        self::assertSame('Bahar dönemi için 8 haftalık bir atölye öneriyoruz.', MessagePreview::from($headers, $body));
        self::assertTrue(MessagePreview::hasAttachment($headers));

        // The first 2 KB may end inside a base64 line or a UTF-8 character.
        $cut = MessagePreview::from(['content-type' => 'text/plain; charset=utf-8', 'content-transfer-encoding' => 'base64'], substr($text, 0, 23));
        self::assertTrue(mb_check_encoding($cut, 'UTF-8'));
        self::assertStringStartsWith('Bahar d', $cut);
    }

    public function testHtmlOnlyPreviewDropsMarkupStylesAndEntities(): void
    {
        $headers = ['content-type' => 'text/html; charset=ISO-8859-9'];
        $body = "<html><head><style>p{color:red}</style><title>x</title></head><body><p>Planl\xFD&nbsp;bak\xFDm</p><div>&amp; bilgi</div><script>alert(1)</script><a href=\"";
        self::assertSame('Planlı bakım & bilgi', MessagePreview::from($headers, $body));
        self::assertFalse(MessagePreview::hasAttachment($headers));
    }

    public function testFolderRoles(): void
    {
        self::assertSame('sent', FolderRoles::fromFlags(['\\HasNoChildren', '\\Sent']));
        self::assertSame('junk', FolderRoles::fromFlags(['\\Junk']));
        self::assertNull(FolderRoles::fromFlags(['\\HasChildren']));
        self::assertSame('trash', FolderRoles::fromName('Çöp Kutusu'));
        self::assertSame('sent', FolderRoles::fromName('Sent Items'));
        self::assertSame('junk', FolderRoles::fromName('spam'));
        self::assertSame('drafts', FolderRoles::fromName('Taslaklar'));
        self::assertNull(FolderRoles::fromName('Projeler'));
        self::assertLessThan(FolderRoles::rank(null), FolderRoles::rank('trash'));
        self::assertLessThan(FolderRoles::rank('sent'), FolderRoles::rank('inbox'));
    }

    public function testModifiedUtf7FolderNames(): void
    {
        self::assertSame('Gönderilmiş', ImapMailStore::decodeName('G&APY-nderilmi&AV8-'));
        self::assertSame('Projeler', ImapMailStore::decodeName('Projeler'));
        self::assertSame('A&B', ImapMailStore::decodeName('A&-B'));
    }

    public function testSummaryInitialsAndSender(): void
    {
        self::assertSame('AY', (new MessageSummary(1, 'Ayşe Yılmaz', 'ayse@ornek.com', '', '', 0))->initials());
        self::assertSame('ŞK', (new MessageSummary(1, 'şule kaya demir', 's@ornek.com', '', '', 0))->initials());
        $bare = new MessageSummary(1, '', 'udemy@ornek.com', '', '', 0);
        self::assertSame('U', $bare->initials());
        self::assertSame('udemy@ornek.com', $bare->sender());
        self::assertSame('?', (new MessageSummary(1, '', '', '', '', 0))->initials());
    }
}
