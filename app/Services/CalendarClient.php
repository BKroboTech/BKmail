<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Writing to a calendar server (SPEC §9I). Events are passed and returned in the
 * shape of a Google event resource, whatever the server speaks.
 */
interface CalendarClient
{
    /** @return array<string, mixed> */
    public function get(string $calendarId, string $eventId): array;

    /**
     * @param array<string, mixed> $event
     * @return array<string, mixed>
     */
    public function insert(string $calendarId, array $event): array;

    /**
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    public function patch(string $calendarId, string $eventId, array $changes, string $etag): array;

    /** @return array<string, mixed> */
    public function move(string $calendarId, string $eventId, string $destination): array;

    public function delete(string $calendarId, string $eventId, string $etag): void;
}
