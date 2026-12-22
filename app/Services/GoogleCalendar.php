<?php

declare(strict_types=1);

namespace App\Services;

use Closure;

/**
 * Minimal Google OAuth and Calendar API v3 client (SPEC §9I). The transport can be
 * replaced, so tests never reach Google.
 */
final class GoogleCalendar implements CalendarClient
{
    public const SCOPES = 'https://www.googleapis.com/auth/calendar.calendarlist.readonly https://www.googleapis.com/auth/calendar.events';
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const API = 'https://www.googleapis.com/calendar/v3';
    private const MAX_PAGES = 40;

    /** @var (Closure(string, string, list<string>, ?string): array{status: int, body: string})|null */
    private static ?Closure $transport = null;

    /** @param (Closure(string, string, list<string>, ?string): array{status: int, body: string})|null $transport */
    public static function setTransport(?Closure $transport): void
    {
        self::$transport = $transport;
    }

    public static function authUrl(string $clientId, string $redirect, string $state): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /**
     * Exchanges a code or a refresh token.
     *
     * @param array<string, string> $fields
     * @return array{access: string, refresh: string, expires: int}
     */
    public static function token(array $fields): array
    {
        $response = self::send('POST', self::TOKEN_URL, ['Content-Type: application/x-www-form-urlencoded'], http_build_query($fields));
        $data = json_decode($response['body'], true);
        if ($response['status'] === 200 && is_array($data) && is_string($data['access_token'] ?? null)) {
            return ['access' => $data['access_token'], 'refresh' => (string) ($data['refresh_token'] ?? ''), 'expires' => (int) ($data['expires_in'] ?? 3600)];
        }
        $error = is_array($data) ? (string) ($data['error'] ?? '') : '';

        throw new CalendarException($error === 'invalid_grant' ? CalendarException::AUTH : CalendarException::FAILED, $response['status']);
    }

    public function __construct(private string $accessToken)
    {
    }

    /** @return list<array<string, mixed>> */
    public function calendars(): array
    {
        return $this->pages('/users/me/calendarList', ['maxResults' => '250'])['items'];
    }

    /**
     * All pages of an event list. A partial answer throws, so it is never applied.
     *
     * @param array<string, string> $query
     * @return array{items: list<array<string, mixed>>, syncToken: string}
     */
    public function events(string $calendarId, array $query): array
    {
        return $this->pages('/calendars/' . rawurlencode($calendarId) . '/events', $query + ['maxResults' => '500']);
    }

    /** @return array<string, mixed> */
    public function get(string $calendarId, string $eventId): array
    {
        return $this->call('GET', $this->eventPath($calendarId, $eventId));
    }

    /**
     * @param array<string, mixed> $event
     * @return array<string, mixed>
     */
    public function insert(string $calendarId, array $event): array
    {
        return $this->call('POST', '/calendars/' . rawurlencode($calendarId) . '/events', $event);
    }

    /**
     * Adds an invitation under its own iCalendar UID.
     *
     * @param array<string, mixed> $event
     * @return array<string, mixed>
     */
    public function import(string $calendarId, array $event): array
    {
        return $this->call('POST', '/calendars/' . rawurlencode($calendarId) . '/events/import', $event);
    }

    /**
     * Changes only the given fields; everything else on the event stays.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    public function patch(string $calendarId, string $eventId, array $changes, string $etag): array
    {
        return $this->call('PATCH', $this->eventPath($calendarId, $eventId), $changes, $etag);
    }

    /** @return array<string, mixed> the event in its new calendar */
    public function move(string $calendarId, string $eventId, string $destination): array
    {
        return $this->call('POST', $this->eventPath($calendarId, $eventId) . '/move?' . http_build_query(['destination' => $destination]));
    }

    public function delete(string $calendarId, string $eventId, string $etag): void
    {
        $this->call('DELETE', $this->eventPath($calendarId, $eventId), null, $etag);
    }

    private function eventPath(string $calendarId, string $eventId): string
    {
        return '/calendars/' . rawurlencode($calendarId) . '/events/' . rawurlencode($eventId);
    }

    /**
     * @param array<string, string> $query
     * @return array{items: list<array<string, mixed>>, syncToken: string}
     */
    private function pages(string $path, array $query): array
    {
        $items = [];
        $page = '';
        for ($i = 0; $i < self::MAX_PAGES; $i++) {
            $data = $this->call('GET', $path . '?' . http_build_query($query + ($page === '' ? [] : ['pageToken' => $page])));
            if (!is_array($data['items'] ?? null)) {
                throw new CalendarException(CalendarException::FAILED);
            }
            foreach ($data['items'] as $item) {
                $items[] = $item;
            }
            $page = (string) ($data['nextPageToken'] ?? '');
            if ($page === '') {
                return ['items' => $items, 'syncToken' => (string) ($data['nextSyncToken'] ?? '')];
            }
        }

        throw new CalendarException(CalendarException::FAILED);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $body = null, string $etag = ''): array
    {
        $headers = ['Authorization: Bearer ' . $this->accessToken, 'Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($etag !== '') {
            $headers[] = 'If-Match: ' . $etag;
        }
        $response = self::send($method, self::API . $path, $headers, $body === null ? null : (string) json_encode($body));
        $status = $response['status'];
        if ($status === 204) {
            return [];
        }
        if ($status >= 200 && $status < 300) {
            $data = json_decode($response['body'], true);
            if (is_array($data)) {
                return $data;
            }
            throw new CalendarException(CalendarException::FAILED, $status);
        }

        throw new CalendarException(match ($status) {
            401 => CalendarException::AUTH,
            404 => CalendarException::MISSING,
            410 => CalendarException::GONE,
            412 => CalendarException::CONFLICT,
            default => CalendarException::FAILED,
        }, $status);
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, body: string}
     */
    private static function send(string $method, string $url, array $headers, ?string $body): array
    {
        if (self::$transport !== null) {
            return (self::$transport)($method, $url, $headers, $body);
        }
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
            ] + ($body === null ? [] : [CURLOPT_POSTFIELDS => $body]));
            $answer = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

            return ['status' => is_string($answer) ? $status : 0, 'body' => is_string($answer) ? $answer : ''];
        }
        $context = stream_context_create(['http' => [
            'method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body ?? '',
            'timeout' => 25, 'ignore_errors' => true, 'follow_location' => 0,
        ]]);
        $answer = @file_get_contents($url, false, $context);
        $first = $http_response_header[0] ?? '';

        return ['status' => preg_match('~^HTTP/\S+ (\d{3})~', $first, $m) === 1 ? (int) $m[1] : 0, 'body' => is_string($answer) ? $answer : ''];
    }
}
