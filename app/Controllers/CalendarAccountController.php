<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Logger;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Services\CalendarStore;
use App\Services\CalendarSync;
use App\Services\GoogleCalendar;
use App\Services\ICloudCalendar;
use App\Services\CalendarException;

/** Settings → Calendar accounts: the Google and iCloud connections of one mailbox (SPEC §9I). */
final class CalendarAccountController
{
    public const CALLBACK = '/calendar/google/callback';
    private const FLASH = 'calendar_account_notice';
    private const STATE = 'google_state';

    /** GET /settings/calendar */
    public function index(Request $request): Response
    {
        return $this->page($request, null);
    }

    /** POST /settings/calendar/client — the installation's own Google Cloud client. */
    public function client(Request $request): Response
    {
        $email = self::email($request);
        $store = new CalendarStore(App::db());
        $clientId = trim((string) $request->input('client_id', ''));
        $secret = trim((string) $request->input('client_secret', ''));
        $account = $store->account($email);
        if ($secret === '' && $account !== null && $account['client_id'] === $clientId) {
            return Response::redirect('/settings/calendar');
        }
        if (preg_match('/^[A-Za-z0-9_.\-]{10,250}$/', $clientId) !== 1 || preg_match('/^[\x21-\x7E]{8,250}$/', $secret) !== 1) {
            return $this->page($request, t('calendar.account.invalid'), 422);
        }
        if ($account !== null && $account['client_id'] !== $clientId) {
            $store->disconnect($email); // the old grant belongs to the other client
        }
        $store->saveClient($email, $clientId, $secret);
        Session::flash(self::FLASH, 'saved');

        return Response::redirect('/settings/calendar');
    }

    /** GET /settings/calendar/connect — a link, because the page's form-action allows only this site. */
    public function connect(Request $request): Response
    {
        $email = self::email($request);
        $account = (new CalendarStore(App::db()))->account($email);
        if ($account === null) {
            return Response::redirect('/settings/calendar');
        }
        $state = bin2hex(random_bytes(16));
        Session::flash(self::STATE, $state . '|' . $email);

        return new Response('', 303, ['Location' => GoogleCalendar::authUrl($account['client_id'], self::redirectUri($request), $state)]);
    }

    /**
     * GET /calendar/google/callback — Google sends the browser here from another site, so the
     * SameSite=Strict session cookie is absent. The kernel answers before any session starts;
     * this page moves on within the site, where the cookie is sent again.
     */
    public static function bounce(Request $request): Response
    {
        $query = array_filter(['code' => $request->query('code'), 'state' => $request->query('state'), 'error' => $request->query('error')], 'is_string');
        $next = '/calendar/google/finish?' . http_build_query($query);

        return Response::html('<!doctype html><html><head><meta charset="utf-8"><meta name="referrer" content="no-referrer">'
            . '<meta http-equiv="refresh" content="0;url=' . e($next) . '"><title>' . e(t('app.name')) . '</title></head>'
            . '<body><a href="' . e($next) . '">' . e(t('calendar.account.continue')) . '</a></body></html>');
    }

    /** GET /calendar/google/finish */
    public function finish(Request $request): Response
    {
        $email = self::email($request);
        $store = new CalendarStore(App::db());
        $expected = explode('|', (string) Session::flash(self::STATE), 2);
        $account = $store->account($email);
        $code = (string) $request->query('code', '');
        if ($account === null || $code === '' || count($expected) !== 2 || $expected[1] !== $email
            || !hash_equals($expected[0], (string) $request->query('state', ''))) {
            Session::flash(self::FLASH, 'failed');

            return Response::redirect('/settings/calendar');
        }
        try {
            $token = GoogleCalendar::token([
                'code' => $code,
                'client_id' => $account['client_id'],
                'client_secret' => (string) $store->secret($email, 'client_secret'),
                'redirect_uri' => self::redirectUri($request),
                'grant_type' => 'authorization_code',
            ]);
            if ($token['refresh'] === '') {
                throw new CalendarException(CalendarException::FAILED);
            }
            $store->saveToken($email, $token);
            (new CalendarSync(App::db()))->run($email, true);
            Session::flash(self::FLASH, 'connected');
        } catch (CalendarException $e) {
            Logger::warning('Google connection failed', ['mailbox' => Logger::maskEmail($email), 'kind' => $e->kind]);
            Session::flash(self::FLASH, 'failed');
        }

        return Response::redirect('/settings/calendar');
    }

    /** POST /settings/calendar/icloud — Apple Account e-mail and an app-specific password. */
    public function icloud(Request $request): Response
    {
        $email = self::email($request);
        $store = new CalendarStore(App::db());
        $appleId = trim((string) $request->input('apple_id', ''));
        $password = strtolower(trim((string) $request->input('app_password', '')));
        // Only the app-specific form is taken, so the Apple password itself is never stored.
        if (filter_var($appleId, FILTER_VALIDATE_EMAIL) === false || preg_match('/^[a-z]{4}-[a-z]{4}-[a-z]{4}-[a-z]{4}$/', $password) !== 1) {
            return $this->page($request, t('calendar.icloud.invalid'), 422);
        }
        try {
            $list = (new ICloudCalendar($appleId, $password, $store, $email))->calendars();
        } catch (CalendarException $e) {
            Logger::warning('iCloud connection failed', ['mailbox' => Logger::maskEmail($email), 'kind' => $e->kind]);

            return $this->page($request, t($e->kind === CalendarException::AUTH ? 'calendar.icloud.refused' : 'calendar.icloud.failed'), 422);
        }
        $previous = $store->icloud($email);
        if ($previous !== null && $previous['apple_id'] !== $appleId) {
            $store->disconnectICloud($email);
        }
        $store->saveICloud($email, $appleId, $password);
        $store->saveCalendars($email, $list);
        try {
            (new CalendarSync(App::db()))->run($email);
            Session::flash(self::FLASH, 'icloud_connected');
        } catch (CalendarException) {
            Session::flash(self::FLASH, 'sync_failed');
        }

        return Response::redirect('/settings/calendar');
    }

    /** POST /settings/calendar/icloud/disconnect */
    public function icloudDisconnect(Request $request): Response
    {
        (new CalendarStore(App::db()))->disconnectICloud(self::email($request));
        Session::flash(self::FLASH, 'disconnected');

        return Response::redirect('/settings/calendar');
    }

    /** POST /settings/calendar/calendars — which calendars are shown. */
    public function calendars(Request $request): Response
    {
        $email = self::email($request);
        (new CalendarStore(App::db()))->select($email, array_map('intval', $request->inputList('calendars')));

        return $this->sync($request);
    }

    /** POST /settings/calendar/sync — "sync now", also reads the calendar list again. */
    public function sync(Request $request): Response
    {
        try {
            (new CalendarSync(App::db()))->run(self::email($request), true);
            Session::flash(self::FLASH, 'synced');
        } catch (CalendarException) {
            Session::flash(self::FLASH, 'sync_failed');
        }

        return Response::redirect('/settings/calendar');
    }

    /** POST /settings/calendar/disconnect — removes the copy here, nothing at Google. */
    public function disconnect(Request $request): Response
    {
        (new CalendarStore(App::db()))->disconnect(self::email($request));
        Session::flash(self::FLASH, 'disconnected');

        return Response::redirect('/settings/calendar');
    }

    private function page(Request $request, ?string $error, int $status = 200): Response
    {
        $email = self::email($request);
        $store = new CalendarStore(App::db());

        return Response::html(View::render('settings/calendar', [
            'title' => t('calendar.accounts'), 'tab' => 'settings', 'saved' => null,
            'account' => $store->account($email),
            'icloud' => $store->icloud($email),
            'calendars' => $store->calendars($email),
            'redirectUri' => self::redirectUri($request),
            'notice' => Session::flash(self::FLASH),
            'error' => $error,
        ], 'layouts/app'), $status);
    }

    private static function redirectUri(Request $request): string
    {
        return $request->baseUrl() . self::CALLBACK;
    }

    private static function email(Request $request): string
    {
        return (string) App::auth()->user($request);
    }
}
