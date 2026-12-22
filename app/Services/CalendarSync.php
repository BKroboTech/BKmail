<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\DateFormat;
use App\Core\Logger;
use DateTimeImmutable;

/**
 * Keeps the local copy in step with Google and iCloud (SPEC §9I). The event there is the original.
 * An answer is applied only after it arrived completely.
 */
final class CalendarSync
{
    private CalendarStore $store;

    public function __construct(Database $db)
    {
        $this->store = new CalendarStore($db);
    }

    /** A client with a valid access token. */
    public function client(string $email): GoogleCalendar
    {
        $account = $this->store->account($email);
        if ($account === null || !$account['connected'] || $account['needs_reconnect']) {
            throw new CalendarException(CalendarException::AUTH);
        }
        $access = $account['expires_at'] > Clock::now() + 60 ? $this->store->secret($email, 'access_token') : null;
        if ($access === null) {
            try {
                $token = GoogleCalendar::token([
                    'client_id' => $account['client_id'],
                    'client_secret' => (string) $this->store->secret($email, 'client_secret'),
                    'refresh_token' => (string) $this->store->secret($email, 'refresh_token'),
                    'grant_type' => 'refresh_token',
                ]);
            } catch (CalendarException $e) {
                if ($e->kind === CalendarException::AUTH) {
                    $this->store->needsReconnect($email);
                }
                throw $e;
            }
            $this->store->saveToken($email, $token);
            $access = $token['access'];
        }

        return new GoogleCalendar($access);
    }

    /** The client that owns this calendar. */
    public function writer(string $email, string $calendarId): CalendarClient
    {
        return CalendarStore::isICloud($calendarId) ? $this->store->icloudClient($email) : $this->client($email);
    }

    /** Changes since the last run of every selected calendar. A failing service does not hold up the other. */
    public function run(string $email, bool $refreshList = false): void
    {
        $failed = null;
        $google = $this->store->account($email);
        if ($google !== null && $google['connected']) {
            try {
                $this->runGoogle($email, $refreshList);
            } catch (CalendarException $e) {
                $failed = $e;
            }
        }
        if ($this->store->icloud($email) !== null) {
            try {
                $this->runICloud($email, $refreshList);
            } catch (CalendarException $e) {
                if ($e->kind === CalendarException::AUTH) {
                    $this->store->icloudNeedsReconnect($email);
                }
                $failed = $e;
            }
        }
        if ($failed !== null) {
            throw $failed;
        }
    }

    private function runGoogle(string $email, bool $refreshList): void
    {
        $google = $this->client($email);
        $mine = fn (): array => array_filter($this->store->calendars($email), static fn (array $c): bool => !CalendarStore::isICloud($c['google_id']));
        if ($refreshList || $mine() === []) {
            $this->store->saveCalendars($email, $google->calendars());
        }
        foreach ($mine() as $id => $calendar) {
            if ($calendar['selected']) {
                $this->calendar($google, $email, $id, $calendar['google_id'], $calendar['sync_token']);
            }
        }
        $this->store->synced($email);
    }

    private function runICloud(string $email, bool $refreshList): void
    {
        $icloud = $this->store->icloudClient($email);
        $mine = fn (): array => array_filter($this->store->calendars($email), static fn (array $c): bool => CalendarStore::isICloud($c['google_id']));
        if ($refreshList || $mine() === []) {
            $this->store->saveCalendars($email, $icloud->calendars());
        }
        foreach ($mine() as $id => $calendar) {
            if ($calendar['selected']) {
                $this->collection($icloud, $email, $id, $calendar['google_id'], $calendar['sync_token']);
            }
        }
        $this->store->icloudSynced($email);
    }

    private function collection(ICloudCalendar $icloud, string $email, int $id, string $url, string $token): void
    {
        $full = $token === '';
        try {
            $result = $icloud->changes($url, $token);
        } catch (CalendarException $e) {
            if ($e->kind !== CalendarException::GONE) {
                throw $e;
            }
            $full = true;
            $result = $icloud->changes($url, '');
        }
        $zone = DateFormat::zone();
        $seen = [];
        foreach ($result['items'] as $object) {
            $eventId = ICloudCalendar::eventId($object['href']);
            $seen[] = $eventId;
            $this->store->saveObject($email, $id, $eventId, $object['href'], $object['etag'], $object['ics']);
            $item = ICalendar::item($object['ics'], $eventId, $object['etag'], $zone);
            if ($item !== null) {
                $this->store->apply($email, $id, $item);
            }
        }
        foreach ($result['deleted'] as $href) {
            $this->store->remove($email, $id, ICloudCalendar::eventId($href));
            $this->store->removeObject($email, $id, ICloudCalendar::eventId($href));
        }
        if ($full && $seen !== []) {
            $this->store->keepOnly($email, $id, $seen);
            foreach ($this->store->objects($email, $id) as $object) {
                if (!in_array($object['event_id'], $seen, true)) {
                    $this->store->removeObject($email, $id, (string) $object['event_id']);
                }
            }
        }
        $this->store->setSyncToken($email, $id, $result['syncToken']);
        if ($result['items'] !== [] || $result['deleted'] !== []) {
            $this->store->setWindow($email, $id, '');
        }
    }

    private function calendar(GoogleCalendar $google, string $email, int $id, string $googleId, string $token): void
    {
        $query = ['showDeleted' => 'true', 'singleEvents' => 'false'];
        $full = $token === '';
        try {
            $result = $google->events($googleId, $full ? $query : $query + ['syncToken' => $token]);
        } catch (CalendarException $e) {
            if ($e->kind !== CalendarException::GONE) {
                throw $e;
            }
            // The token expired: read everything again; the old copy stays until that is complete.
            $full = true;
            $result = $google->events($googleId, $query);
        }
        if ($result['syncToken'] === '') {
            throw new CalendarException(CalendarException::FAILED);
        }
        foreach ($result['items'] as $item) {
            $this->store->apply($email, $id, $item);
        }
        if ($full) {
            $this->store->keepOnly($email, $id, array_map(static fn (array $i): string => (string) ($i['id'] ?? ''), $result['items']));
        }
        $this->store->setSyncToken($email, $id, $result['syncToken']);
        if ($result['items'] !== []) {
            $this->store->setWindow($email, $id, '');
        }
    }

    /** Reads the copies of repeating events for the shown days, when they are not already there. */
    public function expand(string $email, string $from, string $to): void
    {
        $key = $from . '_' . $to;
        $google = null;
        foreach ($this->store->calendars($email) as $id => $calendar) {
            if (!$calendar['selected'] || $calendar['window_key'] === $key || !$this->store->hasSeries($email, $id)) {
                continue;
            }
            $zone = DateFormat::zone();
            if (CalendarStore::isICloud($calendar['google_id'])) {
                $start = new DateTimeImmutable($from, $zone);
                $before = (new DateTimeImmutable($to, $zone))->modify('+1 day');
                $items = [];
                foreach ($this->store->objects($email, $id) as $object) {
                    array_push($items, ...ICalendar::instances((string) $object['ics'], (string) $object['event_id'], (string) $object['etag'], $zone, $start, $before));
                }
                $this->store->replaceInstances($email, $id, $items);
                $this->store->setWindow($email, $id, $key);
                continue;
            }
            if (!$this->store->usable($email, $calendar['google_id'])) {
                continue;
            }
            $google ??= $this->client($email);
            $result = $google->events($calendar['google_id'], [
                'singleEvents' => 'true',
                'timeMin' => (new DateTimeImmutable($from, $zone))->format(DATE_RFC3339),
                'timeMax' => (new DateTimeImmutable($to, $zone))->modify('+1 day')->format(DATE_RFC3339),
            ]);
            $this->store->replaceInstances($email, $id, $result['items']);
            $this->store->setWindow($email, $id, $key);
        }
    }

    /** The background pass: every connected mailbox until $deadline. */
    public function runAll(int $deadline): void
    {
        foreach ($this->store->connected() as $email) {
            if (Clock::now() >= $deadline) {
                return;
            }
            try {
                $this->run($email);
            } catch (CalendarException $e) {
                Logger::warning('Calendar sync failed', ['mailbox' => Logger::maskEmail($email), 'kind' => $e->kind]);
            }
        }
    }
}
