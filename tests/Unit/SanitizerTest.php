<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\MimePart;
use App\Services\Sanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TempDirs;

/**
 * Mail HTML cleaning against a list of known XSS tricks (SPEC §6, §13).
 */
final class SanitizerTest extends TestCase
{
    use TempDirs;

    protected function setUp(): void
    {
        $this->useTempDirs();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirs();
    }

    /** @return array<string, array{string}> */
    public static function attacks(): array
    {
        return [
            'script' => ['<script>alert(1)</script>'],
            'script case' => ['<ScRiPt src="https://kotu.example.com/x.js"></ScRiPt>'],
            'event attribute' => ['<img src="x" onerror="alert(1)">'],
            'body onload' => ['<body onload="alert(1)">'],
            'svg onload' => ['<svg onload="alert(1)"><circle r="5"/></svg>'],
            'svg script' => ['<svg><script>alert(1)</script></svg>'],
            'javascript link' => ['<a href="javascript:alert(1)">x</a>'],
            'javascript entity' => ['<a href="jav&#x09;ascript:alert(1)">x</a>'],
            'javascript upper' => ['<a href=" JAVASCRIPT:alert(1)">x</a>'],
            'vbscript' => ['<a href="vbscript:msgbox(1)">x</a>'],
            'data html link' => ['<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">x</a>'],
            'iframe' => ['<iframe src="https://kotu.example.com"></iframe>'],
            'frameset' => ['<frameset><frame src="javascript:alert(1)"></frameset>'],
            'object' => ['<object data="https://kotu.example.com/x.swf"></object>'],
            'embed' => ['<embed src="https://kotu.example.com/x.swf">'],
            'form' => ['<form action="https://kotu.example.com/steal"><input name="password"><button>Gönder</button></form>'],
            'meta refresh' => ['<meta http-equiv="refresh" content="0;url=javascript:alert(1)">'],
            'base' => ['<base href="javascript:alert(1)//">'],
            'link stylesheet' => ['<link rel="stylesheet" href="https://kotu.example.com/x.css">'],
            'style block' => ['<style>@import "https://kotu.example.com/x.css"; body{background:url(javascript:alert(1))}</style>'],
            'style expression' => ['<div style="width: expression(alert(1))">x</div>'],
            'style javascript url' => ['<div style="background-image: url(javascript:alert(1))">x</div>'],
            'style behavior' => ['<div style="behavior: url(x.htc); -moz-binding: url(x.xml#xss)">x</div>'],
            'math href' => ['<math><a xlink:href="javascript:alert(1)">x</a></math>'],
            'formaction' => ['<button formaction="javascript:alert(1)">x</button>'],
            'srcdoc' => ['<iframe srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;"></iframe>'],
            'unclosed' => ['<img src=x onerror=alert(1)//'],
            'comment trick' => ['<!--<img src="--><img src=x onerror=alert(1)//">'],
            'noscript' => ['<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>'],
            'template' => ['<template><script>alert(1)</script></template>'],
            'position overlay' => ['<div style="position:fixed;top:0;left:0;width:100%;height:100%">Şifrenizi girin</div>'],
        ];
    }

    #[DataProvider('attacks')]
    public function testKnownAttacksAreRemoved(string $html): void
    {
        $clean = Sanitizer::html($html, [], true);
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?><div>' . $clean . '</div>');
        $forbidden = ['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'form', 'input', 'button', 'meta', 'base', 'link', 'style', 'svg', 'math', 'template', 'noscript'];
        foreach ((new \DOMXPath($doc))->query('//*') ?: [] as $element) {
            self::assertInstanceOf(\DOMElement::class, $element);
            self::assertNotContains(strtolower($element->tagName), $forbidden, $html);
            foreach ($element->attributes ?? [] as $attribute) {
                $name = strtolower($attribute->name);
                $value = strtolower((string) preg_replace('/\s+/', '', $attribute->value));
                self::assertStringStartsNotWith('on', $name, $html);
                self::assertNotContains($name, ['formaction', 'srcdoc', 'xlink:href'], $html);
                if (in_array($name, ['href', 'src', 'action', 'background'], true)) {
                    self::assertMatchesRegularExpression('#^(https?:|mailto:|tel:|data:image/)#', $value, $html);
                }
                if ($name === 'style') {
                    self::assertDoesNotMatchRegularExpression('/expression|javascript|behavior|binding|position|url\(/', $value, $html);
                }
            }
        }
    }

    public function testLinksOpenSafelyAndRelativeLinksAreDropped(): void
    {
        $clean = Sanitizer::html('<a href="https://ornek.com/a">site</a> <a href="/logout">yerel</a> <a href="mailto:a@ornek.com">posta</a>');
        self::assertStringContainsString('href="https://ornek.com/a" target="_blank" rel="noreferrer noopener"', $clean);
        self::assertStringContainsString('<a>yerel</a>', $clean, 'A relative link would point at the app itself');
        self::assertStringContainsString('href="mailto:a@ornek.com"', $clean);
    }

    public function testExternalImagesAreBlockedUnlessAllowed(): void
    {
        $html = '<p>Merhaba</p><img src="https://izleme.example.com/p.gif" alt="piksel"><div style="background:url(https://izleme.example.com/b.png);color:#123456">x</div><img src="//izleme.example.com/q.gif">';
        self::assertTrue(Sanitizer::hasRemoteImages($html));
        self::assertFalse(Sanitizer::hasRemoteImages('<p><a href="https://ornek.com">link</a></p>'));

        $blocked = Sanitizer::html($html);
        self::assertStringNotContainsString('izleme.example.com', $blocked);
        self::assertStringContainsString('<p>Merhaba</p>', $blocked);
        self::assertStringContainsString('color:#123456', $blocked, 'Harmless inline styles stay');

        $shown = Sanitizer::html($html, [], true);
        self::assertStringContainsString('src="https://izleme.example.com/p.gif"', $shown);
    }

    public function testCidImagesBecomeDataUris(): void
    {
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $part = new MimePart('1.2', ['content-transfer-encoding' => 'base64'], 'image/png', [], 'inline', null, 'logo@x', base64_encode($png));
        $svg = new MimePart('1.3', [], 'image/svg+xml', [], 'inline', null, 'bad@x', '<svg onload="alert(1)"/>');

        $clean = Sanitizer::html('<img src="cid:logo@x" alt="logo"><img src="cid:bad@x"><img src="cid:none@x">', ['logo@x' => $part, 'bad@x' => $svg]);
        self::assertStringContainsString('src="data:image/png;base64,' . base64_encode($png) . '"', $clean);
        self::assertSame(1, substr_count($clean, 'src='), 'SVG and unknown cid images are dropped');
        self::assertStringNotContainsString('cid.invalid', $clean);
    }

    public function testTurkishTextAndTablesSurvive(): void
    {
        $clean = Sanitizer::html('<table width="600"><tr><td align="center"><font color="red">Çağrı Şükrü İğdır</font></td></tr></table>');
        self::assertStringContainsString('Çağrı Şükrü İğdır', $clean);
        self::assertStringContainsString('<td align="center">', $clean);
    }

    public function testPlainTextIsEscapedAndLinked(): void
    {
        $html = Sanitizer::text("Merhaba <b>Can</b>,\nbak: https://ornek.com/kurs?a=1&b=2. ve javascript:alert(1)");
        self::assertStringContainsString('Merhaba &lt;b&gt;Can&lt;/b&gt;,', $html);
        self::assertStringContainsString('<a href="https://ornek.com/kurs?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">https://ornek.com/kurs?a=1&amp;b=2</a>.', $html);
        self::assertStringNotContainsString('href="javascript', $html);
    }
}
