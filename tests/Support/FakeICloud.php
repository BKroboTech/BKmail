<?php

declare(strict_types=1);

namespace Tests\Support;

/** In-memory stand-in for one iCloud account with the calendar "BKmail Test". */
final class FakeICloud
{
    public const CALENDAR = 'https://p01-caldav.icloud.com/123/calendars/test/';

    /** @var array<string, array{etag: string, ics: string}> by object name */
    public array $objects = [];
    /** @var list<array{method: string, url: string, headers: list<string>, body: string}> */
    public array $requests = [];
    /** @var array<string, array{int, string}> forced answers: part of "METHOD body" → [status, body] */
    public array $fail = [];
    /** @var array<string, int> object name → version of its last change */
    private array $changed = [];
    private int $version = 0;

    /**
     * @param list<string> $headers
     * @return array{status: int, body: string}
     */
    public function __invoke(string $method, string $url, array $headers, ?string $body): array
    {
        $body = (string) $body;
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        foreach ($this->fail as $needle => [$status, $answer]) {
            if (str_contains($method . ' ' . $body, $needle)) {
                return ['status' => $status, 'body' => $answer];
            }
        }
        $path = (string) parse_url(self::CALENDAR, PHP_URL_PATH);
        if ($method === 'PROPFIND') {
            if (str_contains($body, 'current-user-principal')) {
                return self::multi('<D:response><D:href>/</D:href><D:propstat><D:prop><D:current-user-principal><D:href>/123/principal/</D:href></D:current-user-principal></D:prop></D:propstat></D:response>');
            }
            if (str_contains($body, 'calendar-home-set')) {
                return self::multi('<D:response><D:propstat><D:prop><C:calendar-home-set><D:href>https://p01-caldav.icloud.com:443/123/calendars/</D:href></C:calendar-home-set></D:prop></D:propstat></D:response>');
            }

            return self::multi('<D:response><D:href>' . $path . '</D:href><D:propstat><D:prop><D:displayname>BKmail Test</D:displayname>'
                . '<D:resourcetype><D:collection/><C:calendar/></D:resourcetype><A:calendar-color>#FF9500FF</A:calendar-color>'
                . '<C:supported-calendar-component-set><C:comp name="VEVENT"/></C:supported-calendar-component-set>'
                . '<D:current-user-privilege-set><D:privilege><D:write/></D:privilege></D:current-user-privilege-set></D:prop></D:propstat></D:response>');
        }
        if ($method === 'REPORT' && str_contains($body, 'sync-collection')) {
            preg_match('~<D:sync-token>(\d*)</D:sync-token>~', $body, $m);
            $since = (int) ($m[1] ?? 0);
            $out = '';
            foreach ($this->changed as $name => $version) {
                if ($version > $since) {
                    $out .= isset($this->objects[$name])
                        ? '<D:response><D:href>' . $path . $name . '</D:href><D:propstat><D:prop><D:getetag>' . $this->objects[$name]['etag'] . '</D:getetag></D:prop></D:propstat></D:response>'
                        : '<D:response><D:href>' . $path . $name . '</D:href><D:status>HTTP/1.1 404 Not Found</D:status></D:response>';
                }
            }

            return self::multi($out . '<D:sync-token>' . $this->version . '</D:sync-token>');
        }
        if ($method === 'REPORT' && str_contains($body, 'calendar-query')) {
            preg_match('~<C:text-match[^>]*>([^<]*)<~', $body, $m);
            $found = array_filter($this->objects, static fn (array $o): bool => str_contains($o['ics'], 'UID:' . ($m[1] ?? '')));

            return self::multi(implode('', array_map(static fn (string $n): string => '<D:response><D:href>' . $path . $n . '</D:href></D:response>', array_keys($found))));
        }
        if ($method === 'REPORT') {
            preg_match_all('~<D:href>([^<]+)</D:href>~', $body, $m);
            $out = '';
            foreach ($m[1] as $href) {
                $object = $this->objects[basename($href)] ?? null;
                $out .= $object === null
                    ? '<D:response><D:href>' . $href . '</D:href><D:status>HTTP/1.1 404 Not Found</D:status></D:response>'
                    : '<D:response><D:href>' . $href . '</D:href><D:propstat><D:prop><D:getetag>' . $object['etag'] . '</D:getetag><C:calendar-data>'
                        . htmlspecialchars($object['ics'], ENT_XML1) . '</C:calendar-data></D:prop></D:propstat></D:response>';
            }

            return self::multi($out);
        }
        $name = basename($url);
        foreach ($headers as $header) {
            if (str_starts_with($header, 'If-Match: ') && substr($header, 10) !== ($this->objects[$name]['etag'] ?? '')) {
                return ['status' => 412, 'body' => ''];
            }
            if ($header === 'If-None-Match: *' && isset($this->objects[$name])) {
                return ['status' => 412, 'body' => ''];
            }
        }
        if ($method === 'DELETE') {
            $this->remove($name);

            return ['status' => 204, 'body' => ''];
        }
        $this->put($name, $body);

        return ['status' => 201, 'body' => ''];
    }

    public function put(string $name, string $ics): void
    {
        $this->changed[$name] = ++$this->version;
        $this->objects[$name] = ['etag' => '"' . $this->version . '"', 'ics' => $ics];
    }

    public function remove(string $name): void
    {
        unset($this->objects[$name]);
        $this->changed[$name] = ++$this->version;
    }

    /** A VCALENDAR with one VEVENT made of the given lines. */
    public static function ics(string ...$lines): string
    {
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\n" . implode("\r\n", $lines) . "\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
    }

    /** @return array{status: int, body: string} */
    private static function multi(string $inner): array
    {
        return ['status' => 207, 'body' => '<?xml version="1.0" encoding="utf-8"?><D:multistatus xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav" xmlns:A="http://apple.com/ns/ical/">' . $inner . '</D:multistatus>'];
    }
}
