<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Clock;
use App\Core\DateFormat;
use App\Core\Kernel;
use App\Core\Version;
use App\Core\View;
use App\Http\Cookies;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Models\UserPrefs;
use App\Services\AuditLog;
use App\Services\DeviceLabel;
use App\Services\Sanitizer;

/**
 * Settings screen and its sub-pages (SPEC §8.6). Every form works without JavaScript.
 */
final class SettingsController
{
    private const FLASH = 'settings_saved';

    public function index(Request $request): Response
    {
        $email = self::email($request);
        $prefs = $this->prefs();
        $devices = App::auth()->devices($email);
        $used = max([0, ...array_column($devices, 'used')]);
        $signature = Sanitizer::toText($prefs->signature($email));

        return $this->page('index', t('settings.title'), [
            'email' => $email,
            'theme' => App::theme(),
            'pageSize' => $prefs->pageSize($email),
            'timeout' => intdiv($prefs->sessionState($email)['timeout'], 60),
            'undoDelay' => $prefs->undoDelay($email),
            'rules' => (new \App\Services\RuleStore(App::db()))->count($email),
            'labelCount' => count((new \App\Services\LabelStore(App::db()))->all($email)),
            'contactCount' => count((new \App\Services\ContactStore(App::db()))->all($email)),
            'autoReply' => (new \App\Services\AutoReply(App::db()))->active($email),
            'templates' => count((new \App\Services\TemplateStore(App::db()))->all($email)),
            'signature' => trim((string) preg_replace('/\s+/u', ' ', $signature)),
            'senders' => count($prefs->imageSenders($email)),
            'devices' => count($devices),
            'lastUsed' => $used > 0 ? DateFormat::listTime($used, Clock::now()) : null,
            'version' => Version::current(),
        ]);
    }

    /** POST /settings/mailbox — page size and idle timeout. */
    public function mailbox(Request $request): Response
    {
        $email = self::email($request);
        $prefs = $this->prefs();
        // Each segmented control posts only its own value; the other one keeps what is saved.
        $size = (int) $request->input('page_size', (string) $prefs->pageSize($email));
        $minutes = (int) $request->input('timeout', (string) intdiv($prefs->sessionState($email)['timeout'], 60));
        if ($request->input('undo_delay') !== null) {
            if ($prefs->saveSending($email, (int) $request->input('undo_delay'), null, self::defaults())) {
                $this->changed($request, $email);
            }

            return Response::redirect('/settings');
        }
        if ($prefs->saveMailbox($email, $size, $minutes, self::defaults())) {
            $this->changed($request, $email);
        }

        return Response::redirect('/settings');
    }

    public function signature(Request $request): Response
    {
        return $this->page('signature', t('settings.signature'), [
            'signature' => Sanitizer::toText($this->prefs()->signature(self::email($request))),
        ]);
    }

    /** POST /settings/signature — plain text, stored as HTML (SPEC §8.4). */
    public function saveSignature(Request $request): Response
    {
        $email = self::email($request);
        $this->prefs()->saveSignature($email, (string) $request->input('signature', ''), self::defaults());
        $this->changed($request, $email);

        return Response::redirect('/settings/signature');
    }

    public function images(Request $request): Response
    {
        return $this->page('images', t('settings.images'), [
            'senders' => $this->prefs()->imageSenders(self::email($request)),
        ]);
    }

    public function removeImageSender(Request $request): Response
    {
        $email = self::email($request);
        if ($this->prefs()->disallowImagesFrom($email, (string) $request->input('sender', ''))) {
            $this->changed($request, $email);
        }

        return Response::redirect('/settings/images');
    }

    public function security(Request $request): Response
    {
        $email = self::email($request);
        $now = Clock::now();
        $when = static fn (int $time): string => DateFormat::long($time) . ' ' . DateFormat::clock($time);
        $devices = array_map(static fn (array $d): array => [
            'id' => $d['id'],
            'name' => $d['name'] ?? DeviceLabel::of($d['label']),
            'browser' => DeviceLabel::of($d['label']),
            'custom' => $d['name'] ?? '',
            'when' => $d['used'] > 0 ? $when($d['used']) : '',
            'added' => $d['added'] > 0 ? $when($d['added']) : '',
            'until' => $d['expires'] > 0 ? $when($d['expires']) : '',
            'current' => $d['current'],
        ], App::auth()->devices($email));
        $events = array_map(static function (array $row) use ($when, $now): array {
            $time = is_string($row['created_at']) ? (int) strtotime($row['created_at'] . ' UTC') : $now;

            return [
                'event' => (string) $row['event'],
                'ok' => in_array($row['event'], [AuditLog::LOGIN_OK, AuditLog::LOGIN_REMEMBERED, AuditLog::DEVICE_ADDED], true),
                'device' => DeviceLabel::of(is_string($row['user_agent']) ? $row['user_agent'] : null),
                'ip' => (string) $row['ip'],
                'when' => $when($time),
            ];
        }, (new AuditLog(App::db()))->recent($email, 10, AuditLog::SIGN_INS));

        return $this->page('security', t('settings.security'), ['devices' => $devices, 'events' => $events]);
    }

    public function removeDevice(Request $request): Response
    {
        if (App::auth()->removeDevice($request, self::email($request), (int) $request->input('id', '0'))) {
            Session::flash(self::FLASH, 'device');
        }

        return Response::redirect('/settings/security');
    }

    public function renameDevice(Request $request): Response
    {
        if (App::auth()->renameDevice(self::email($request), (int) $request->input('id', '0'), (string) $request->input('name', ''))) {
            Session::flash(self::FLASH, 'device_renamed');
        }

        return Response::redirect('/settings/security');
    }

    public function closeSessions(Request $request): Response
    {
        if ($request->input('confirm') !== '1') {
            return Response::redirect('/settings/security');
        }
        App::auth()->closeAllSessions($request, self::email($request));

        return Response::redirect('/login');
    }

    public function about(Request $request): Response
    {
        return $this->page('about', t('settings.about'), ['version' => Version::current()]);
    }

    /** POST /theme — open to guests too (the sign-in page has a theme button). */
    public function theme(Request $request): Response
    {
        $theme = (string) $request->input('theme');
        $back = (string) $request->input('back', '/');
        if (in_array($theme, UserPrefs::THEMES, true)) {
            Cookies::set(Kernel::THEME_COOKIE, $theme, time() + 365 * 86400, $request->isHttps());
            $email = App::auth()->user($request);
            if ($email !== null) {
                $this->prefs()->save($email, ['theme' => $theme], [
                    'lang' => App::i18n()->locale(),
                    'theme' => 'auto',
                ]);
                (new AuditLog(App::db()))->record(AuditLog::SETTINGS_CHANGED, $email, $request);
            }
        }

        return Response::redirect($back);
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, string $title, array $data): Response
    {
        return Response::html(View::render('settings/' . $view, $data + [
            'title' => $title,
            'tab' => 'settings',
            'saved' => Session::flash(self::FLASH),
        ], 'layouts/app'));
    }

    private function changed(Request $request, string $email): void
    {
        (new AuditLog(App::db()))->record(AuditLog::SETTINGS_CHANGED, $email, $request);
        Session::flash(self::FLASH, 'saved');
    }

    private function prefs(): UserPrefs
    {
        return new UserPrefs(App::db());
    }

    private static function email(Request $request): string
    {
        return (string) App::auth()->user($request);
    }

    /** @return array{lang: string, theme: string} */
    private static function defaults(): array
    {
        return ['lang' => App::i18n()->locale(), 'theme' => App::theme()];
    }
}
