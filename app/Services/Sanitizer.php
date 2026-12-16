<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Paths;
use App\Models\MimePart;
use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Cleans mail HTML with HTMLPurifier (SPEC §6): no script, form, frame, object,
 * event attribute, javascript:/data: link or <style> block; links open in a new
 * tab without opener or referrer. External images are removed unless allowed;
 * cid: images are put back afterwards as data: URIs built from the message itself.
 */
final class Sanitizer
{
    /** Relative URLs are made absolute against this dead host, so they never reach the app. */
    private const BASE = 'https://cid.invalid/';
    private const INLINE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
    private const MAX_INLINE_BYTES = 5_000_000;

    /** @var array<string, HTMLPurifier> */
    private static array $purifiers = [];

    /** Does the HTML load anything from the network (images, backgrounds)? */
    public static function hasRemoteImages(string $html): bool
    {
        return preg_match('#(?:\bsrc|\bsrcset|\bbackground)\s*=\s*["\']?\s*(?:https?:)?//#i', $html) === 1
            || preg_match('#url\(\s*["\']?\s*(?:https?:)?//#i', $html) === 1;
    }

    /**
     * @param array<string, MimePart> $inline content id → image part
     */
    public static function html(string $html, array $inline = [], bool $allowRemote = false): string
    {
        $placeholders = [];
        $html = (string) preg_replace_callback(
            '#(\bsrc\s*=\s*["\']?)\s*cid:([^"\'\s>]+)#i',
            static function (array $m) use ($inline, &$placeholders): string {
                $cid = rawurldecode($m[2]);
                $part = $inline[$cid] ?? null;
                if ($part === null || !in_array($part->type, self::INLINE_TYPES, true)) {
                    return $m[1];
                }
                $key = 'p' . count($placeholders);
                $placeholders[$key] = $part;

                return $m[1] . self::BASE . '__cid__/' . $key;
            },
            $html
        );

        $clean = self::purifier($allowRemote)->purify($html);

        $clean = (string) preg_replace_callback(
            '#src="' . preg_quote(self::BASE, '#') . '__cid__/(p[0-9]+)"#',
            static function (array $m) use ($placeholders): string {
                $part = $placeholders[$m[1]] ?? null;
                $bytes = $part?->bytes() ?? '';
                if ($part === null || $bytes === '' || strlen($bytes) > self::MAX_INLINE_BYTES) {
                    return 'src=""';
                }

                return 'src="data:' . $part->type . ';base64,' . base64_encode($bytes) . '"';
            },
            $clean
        );

        // Relative links and unknown cid: images pointed at the app itself: drop them.
        return (string) preg_replace('# (?:href|src)="' . preg_quote(self::BASE, '#') . '[^"]*"#', '', $clean);
    }

    /**
     * What the compose editor sends (SPEC §8.4): only its own formatting survives.
     */
    public static function compose(string $html): string
    {
        $key = 'compose|' . Paths::storage('cache/htmlpurifier');
        if (!isset(self::$purifiers[$key])) {
            $config = self::baseConfig();
            $config->set('HTML.Allowed', 'p,br,div,b,strong,i,em,u,ul,ol,li,a[href],blockquote');
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
            self::$purifiers[$key] = new HTMLPurifier($config);
        }

        return trim(self::$purifiers[$key]->purify($html));
    }

    /** The plain text alternative of an HTML body: lines kept, links written out. */
    public static function toText(string $html): string
    {
        $html = (string) preg_replace('#<(style|script|head|title)\b[^>]*>.*?</\1>#is', '', $html);
        $html = (string) preg_replace_callback(
            '#<a\b[^>]*href="(https?://[^"]+|mailto:[^"]+)"[^>]*>(.*?)</a>#is',
            static function (array $m): string {
                $label = trim(strip_tags($m[2]));
                $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return $label === '' || $label === $url || 'mailto:' . $label === $url ? $url : $label . ' (' . $url . ')';
            },
            $html
        );
        $html = (string) preg_replace('#<br\s*/?>(?:\r?\n)?#i', "\n", $html);
        $html = (string) preg_replace('#<li\b[^>]*>#i', "\n- ", $html);
        $html = (string) preg_replace('#</(p|div|li|h[1-6]|blockquote|tr|table|ul|ol)>#i', "\n", $html);
        $html = (string) preg_replace('#<(p|div|blockquote|ul|ol|table)\b[^>]*>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/[ \t\x{00A0}]+\n/u', "\n", $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    /** Plain text as safe HTML: escaped, web links made clickable. */
    public static function text(string $text): string
    {
        $parts = preg_split('#(https?://[^\s<>"\']+)#i', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $out = '';
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $out .= htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                continue;
            }
            $trail = '';
            if (preg_match('/[.,;:!?)\]]+$/', $part, $m) === 1) {
                $trail = $m[0];
                $part = substr($part, 0, -strlen($trail));
            }
            $url = htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $out .= '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $url . '</a>'
                . htmlspecialchars($trail, ENT_QUOTES, 'UTF-8');
        }

        return $out;
    }

    private static function purifier(bool $allowRemote): HTMLPurifier
    {
        $cache = Paths::storage('cache/htmlpurifier');
        $key = ($allowRemote ? 'remote|' : 'local|') . $cache;
        if (isset(self::$purifiers[$key])) {
            return self::$purifiers[$key];
        }
        $config = self::baseConfig();
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('URI.Base', self::BASE);
        $config->set('URI.MakeAbsolute', true);
        $config->set('URI.DisableExternalResources', !$allowRemote);
        $config->set('HTML.TargetBlank', true);
        $config->set('HTML.TargetNoopener', true);
        $config->set('HTML.TargetNoreferrer', true);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('HTML.ForbiddenElements', ['form', 'input', 'button', 'select', 'textarea', 'iframe', 'object', 'embed', 'applet', 'base', 'meta', 'link']);

        return self::$purifiers[$key] = new HTMLPurifier($config);
    }

    private static function baseConfig(): HTMLPurifier_Config
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('HTML.Doctype', 'XHTML 1.0 Transitional');
        $config->set('Core.RemoveProcessingInstructions', true);
        $cache = Paths::storage('cache/htmlpurifier');
        if (is_dir($cache) || @mkdir($cache, 0775, true)) {
            $config->set('Cache.SerializerPath', $cache);
        } else {
            $config->set('Cache.DefinitionImpl', null);
        }

        return $config;
    }
}
