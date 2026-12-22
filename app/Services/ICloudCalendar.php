<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\DateFormat;
use Closure;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Minimal CalDAV client for iCloud (SPEC §9I). A calendar is addressed by its
 * collection URL, an event by sha1 of its object URL. Credentials go only to
 * https://*.icloud.com. The transport can be replaced, so tests never reach Apple.
 */
final class ICloudCalendar implements CalendarClient
{
    private const HOME = 'https://caldav.icloud.com/';
    private const NS = 'xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav" xmlns:CS="http://calendarserver.org/ns/" xmlns:A="http://apple.com/ns/ical/"';
    private const BATCH = 50;
    private const MAX_ROUNDS = 40;

    /** @var (Closure(string, string, list<string>, ?string): array{status: int, body: string, location?: string})|null */
    private static ?Closure $transport = null;

    public function __construct(private string $appleId, private string $password, private CalendarStore $store, private string $email)
    {
    }

    /** @param (Closure(string, string, list<string>, ?string): array{status: int, body: string, location?: string})|null $transport */
    public static function setTransport(?Closure $transport): void
    {
        self::$transport = $transport;
    }

    public static function allowed(string $url): bool
    {
        return preg_match('~^https://([a-z0-9-]+\.)*icloud\.com(:443)?/~i', $url) === 1;
    }

    /** @return list<array<string, mixed>> the event calendars, in the shape of Google's calendar list */
    public function calendars(): array
    {
        $principal = $this->property(self::HOME, '<D:current-user-principal/>', 'd:current-user-principal/d:href');
        $home = $this->property($principal, '<C:calendar-home-set/>', 'c:calendar-home-set/d:href');
        $answer = $this->dav('PROPFIND', $home, '<D:propfind ' . self::NS . '><D:prop><D:displayname/><D:resourcetype/><A:calendar-color/>'
            . '<C:supported-calendar-component-set/><D:current-user-privilege-set/></D:prop></D:propfind>', '1');
        $out = [];
        foreach ($this->nodes($answer['xpath'], '//d:response') as $node) {
            $x = $answer['xpath'];
            if ($this->nodes($x, './/d:resourcetype/c:calendar', $node) === [] || $this->nodes($x, './/c:supported-calendar-component-set/c:comp[@name="VEVENT"]', $node) === []) {
                continue;
            }
            $url = self::resolve($home, $this->text($x, 'd:href', $node));
            $color = substr($this->text($x, './/a:calendar-color', $node), 0, 7);
            $out[] = [
                'id' => $url,
                'summary' => $this->text($x, './/d:displayname', $node) ?: $url,
                'backgroundColor' => $color,
                'accessRole' => $this->nodes($x, './/d:current-user-privilege-set/d:privilege/*[local-name()="write" or local-name()="write-content" or local-name()="all" or local-name()="bind"]', $node) === [] ? 'reader' : 'owner',
                'selected' => true,
            ];
        }

        return $out;
    }

    /**
     * Objects changed since the token; everything is fetched before it is returned.
     *
     * @return array{items: list<array{href: string, etag: string, ics: string}>, deleted: list<string>, syncToken: string}
     */
    public function changes(string $calendarUrl, string $token): array
    {
        $changed = [];
        $deleted = [];
        for ($round = 0; ; $round++) {
            $answer = $this->dav('REPORT', $calendarUrl, '<D:sync-collection ' . self::NS . '><D:sync-token>' . htmlspecialchars($token, ENT_XML1) . '</D:sync-token>'
                . '<D:sync-level>1</D:sync-level><D:prop><D:getetag/></D:prop></D:sync-collection>', '1');
            $x = $answer['xpath'];
            $truncated = false;
            foreach ($this->nodes($x, '//d:response') as $node) {
                $status = $this->text($x, 'd:status', $node);
                if (str_contains($status, ' 507 ')) {
                    $truncated = true;
                    continue;
                }
                $href = self::resolve($calendarUrl, $this->text($x, 'd:href', $node));
                if (str_contains($status, ' 404 ')) {
                    $deleted[$href] = $href;
                    unset($changed[$href]);
                } elseif (rtrim($href, '/') !== rtrim($calendarUrl, '/')) {
                    $changed[$href] = $href;
                }
            }
            $token = $this->text($x, '/d:multistatus/d:sync-token');
            if ($token === '' || $round >= self::MAX_ROUNDS) {
                throw new CalendarException(CalendarException::FAILED);
            }
            if (!$truncated) {
                break;
            }
        }
        $items = [];
        foreach (array_chunk(array_values($changed), self::BATCH) as $batch) {
            $hrefs = implode('', array_map(static fn (string $u): string => '<D:href>' . htmlspecialchars((string) parse_url($u, PHP_URL_PATH), ENT_XML1) . '</D:href>', $batch));
            $answer = $this->dav('REPORT', $calendarUrl, '<C:calendar-multiget ' . self::NS . '><D:prop><D:getetag/><C:calendar-data/></D:prop>' . $hrefs . '</C:calendar-multiget>', '1');
            $x = $answer['xpath'];
            $answered = 0;
            foreach ($this->nodes($x, '//d:response') as $node) {
                $href = self::resolve($calendarUrl, $this->text($x, 'd:href', $node));
                $ics = $this->text($x, './/c:calendar-data', $node);
                if ($ics !== '') {
                    $items[] = ['href' => $href, 'etag' => $this->text($x, './/d:getetag', $node), 'ics' => $ics];
                    $answered++;
                } elseif (str_contains($this->text($x, 'd:status', $node), ' 404 ')) {
                    $deleted[$href] = $href;
                    $answered++;
                }
            }
            if ($answered < count($batch)) {
                throw new CalendarException(CalendarException::FAILED); // half an answer is not applied
            }
        }

        return ['items' => $items, 'deleted' => array_values($deleted), 'syncToken' => $token];
    }

    /** Whether an event with this iCalendar UID is in the calendar. */
    public function hasUid(string $calendarUrl, string $uid): bool
    {
        $answer = $this->dav('REPORT', $calendarUrl, '<C:calendar-query ' . self::NS . '><D:prop><D:getetag/></D:prop><C:filter><C:comp-filter name="VCALENDAR">'
            . '<C:comp-filter name="VEVENT"><C:prop-filter name="UID"><C:text-match collation="i;octet">' . htmlspecialchars($uid, ENT_XML1)
            . '</C:text-match></C:prop-filter></C:comp-filter></C:comp-filter></C:filter></C:calendar-query>', '1');

        return $this->nodes($answer['xpath'], '//d:response') !== [];
    }

    public function get(string $calendarId, string $eventId): array
    {
        return $this->read($calendarId, $this->object($calendarId, $eventId)['href']);
    }

    public function insert(string $calendarId, array $event): array
    {
        $uid = self::uuid();

        return $this->put($calendarId, $uid . '.ics', ICalendar::create($event, $uid, Clock::now()));
    }

    /** @return array<string, mixed> */
    public function add(string $calendarId, string $ics): array
    {
        return $this->put($calendarId, self::uuid() . '.ics', $ics);
    }

    public function patch(string $calendarId, string $eventId, array $changes, string $etag): array
    {
        $object = $this->object($calendarId, $eventId);
        $this->request('PUT', $object['href'], ['Content-Type: text/calendar; charset=utf-8', 'If-Match: ' . $etag], ICalendar::change($object['ics'], $changes, Clock::now()));

        return $this->read($calendarId, $object['href']);
    }

    public function move(string $calendarId, string $eventId, string $destination): array
    {
        $object = $this->object($calendarId, $eventId);
        if (!self::allowed($destination)) {
            throw new CalendarException(CalendarException::FAILED);
        }
        $target = rtrim($destination, '/') . '/' . basename((string) parse_url($object['href'], PHP_URL_PATH));
        $this->request('MOVE', $object['href'], ['Destination: ' . $target, 'Overwrite: F'], null);
        $this->store->removeObject($this->email, $this->store->calendarId($this->email, $calendarId), $eventId);

        return $this->read($destination, $target);
    }

    public function delete(string $calendarId, string $eventId, string $etag): void
    {
        $object = $this->object($calendarId, $eventId);
        $this->request('DELETE', $object['href'], ['If-Match: ' . $etag], null);
        $this->store->removeObject($this->email, $this->store->calendarId($this->email, $calendarId), $eventId);
    }

    public static function eventId(string $href): string
    {
        return sha1(rawurldecode((string) parse_url($href, PHP_URL_PATH)));
    }

    /** @return array<string, mixed> */
    private function put(string $calendarId, string $name, string $ics): array
    {
        $href = rtrim($calendarId, '/') . '/' . $name;
        $this->request('PUT', $href, ['Content-Type: text/calendar; charset=utf-8', 'If-None-Match: *'], $ics);

        return $this->read($calendarId, $href);
    }

    /**
     * Reads the object as the server has it now, and keeps it.
     *
     * @return array<string, mixed>
     */
    private function read(string $calendarId, string $href): array
    {
        $x = $this->dav('REPORT', $calendarId, '<C:calendar-multiget ' . self::NS . '><D:prop><D:getetag/><C:calendar-data/></D:prop><D:href>'
            . htmlspecialchars((string) parse_url($href, PHP_URL_PATH), ENT_XML1) . '</D:href></C:calendar-multiget>', '1')['xpath'];
        $ics = $this->text($x, '//c:calendar-data');
        if ($ics === '') {
            throw new CalendarException(str_contains($this->text($x, '//d:response/d:status'), ' 404 ') ? CalendarException::MISSING : CalendarException::FAILED);
        }
        $etag = $this->text($x, '//d:getetag');
        $id = self::eventId($href);
        $this->store->saveObject($this->email, $this->store->calendarId($this->email, $calendarId), $id, $href, $etag, $ics);
        $item = ICalendar::item($ics, $id, $etag, DateFormat::zone());
        if ($item === null) {
            throw new CalendarException(CalendarException::FAILED);
        }

        return $item;
    }

    /** @return array{href: string, etag: string, ics: string} */
    private function object(string $calendarId, string $eventId): array
    {
        return $this->store->object($this->email, $this->store->calendarId($this->email, $calendarId), $eventId)
            ?? throw new CalendarException(CalendarException::MISSING);
    }

    private function property(string $url, string $prop, string $path): string
    {
        $answer = $this->dav('PROPFIND', $url, '<D:propfind ' . self::NS . '><D:prop>' . $prop . '</D:prop></D:propfind>', '0');
        $href = $this->text($answer['xpath'], '//' . $path);
        if ($href === '') {
            throw new CalendarException(CalendarException::FAILED);
        }

        return self::resolve($answer['url'], $href);
    }

    /** @return array{xpath: DOMXPath, url: string} */
    private function dav(string $method, string $url, string $body, string $depth): array
    {
        $response = $this->request($method, $url, ['Content-Type: application/xml; charset=utf-8', 'Depth: ' . $depth], '<?xml version="1.0" encoding="utf-8"?>' . $body);
        $document = new DOMDocument();
        if ($response['status'] !== 207 || stripos($response['body'], '<!DOCTYPE') !== false
            || !@$document->loadXML($response['body'], LIBXML_NONET) || $document->documentElement?->localName !== 'multistatus') {
            throw new CalendarException(CalendarException::FAILED, $response['status']);
        }
        $xpath = new DOMXPath($document);
        foreach (['d' => 'DAV:', 'c' => 'urn:ietf:params:xml:ns:caldav', 'a' => 'http://apple.com/ns/ical/'] as $prefix => $namespace) {
            $xpath->registerNamespace($prefix, $namespace);
        }

        return ['xpath' => $xpath, 'url' => $response['url']];
    }

    /** @return list<\DOMNode> */
    private function nodes(DOMXPath $xpath, string $path, ?\DOMNode $context = null): array
    {
        $found = $xpath->query($path, $context);

        return $found === false ? [] : array_values(iterator_to_array($found));
    }

    private function text(DOMXPath $xpath, string $path, ?\DOMNode $context = null): string
    {
        $node = $this->nodes($xpath, $path, $context)[0] ?? null;

        return $node instanceof DOMElement ? trim($node->textContent) : '';
    }

    private static function resolve(string $base, string $href): string
    {
        if (preg_match('~^https?://~i', $href) === 1) {
            return $href;
        }
        $parts = parse_url($base);

        return 'https://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '') . '/' . ltrim($href, '/');
    }

    private static function uuid(): string
    {
        $h = bin2hex(random_bytes(16));

        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, body: string, url: string}
     */
    private function request(string $method, string $url, array $headers, ?string $body): array
    {
        $headers[] = 'Authorization: Basic ' . base64_encode($this->appleId . ':' . $this->password);
        for ($hop = 0; $hop < 4; $hop++) {
            if (!self::allowed($url)) {
                throw new CalendarException(CalendarException::FAILED);
            }
            $response = self::send($method, $url, $headers, $body);
            $status = $response['status'];
            if (in_array($status, [301, 302, 307, 308], true) && ($response['location'] ?? '') !== '') {
                $url = self::resolve($url, (string) $response['location']);
                continue;
            }
            if ($status >= 200 && $status < 300) {
                return ['status' => $status, 'body' => $response['body'], 'url' => $url];
            }
            // An expired sync token is told as 403 (or 409) with a DAV:valid-sync-token error.
            $gone = in_array($status, [403, 409, 507], true) && str_contains($response['body'], 'valid-sync-token');
            throw new CalendarException($gone ? CalendarException::GONE : match ($status) {
                401 => CalendarException::AUTH,
                404 => CalendarException::MISSING,
                410 => CalendarException::GONE,
                412 => CalendarException::CONFLICT,
                default => CalendarException::FAILED,
            }, $status);
        }

        throw new CalendarException(CalendarException::FAILED);
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, body: string, location?: string}
     */
    private static function send(string $method, string $url, array $headers, ?string $body): array
    {
        if (self::$transport !== null) {
            return (self::$transport)($method, $url, $headers, $body);
        }
        $location = '';
        if (function_exists('curl_init')) {
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 25,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$location): int {
                    if (stripos($line, 'Location:') === 0) {
                        $location = trim(substr($line, 9));
                    }

                    return strlen($line);
                },
            ] + ($body === null ? [] : [CURLOPT_POSTFIELDS => $body]));
            $answer = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

            return ['status' => is_string($answer) ? $status : 0, 'body' => is_string($answer) ? $answer : '', 'location' => $location];
        }
        $context = stream_context_create(['http' => [
            'method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body ?? '',
            'timeout' => 25, 'ignore_errors' => true, 'follow_location' => 0,
        ]]);
        $answer = @file_get_contents($url, false, $context);
        $lines = $answer === false ? [] : $http_response_header;
        foreach ($lines as $line) {
            if (stripos($line, 'Location:') === 0) {
                $location = trim(substr($line, 9));
            }
        }

        return ['status' => preg_match('~^HTTP/\S+ (\d{3})~', $lines[0] ?? '', $m) === 1 ? (int) $m[1] : 0, 'body' => is_string($answer) ? $answer : '', 'location' => $location];
    }
}
