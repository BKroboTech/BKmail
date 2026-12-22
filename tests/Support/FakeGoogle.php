<?php

declare(strict_types=1);

namespace Tests\Support;

/** In-memory stand-in for the Google token and Calendar endpoints. */
final class FakeGoogle
{
    /** @var array<string, array<string, mixed>> events of the calendar "test" by id */
    public array $events = [];
    /** @var list<array{method: string, url: string, headers: list<string>, body: string}> */
    public array $requests = [];
    /** @var array<string, array{int, string}> forced answers: part of "METHOD url" → [status, body] */
    public array $fail = [];
    private int $version = 0;

    /**
     * @param list<string> $headers
     * @return array{status: int, body: string}
     */
    public function __invoke(string $method, string $url, array $headers, ?string $body): array
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => (string) $body];
        foreach ($this->fail as $needle => [$status, $answer]) {
            if (str_contains($method . ' ' . $url, $needle)) {
                return ['status' => $status, 'body' => $answer];
            }
        }
        if (str_contains($url, 'oauth2.googleapis.com/token')) {
            return self::json(['access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'expires_in' => 3600]);
        }
        if (str_contains($url, '/users/me/calendarList')) {
            return self::json(['items' => [['id' => 'test', 'summary' => 'BKmail Test', 'accessRole' => 'owner', 'primary' => true, 'backgroundColor' => '#16a765']]]);
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $data = json_decode((string) $body, true);
        if (str_ends_with($path, '/events') && $method === 'GET') {
            $items = array_values($this->events);
            if (isset($query['iCalUID'])) {
                $items = array_values(array_filter($items, static fn (array $e): bool => ($e['iCalUID'] ?? '') === $query['iCalUID']));
            }

            return self::json(['items' => $items, 'nextSyncToken' => 'sync-' . $this->version]);
        }
        if ($method === 'POST' && (str_ends_with($path, '/events') || str_ends_with($path, '/events/import'))) {
            return self::json($this->put('new' . (count($this->events) + 1), (array) $data));
        }
        $id = rawurldecode(basename($path));
        if (!isset($this->events[$id])) {
            return ['status' => 404, 'body' => '{}'];
        }
        if ($method !== 'GET') {
            foreach ($headers as $header) {
                if (str_starts_with($header, 'If-Match: ') && substr($header, 10) !== $this->events[$id]['etag']) {
                    return ['status' => 412, 'body' => '{}'];
                }
            }
        }
        if ($method === 'DELETE') {
            unset($this->events[$id]);

            return ['status' => 204, 'body' => ''];
        }

        return self::json($method === 'PATCH' ? $this->put($id, (array) $data) : $this->events[$id]);
    }

    /**
     * Creates or patches an event, as Google would.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public function put(string $id, array $fields): array
    {
        $this->version++;

        return $this->events[$id] = array_merge($this->events[$id] ?? ['id' => $id, 'status' => 'confirmed'], $fields, ['etag' => '"' . $this->version . '"']);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{status: int, body: string}
     */
    private static function json(array $data): array
    {
        return ['status' => 200, 'body' => (string) json_encode($data)];
    }
}
