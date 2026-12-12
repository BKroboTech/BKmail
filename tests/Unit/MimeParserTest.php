<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Message;
use App\Services\MailHeader;
use App\Services\MimeParser;
use PHPUnit\Framework\TestCase;

/**
 * MIME structure and charset decoding of opened messages (SPEC §8.3, §13).
 */
final class MimeParserTest extends TestCase
{
    private static function crlf(string $raw): string
    {
        return str_replace("\n", "\r\n", $raw);
    }

    public function testAlternativeWithInlineImageAndTurkishAttachment(): void
    {
        $png = base64_encode((string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $raw = self::crlf(<<<MAIL
From: =?UTF-8?B?QXnFn2UgWcSxbG1heg==?= <Ayse@Ornek.com>
To: "Yılmaz, Can" <can@ornek.com>, info@ornek.com
Cc: =?ISO-8859-9?Q?=DEule?= <sule@ornek.com>
Subject: =?UTF-8?Q?Kay=C4=B1t_formu?=
Date: Fri, 12 Jun 2026 09:30:00 +0300
MIME-Version: 1.0
Content-Type: multipart/mixed; boundary="mix"

This is a multi-part message.
--mix
Content-Type: multipart/alternative; boundary="alt"

--alt
Content-Type: text/plain; charset=windows-1254
Content-Transfer-Encoding: quoted-printable

=DE=FEk =E7ocu=F0um i=E7in kay=FDt.
--alt
Content-Type: multipart/related; boundary="rel"

--rel
Content-Type: text/html; charset=utf-8
Content-Transfer-Encoding: base64

PHA+xZ7EsWsgPGltZyBzcmM9ImNpZDpsb2dvQHgiPjwvcD4=
--rel
Content-Type: image/png
Content-ID: <logo@x>
Content-Transfer-Encoding: base64

{$png}
--rel--
--alt--
--mix
Content-Type: application/pdf; name="=?UTF-8?B?S2F5xLF0X2Zvcm11LnBkZg==?="
Content-Disposition: attachment; filename*=UTF-8''Kay%C4%B1t%20formu%20%C3%B6rnek.pdf
Content-Transfer-Encoding: base64

JVBERi0xLjQK
--mix
Content-Type: message/rfc822

From: a@ornek.com
Subject: iletilen

govde
--mix--
MAIL);
        $m = Message::fromRaw(7, $raw, false, true, 1);

        self::assertSame('Kayıt formu', $m->subject);
        self::assertSame(['name' => 'Ayşe Yılmaz', 'email' => 'ayse@ornek.com'], $m->from);
        self::assertSame([['name' => 'Yılmaz, Can', 'email' => 'can@ornek.com'], ['name' => '', 'email' => 'info@ornek.com']], $m->to);
        self::assertSame('Şule', $m->cc[0]['name']);
        self::assertSame(strtotime('2026-06-12 06:30:00 UTC'), $m->date);
        self::assertSame('Şşk çocuğum için kayıt.', trim((string) $m->text), 'windows-1254 quoted-printable');
        self::assertStringContainsString('<p>Şık <img src="cid:logo@x"></p>', (string) $m->html);
        self::assertTrue($m->hasBothBodies());
        self::assertSame(['logo@x'], array_keys($m->inline), 'Referenced cid image is inline, not an attachment');

        self::assertCount(2, $m->attachments);
        [$pdf, $eml] = $m->attachments;
        self::assertSame('Kayıt formu örnek.pdf', $pdf->name, 'RFC 2231 filename wins over the name parameter');
        self::assertSame('application/pdf', $pdf->type);
        self::assertSame('2', $pdf->part);
        self::assertTrue($pdf->previewable());
        self::assertSame('PDF', $pdf->badge());
        self::assertSame("%PDF-1.4\n", $m->part('2')?->bytes());
        self::assertSame('message/rfc822', $eml->type);
        self::assertStringEndsWith('.eml', $eml->name);
        self::assertFalse($eml->previewable());
        self::assertNull($m->part('9'));
    }

    public function testSinglePartLegacyCharsetsAndBrokenInput(): void
    {
        $iso = Message::fromRaw(1, "Subject: =?ISO-8859-9?Q?G=FCnayd=FDn?=\nContent-Type: text/plain; charset=ISO-8859-9\n\n\xDD\xFEte \xFEubat \xE7izelgesi", true, false, 99);
        self::assertSame('Günaydın', $iso->subject);
        self::assertSame("İşte şubat çizelgesi", $iso->text);
        self::assertNull($iso->html);
        self::assertSame(99, $iso->date, 'No Date header: arrival time');

        $raw8 = Message::fromRaw(1, "Subject: \xDEikayet\nFrom: \xC7a\xF0r\xFD <c@ornek.com>\n\nmetin", true, false, 1);
        self::assertSame('Şikayet', $raw8->subject, 'Raw 8-bit header without charset: windows-1254');
        self::assertSame('Çağrı', $raw8->from['name']);

        $broken = Message::fromRaw(1, "Content-Type: multipart/mixed\n\nno boundary here", true, false, 1);
        self::assertSame('no boundary here', $broken->text);

        $htmlOnly = Message::fromRaw(1, "Content-Type: text/html; charset=utf-8\n\n<b>Merhaba</b>", true, false, 1);
        self::assertSame('<b>Merhaba</b>', $htmlOnly->html);
        self::assertNull($htmlOnly->text);
        self::assertFalse($htmlOnly->hasBothBodies());

        $cut = MimeParser::decodeTransfer('base64', base64_encode('çok güzel') . "\n");
        self::assertSame('çok güzel', $cut);
        self::assertSame('Ş?', MailHeader::toUtf8("\xC5\x9E\xC3", 'utf-8'), 'Cut UTF-8 stays UTF-8, not windows-1254');
    }

    public function testFilenameParameters(): void
    {
        $params = MailHeader::contentType("attachment; filename*0*=UTF-8''%C3%87ok%20uzun%20; filename*1*=dosya%20ad%C4%B1.docx")['params'];
        self::assertSame('Çok uzun dosya adı.docx', MailHeader::param($params, 'filename'));
        $params = MailHeader::contentType('attachment; filename="=?UTF-8?Q?=C3=B6zet.txt?="')['params'];
        self::assertSame('özet.txt', MailHeader::param($params, 'filename'));
        self::assertNull(MailHeader::param([], 'filename'));
        self::assertSame('sayfa.html', \App\Models\Attachment::cleanName('..\\..\\sayfa.html'));
        self::assertSame('a_b_c.txt', \App\Models\Attachment::cleanName("a:b\x01c.txt"));
        self::assertSame('', \App\Models\Attachment::cleanName(' .. '));
    }
}
