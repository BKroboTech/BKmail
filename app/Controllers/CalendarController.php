<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Clock;
use App\Core\DateFormat;
use App\Core\Logger;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Models\Message;
use App\Services\Calendar;
use App\Services\CalendarStore;
use App\Services\CalendarSync;
use App\Services\GoogleCalendar;
use App\Services\ICalendar;
use App\Services\ICloudCalendar;
use App\Services\CalendarException;
use App\Services\MailStoreException;
use DateTimeImmutable;

/** The calendar screen: month, day list, add, edit, delete and invitations (SPEC §9I). */
final class CalendarController extends MailController
{
    private const FLASH = 'calendar_notice';
    private const SYNC_AFTER = 60;

    /** GET /calendar?month=YYYY-MM&day=YYYY-MM-DD */
    public function index(Request $request): Response
    {
        $email = self::email($request);
        $store = new CalendarStore(App::db());
        $zone = DateFormat::zone();
        $today = (new DateTimeImmutable('@' . Clock::now()))->setTimezone($zone)->format('Y-m-d');

        $month = (string) $request->query('month', '');
        if (preg_match('/^(19|20|21)\d\d-(0[1-9]|1[0-2])$/', $month) !== 1) {
            $month = substr($today, 0, 7);
        }
        $day = (string) $request->query('day', '');
        if (!self::isDate($day) || substr($day, 0, 7) !== $month) {
            $day = substr($today, 0, 7) === $month ? $today : $month . '-01';
        }
        $first = new DateTimeImmutable($month . '-01', $zone);
        $from = $first->modify('-' . ((int) $first->format('N') - 1) . ' days');
        $last = $first->modify('last day of this month');
        $to = $last->modify('+' . (7 - (int) $last->format('N')) . ' days');

        $google = $store->account($email);
        $icloud = $store->icloud($email);
        $google = $google !== null && $google['connected'] ? $google : null;
        $problem = null;
        if ($google !== null || $icloud !== null) {
            $sync = new CalendarSync(App::db());
            $stale = static fn (?array $a): bool => $a !== null && !$a['needs_reconnect'] && $a['last_sync'] < Clock::now() - self::SYNC_AFTER;
            try {
                if ($request->query('refresh') === '1' || $stale($google) || $stale($icloud)) {
                    $sync->run($email);
                }
                $sync->expand($email, $from->format('Y-m-d'), $to->format('Y-m-d'));
            } catch (CalendarException $e) {
                Logger::warning('Calendar sync failed', ['mailbox' => Logger::maskEmail($email), 'kind' => $e->kind]);
                $problem = 'offline';
            }
        }
        $google = $store->account($email);
        $icloud = $store->icloud($email);

        return Response::html(View::render('calendar/index', [
            'title' => t('calendar.title'),
            'tab' => 'calendar',
            'connected' => ($google !== null && $google['connected']) || $icloud !== null,
            'expired' => ($google['needs_reconnect'] ?? false) || ($icloud['needs_reconnect'] ?? false),
            'problem' => $problem,
            'notice' => Session::flash(self::FLASH),
            'month' => $month,
            'day' => $day,
            'today' => $today,
            'todayLong' => DateFormat::long(Clock::now()),
            'from' => $from,
            'to' => $to,
            'days' => $store->days($email, $from->format('Y-m-d'), $to->format('Y-m-d')),
            'canAdd' => self::writable($store, $email) !== [],
        ], 'layouts/app'));
    }

    /** GET /calendar/event?id= (edit or view) or ?day= (new) */
    public function form(Request $request): Response
    {
        $email = self::email($request);
        $store = new CalendarStore(App::db());
        $id = (int) $request->query('id', '0');
        if ($id > 0) {
            $event = $store->event($email, $id);

            return $event === null ? Response::redirect('/calendar') : $this->editor($email, $id, self::values($event), (string) $event['etag']);
        }
        if (self::writable($store, $email) === []) {
            return Response::redirect('/calendar');
        }
        $day = (string) $request->query('day', '');
        $day = self::isDate($day) ? $day : (new DateTimeImmutable('@' . Clock::now()))->setTimezone(DateFormat::zone())->format('Y-m-d');

        return $this->editor($email, 0, [
            'title' => '', 'date' => $day, 'end_date' => $day, 'start' => '09:00', 'end' => '10:00', 'all_day' => false,
            'location' => '', 'description' => '', 'calendar' => (int) array_key_first(self::writable($store, $email)),
        ], '');
    }

    /** POST /calendar/save */
    public function save(Request $request): Response
    {
        $email = self::email($request);
        $store = new CalendarStore(App::db());
        $calendars = self::writable($store, $email);
        $id = (int) $request->input('id', '0');
        $etag = (string) $request->input('etag', '');
        $values = [
            'title' => trim(mb_substr((string) $request->input('title', ''), 0, 500)),
            'date' => (string) $request->input('date', ''),
            'end_date' => (string) $request->input('end_date', ''),
            'start' => (string) $request->input('start', ''),
            'end' => (string) $request->input('end', ''),
            'all_day' => $request->input('all_day') === '1',
            'location' => trim(mb_substr((string) $request->input('location', ''), 0, 500)),
            'description' => mb_strcut(str_replace("\r\n", "\n", (string) $request->input('description', '')), 0, 60000),
            'calendar' => (int) $request->input('calendar', '0'),
        ];
        $values['end_date'] = $values['end_date'] === '' ? $values['date'] : $values['end_date'];
        $event = $id > 0 ? $store->event($email, $id) : null;
        if ($id > 0 && ($event === null || self::readOnly($event) || !isset($calendars[(int) $event['calendar_id']]))) {
            return Response::redirect('/calendar');
        }
        $error = self::invalid($values) ?? (isset($calendars[$values['calendar']]) ? null : 'calendar');
        if ($error !== null) {
            return $this->editor($email, $id, $values, $etag, t('calendar.error.' . $error), 422);
        }

        $sourceId = $event === null ? $values['calendar'] : (int) $event['calendar_id'];
        $source = $calendars[$sourceId];
        if (CalendarStore::isICloud($source['google_id']) !== CalendarStore::isICloud($calendars[$values['calendar']]['google_id'])) {
            return $this->editor($email, $id, $values, $etag, t('calendar.error.calendar'), 422);
        }
        try {
            $google = (new CalendarSync(App::db()))->writer($email, $source['google_id']);
            if ($event === null) {
                $store->apply($email, $sourceId, $google->insert($source['google_id'], self::body($values, null)));
            } else {
                if ($etag !== (string) $event['etag']) {
                    throw new CalendarException(CalendarException::CONFLICT);
                }
                $changes = self::body($values, self::values($event));
                if ($changes !== []) {
                    $item = $google->patch($source['google_id'], (string) $event['event_id'], $changes, $etag);
                    $store->apply($email, $sourceId, $item);
                }
                if ($values['calendar'] !== $sourceId) {
                    $item = $google->move($source['google_id'], (string) $event['event_id'], $calendars[$values['calendar']]['google_id']);
                    $store->remove($email, $sourceId, (string) $event['event_id']);
                    $store->apply($email, $values['calendar'], $item);
                }
            }
        } catch (CalendarException $e) {
            if ($event !== null && $e->kind === CalendarException::CONFLICT) {
                return $this->conflict($email, $event, $values);
            }
            if ($event !== null && $e->kind === CalendarException::MISSING) {
                return $this->gone($email, $event);
            }

            return $this->editor($email, $id, $values, $etag, t($e->kind === CalendarException::AUTH ? 'calendar.reconnect' : 'calendar.error.google'), 502);
        }
        Session::flash(self::FLASH, 'saved');

        return Response::redirect(self::url($values['date']));
    }

    /** GET /calendar/delete?id= — asks first. */
    public function confirmDelete(Request $request): Response
    {
        $email = self::email($request);
        $event = (new CalendarStore(App::db()))->event($email, (int) $request->query('id', '0'));

        return $event === null || self::readOnly($event) ? Response::redirect('/calendar') : $this->deletePage($event, null);
    }

    /** POST /calendar/delete — this one event only. */
    public function delete(Request $request): Response
    {
        $email = self::email($request);
        $store = new CalendarStore(App::db());
        $event = $store->event($email, (int) $request->input('id', '0'));
        $calendar = $event === null ? null : (self::writable($store, $email)[(int) $event['calendar_id']] ?? null);
        if ($event === null || $calendar === null || self::readOnly($event)) {
            return Response::redirect('/calendar');
        }
        $etag = (string) $request->input('etag', '');
        try {
            if ($etag !== (string) $event['etag']) {
                throw new CalendarException(CalendarException::CONFLICT);
            }
            (new CalendarSync(App::db()))->writer($email, $calendar['google_id'])->delete($calendar['google_id'], (string) $event['event_id'], $etag);
        } catch (CalendarException $e) {
            if ($e->kind === CalendarException::CONFLICT) {
                $fresh = $this->reread($email, $event);

                return $fresh === null ? Response::redirect('/calendar') : $this->deletePage($fresh, t('calendar.conflict_delete'), 409);
            }
            if ($e->kind !== CalendarException::MISSING) {
                return $this->deletePage($event, t($e->kind === CalendarException::AUTH ? 'calendar.reconnect' : 'calendar.error.google'), 502);
            }
        }
        $store->remove($email, (int) $event['calendar_id'], (string) $event['event_id']);
        Session::flash(self::FLASH, 'deleted');

        return Response::redirect(self::url(self::values($event)['date']));
    }

    /** POST /calendar/invite — adds the invitation of a message, once. */
    public function invite(Request $request): Response
    {
        $email = self::email($request);
        $store = new CalendarStore(App::db());
        $uid = (int) $request->input('uid', '0');
        $path = (string) $request->input('folder', '');
        $calendar = self::writable($store, $email)[(int) $request->input('calendar', '0')] ?? null;
        $back = '/message?' . http_build_query(['folder' => $path, 'uid' => $uid]);
        $event = null;
        $ics = '';
        try {
            foreach (App::mail()->folders() as $folder) {
                if ($folder->path === $path && $folder->selectable && $uid > 0) {
                    $data = App::mail()->raw($path, $uid);
                    $ics = $data === null ? '' : self::invitationFile(Message::fromRaw($uid, $data['raw'], $data['seen'], $data['flagged'], $data['date']));
                    $event = Calendar::parse($ics);
                }
            }
        } catch (MailStoreException) {
            $event = null;
        }
        if ($calendar === null || $event === null) {
            Session::flash(self::NOTICE_FLASH, 'invite_failed:1');

            return Response::redirect($back);
        }
        $ical = $event['uid'] !== '' ? $event['uid'] : sha1($event['title'] . '|' . $event['start']) . '@bkmail';
        try {
            $client = (new CalendarSync(App::db()))->writer($email, $calendar['google_id']);
            $icloud = $client instanceof ICloudCalendar;
            if ($icloud ? $client->hasUid($calendar['google_id'], $ical) : ($client instanceof GoogleCalendar && $client->events($calendar['google_id'], ['iCalUID' => $ical])['items'] !== [])) {
                Session::flash(self::NOTICE_FLASH, 'invite_exists:1');

                return Response::redirect($back);
            }
            if ($client instanceof ICloudCalendar) {
                $item = $client->add($calendar['google_id'], ICalendar::invitation($ics, $ical));
            } elseif ($client instanceof GoogleCalendar) {
                $item = $client->import($calendar['google_id'], self::inviteBody($event, $ical));
            } else {
                throw new CalendarException(CalendarException::FAILED);
            }
            $store->apply($email, $calendar['id'], $item);
            $store->setWindow($email, $calendar['id'], '');
            Session::flash(self::NOTICE_FLASH, 'invite_added:1');
        } catch (CalendarException $e) {
            Logger::warning('Invitation not added', ['mailbox' => Logger::maskEmail($email), 'kind' => $e->kind]);
            Session::flash(self::NOTICE_FLASH, 'invite_failed:1');
        }

        return Response::redirect($back);
    }

    private static function invitationFile(Message $message): string
    {
        foreach ($message->attachments as $file) {
            if ($file->type === 'text/calendar' || str_ends_with(strtolower($file->name), '.ics')) {
                return $message->part($file->part)?->bytes() ?? '';
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $event
     * @return array<string, mixed>
     */
    private static function inviteBody(array $event, string $ical): array
    {
        $body = ['iCalUID' => $ical, 'summary' => $event['title'], 'location' => $event['location']];
        if ($event['allDay']) {
            $start = gmdate('Y-m-d', $event['start']);
            $end = $event['end'] !== null && $event['end'] > $event['start'] ? gmdate('Y-m-d', $event['end']) : gmdate('Y-m-d', $event['start'] + 86400);
            $body += ['start' => ['date' => $start], 'end' => ['date' => $end]];
        } else {
            $zone = DateFormat::zone($event['zone']);
            $at = static fn (int $ts): array => ['dateTime' => (new DateTimeImmutable('@' . $ts))->setTimezone($zone)->format(DATE_RFC3339), 'timeZone' => $zone->getName()];
            $body += ['start' => $at($event['start']), 'end' => $at($event['end'] ?? $event['start'] + 3600)];
        }
        if ($event['rrule'] !== '') {
            $body['recurrence'] = ['RRULE:' . $event['rrule']];
        }

        return $body;
    }

    /**
     * The Google fields for the form values; with $before only those that changed.
     *
     * @param array<string, mixed> $values
     * @param array<string, mixed>|null $before
     * @return array<string, mixed>
     */
    private static function body(array $values, ?array $before): array
    {
        $body = [];
        foreach (['title' => 'summary', 'location' => 'location', 'description' => 'description'] as $field => $google) {
            if ($before === null || $values[$field] !== $before[$field]) {
                $body[$google] = $values[$field];
            }
        }
        $when = ['date', 'end_date', 'start', 'end', 'all_day'];
        foreach ($when as $field) {
            if ($before !== null && ($field === 'start' || $field === 'end') && $values['all_day'] && $before['all_day']) {
                continue;
            }
            if ($before === null || $values[$field] !== $before[$field]) {
                if ($values['all_day']) {
                    // Google's end date is the day after the last one.
                    $body['start'] = ['date' => $values['date'], 'dateTime' => null];
                    $body['end'] = ['date' => (new DateTimeImmutable($values['end_date']))->modify('+1 day')->format('Y-m-d'), 'dateTime' => null];
                } else {
                    $zone = DateFormat::zone()->getName();
                    $body['start'] = ['date' => null, 'dateTime' => $values['date'] . 'T' . $values['start'] . ':00', 'timeZone' => $zone];
                    $body['end'] = ['date' => null, 'dateTime' => $values['end_date'] . 'T' . $values['end'] . ':00', 'timeZone' => $zone];
                }
                break;
            }
        }
        if ($before === null) {
            $body['start'] = array_filter($body['start'], static fn ($v): bool => $v !== null);
            $body['end'] = array_filter($body['end'], static fn ($v): bool => $v !== null);
        }

        return $body;
    }

    /**
     * Form values of a stored event, in the app's time zone.
     *
     * @param array<string, mixed> $event
     * @return array<string, mixed>
     */
    private static function values(array $event): array
    {
        $allDay = (int) $event['all_day'] === 1;
        $zone = DateFormat::zone();
        if ($allDay) {
            $date = (string) $event['start_date'];
            $end = max($date, (new DateTimeImmutable((string) $event['end_date']))->modify('-1 day')->format('Y-m-d'));
            [$from, $until] = ['09:00', '10:00'];
        } else {
            $start = (new DateTimeImmutable('@' . $event['start_ts']))->setTimezone($zone);
            $stop = (new DateTimeImmutable('@' . $event['end_ts']))->setTimezone($zone);
            [$date, $from, $end, $until] = [$start->format('Y-m-d'), $start->format('H:i'), $stop->format('Y-m-d'), $stop->format('H:i')];
        }

        return [
            'title' => (string) $event['title'], 'date' => $date, 'end_date' => $end, 'start' => $from, 'end' => $until, 'all_day' => $allDay,
            'location' => (string) $event['location'], 'description' => str_replace("\r\n", "\n", (string) $event['description']),
            'calendar' => (int) $event['calendar_id'],
        ];
    }

    /** @param array<string, mixed> $values */
    private static function invalid(array $values): ?string
    {
        if ($values['title'] === '') {
            return 'title';
        }
        if (!self::isDate($values['date']) || !self::isDate($values['end_date']) || $values['end_date'] < $values['date']) {
            return 'date';
        }
        if (!$values['all_day']) {
            $time = '/^([01]\d|2[0-3]):[0-5]\d$/';
            if (preg_match($time, $values['start']) !== 1 || preg_match($time, $values['end']) !== 1
                || $values['end_date'] . $values['end'] < $values['date'] . $values['start']) {
                return 'time';
            }
        }

        return null;
    }

    /** @param array<string, mixed> $event */
    private static function readOnly(array $event): bool
    {
        return (int) $event['recurring'] === 1 || (string) $event['series_id'] !== '';
    }

    /**
     * Reads the event again after a conflict; null when it is gone.
     *
     * @param array<string, mixed> $event
     * @return array<string, mixed>|null
     */
    private function reread(string $email, array $event): ?array
    {
        $store = new CalendarStore(App::db());
        $calendar = $store->calendars($email)[(int) $event['calendar_id']] ?? null;
        if ($calendar !== null) {
            try {
                $store->apply($email, (int) $event['calendar_id'], (new CalendarSync(App::db()))->writer($email, $calendar['google_id'])->get($calendar['google_id'], (string) $event['event_id']));
            } catch (CalendarException $e) {
                if ($e->kind === CalendarException::MISSING) {
                    $store->remove($email, (int) $event['calendar_id'], (string) $event['event_id']);
                }
            }
        }

        return $store->event($email, (int) $event['id']);
    }

    /**
     * Changed at Google meanwhile: nothing is overwritten; the user sees both and chooses.
     *
     * @param array<string, mixed> $event
     * @param array<string, mixed> $values
     */
    private function conflict(string $email, array $event, array $values): Response
    {
        $fresh = $this->reread($email, $event);
        if ($fresh === null) {
            return $this->gone($email, $event);
        }

        return $this->editor($email, (int) $fresh['id'], $values, (string) $fresh['etag'], null, 409, self::values($fresh));
    }

    /** @param array<string, mixed> $event */
    private function gone(string $email, array $event): Response
    {
        (new CalendarStore(App::db()))->remove($email, (int) $event['calendar_id'], (string) $event['event_id']);
        Session::flash(self::FLASH, 'gone');

        return Response::redirect('/calendar');
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed>|null $theirs Google's version after a conflict
     */
    private function editor(string $email, int $id, array $values, string $etag, ?string $error = null, int $status = 200, ?array $theirs = null): Response
    {
        $store = new CalendarStore(App::db());
        $calendars = self::writable($store, $email);
        $event = $id > 0 ? $store->event($email, $id) : null;
        $readOnly = $event !== null && (self::readOnly($event) || !isset($calendars[(int) $event['calendar_id']]));
        if ($readOnly) {
            $calendars = $store->calendars($email);
        } elseif ($event !== null) {
            $icloud = CalendarStore::isICloud($calendars[(int) $event['calendar_id']]['google_id']);
            $calendars = array_filter($calendars, static fn (array $c): bool => CalendarStore::isICloud($c['google_id']) === $icloud);
        }

        return Response::html(View::render('calendar/form', [
            'title' => t($id === 0 ? 'calendar.new' : ($readOnly ? 'calendar.event' : 'calendar.edit')),
            'tab' => 'calendar',
            'id' => $id, 'values' => $values, 'etag' => $etag, 'error' => $error, 'theirs' => $theirs,
            'calendars' => $calendars, 'readOnly' => $readOnly,
            'repeats' => $event !== null && self::readOnly($event),
        ], 'layouts/app'), $status);
    }

    /** @param array<string, mixed> $event */
    private function deletePage(array $event, ?string $error, int $status = 200): Response
    {
        return Response::html(View::render('calendar/delete', [
            'title' => t('calendar.delete'), 'tab' => 'calendar', 'event' => $event, 'values' => self::values($event), 'error' => $error,
        ], 'layouts/app'), $status);
    }

    /** @return array<int, array<string, mixed>> */
    public static function writable(CalendarStore $store, string $email): array
    {
        return array_filter($store->calendars($email), static function (array $c) use ($store, $email): bool {
            $account = CalendarStore::isICloud($c['google_id']) ? $store->icloud($email) : $store->account($email);

            return $c['writable'] && $c['selected'] && $account !== null && ($account['connected'] ?? true);
        });
    }

    private static function url(string $date): string
    {
        return '/calendar?' . http_build_query(['month' => substr($date, 0, 7), 'day' => $date]);
    }

    private static function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $m[1] > '1900' && $m[1] < '2200';
    }

    private static function email(Request $request): string
    {
        return (string) App::auth()->user($request);
    }
}
