<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Services\AutoReply;
use App\Services\PushStore;

/** Out-of-office reply settings (SPEC §9E). The reply itself goes out from the background job. */
final class AutoReplyController
{
    private const FLASH = 'autoreply_notice';

    /** GET /settings/autoreply */
    public function index(Request $request): Response
    {
        $email = self::email($request);

        return $this->render(t('autoreply.title'), (new AutoReply(App::db()))->settings($email), null, 200, $email);
    }

    /** POST /settings/autoreply */
    public function save(Request $request): Response
    {
        $email = self::email($request);
        $enabled = $request->input('enabled') === '1';
        $starts = trim((string) $request->input('starts_on', ''));
        $ends = trim((string) $request->input('ends_on', ''));
        $subject = trim(mb_substr(preg_replace('/[\r\n]+/', ' ', (string) $request->input('subject', '')) ?? '', 0, AutoReply::MAX_SUBJECT));
        $body = trim(str_replace("\r\n", "\n", mb_substr((string) $request->input('body', ''), 0, AutoReply::MAX_BODY)));
        $settings = ['enabled' => $enabled, 'starts_on' => $starts, 'ends_on' => $ends, 'subject' => $subject, 'body' => $body];
        $error = match (true) {
            ($starts !== '' && !AutoReply::validDay($starts)) || ($ends !== '' && !AutoReply::validDay($ends)) => 'autoreply.error.date',
            $starts !== '' && $ends !== '' && $ends < $starts => 'autoreply.error.range',
            $enabled && $body === '' => 'autoreply.error.body',
            default => null,
        };
        if ($error !== null) {
            return $this->render(t('autoreply.title'), $settings, t($error), 422, $email);
        }
        (new AutoReply(App::db()))->save($email, $enabled, $starts, $ends, $subject, $body);
        Session::flash(self::FLASH, 'saved');

        return Response::redirect('/settings/autoreply');
    }

    /** @param array{enabled: bool, starts_on: string, ends_on: string, subject: string, body: string} $settings */
    private function render(string $title, array $settings, ?string $error, int $status, string $email): Response
    {
        $account = (new PushStore(App::db()))->account($email);

        return Response::html(View::render('settings/autoreply', $settings + [
            'title' => $title, 'tab' => 'settings', 'saved' => null, 'error' => $error,
            'notice' => Session::flash(self::FLASH),
            'background' => $account !== null && $account['enabled'],
            'maxSubject' => AutoReply::MAX_SUBJECT, 'maxBody' => AutoReply::MAX_BODY,
        ], 'layouts/app'), $status);
    }

    private static function email(Request $request): string
    {
        return (string) App::auth()->user($request);
    }
}
