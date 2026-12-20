<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Clock;
use App\Core\DateFormat;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Models\UserPrefs;
use App\Services\AuditLog;
use App\Services\Background;
use App\Services\Crypto;
use App\Services\DeviceLabel;
use App\Services\MailStoreException;
use App\Services\PushStore;
use App\Services\SessionManager;

/**
 * Notifications and background access (SPEC §9B). The settings page, the device
 * subscription endpoints used by the page script, and the test notification.
 */
final class NotificationController
{
    private const FLASH = 'notify_notice';

    /** GET /settings/notifications */
    public function index(Request $request): Response
    {
        $email = self::email($request);
        $store = new PushStore(App::db());
        $account = $store->account($email);
        $base = rtrim(App::config()->string('app.url', $request->baseUrl()), '/');
        $devices = array_map(static fn (array $s): array => [
            'id' => $s['id'],
            'name' => $s['label'] !== '' ? $s['label'] : t('notify.device'),
            'when' => DateFormat::long((int) strtotime($s['created'] . ' UTC')),
        ], $store->subscriptions($email));

        return Response::html(View::render('settings/notifications', [
            'title' => t('notify.title'),
            'tab' => 'settings',
            'saved' => null,
            'notice' => Session::flash(self::FLASH),
            'email' => $email,
            'publicKey' => Crypto::b64encode($store->vapid()['public']),
            'account' => $account,
            'devices' => $devices,
            'privacy' => (new UserPrefs(App::db()))->pushPrivacy($email),
            'cronCommand' => 'php ' . \App\Core\Paths::root('cron/check-mail.php'),
            'tickUrl' => $base . '/cron/tick?key=' . $store->cronKey(),
            'lastCheck' => $account !== null && $account['last_check'] !== null ? DateFormat::long((int) strtotime($account['last_check'] . ' UTC')) . ' ' . DateFormat::clock((int) strtotime($account['last_check'] . ' UTC')) : null,
        ], 'layouts/app'));
    }

    /** POST /settings/notifications/background — consent on or off. */
    public function background(Request $request): Response
    {
        $email = self::email($request);
        $store = new PushStore(App::db());
        if ($request->input('enable') === '1') {
            $password = SessionManager::password($request);
            if ($password === null) {
                return Response::redirect('/login');
            }
            try {
                $inbox = 'INBOX';
                foreach (App::mail()->folders() as $folder) {
                    if ($folder->role === 'inbox') {
                        $inbox = $folder->path;
                    }
                }
                $uidnext = App::mail()->status($inbox)['uidnext'];
            } catch (MailStoreException $e) {
                if ($e->kind === MailStoreException::AUTH) {
                    throw $e;
                }

                return $this->back('error');
            }
            $store->enableAccount($email, $password, $uidnext);
            (new AuditLog(App::db()))->record(AuditLog::SETTINGS_CHANGED, $email, $request);

            return $this->back('background_on');
        }
        $store->disableAccount($email);
        (new AuditLog(App::db()))->record(AuditLog::SETTINGS_CHANGED, $email, $request);

        return $this->back('background_off');
    }

    /** POST /settings/notifications/privacy */
    public function privacy(Request $request): Response
    {
        $email = self::email($request);
        (new UserPrefs(App::db()))->saveSending($email, null, $request->input('hide') === '1', ['lang' => App::i18n()->locale(), 'theme' => App::theme()]);

        return $this->back('saved');
    }

    /** POST /push/subscribe — JSON from the page script after the browser granted permission. */
    public function subscribe(Request $request): Response
    {
        $email = self::email($request);
        $data = json_decode((string) $request->input('subscription', ''), true);
        $keys = is_array($data) && is_array($data['keys'] ?? null) ? $data['keys'] : [];
        $ok = is_array($data)
            && is_string($data['endpoint'] ?? null) && is_string($keys['p256dh'] ?? null) && is_string($keys['auth'] ?? null)
            && (new PushStore(App::db()))->addSubscription($email, $data['endpoint'], $keys['p256dh'], $keys['auth'], DeviceLabel::of($request->userAgent()));

        return Response::json(['ok' => $ok], $ok ? 200 : 422);
    }

    /** POST /push/remove — one device. */
    public function remove(Request $request): Response
    {
        (new PushStore(App::db()))->removeSubscription(self::email($request), (int) $request->input('id', '0'));

        return $this->back('device_removed');
    }

    /** POST /push/test */
    public function test(Request $request): Response
    {
        $accepted = (new Background(App::db()))->test(self::email($request));

        return $this->back($accepted > 0 ? 'test_sent' : 'test_failed');
    }

    private function back(string $notice): Response
    {
        Session::flash(self::FLASH, $notice);

        return Response::redirect('/settings/notifications');
    }

    private static function email(Request $request): string
    {
        return (string) App::auth()->user($request);
    }
}
