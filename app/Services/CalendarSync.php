<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\DateFormat;
use App\Core\Logger;
use DateTimeImmutable;

/**
 * Keeps the local copy in step with Google (SPEC §9I). Google's event is the original.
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
            throw new GoogleException(GoogleException::AUTH);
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
            } catch (GoogleException $e) {
                if ($e->kind === GoogleException::AUTH) {
                    $this->store->needsReconnect($email);
                }
                throw $e;
            }
            $this->store->saveToken($email, $token);
            $access = $token['access'];
        }

        return new GoogleCalendar($access);
    }

    /** Changes since the last run of every selected calendar. */
    public function run(string $email, bool $refreshList = false): void
    {
        $google = $this->client($email);
        if ($refreshList || $this->store->calendars($email) === []) {
            $this->store->saveCalendars($email, $google->calendars());
        }
        foreach ($this->store->calendars($email) as $id => $calendar) {
            if ($calendar['selected']) {
                $this->calendar($google, $email, $id, $calendar['google_id'], $calendar['sync_token']);
            }
        }
        $this->store->synced($email);
    }

    private function calendar(GoogleCalendar $google, string $email, int $id, string $googleId, string $token): void
    {
        $query = ['showDeleted' => 'true', 'singleEvents' => 'false'];
        $full = $token === '';
        try {
            $result = $google->events($googleId, $full ? $query : $query + ['syncToken' => $token]);
        } catch (GoogleException $e) {
            if ($e->kind !== GoogleException::GONE) {
                throw $e;
            }
            // The token expired: read everything again; the old copy stays until that is complete.
            $full = true;
            $result = $google->events($googleId, $query);
        }
        if ($result['syncToken'] === '') {
            throw new GoogleException(GoogleException::FAILED);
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
            $google ??= $this->client($email);
            $zone = DateFormat::zone();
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
            } catch (GoogleException $e) {
                Logger::warning('Calendar sync failed', ['mailbox' => Logger::maskEmail($email), 'kind' => $e->kind]);
            }
        }
    }
}
