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
use App\Services\MailStoreException;
use App\Services\Outbox;

/**
 * The outbox: mail that waits before it leaves so it can be taken back (SPEC §9B).
 */
final class OutboxController extends MailController
{
    private const FLASH = 'outbox_notice';

    /** GET /outbox */
    public function index(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $email = (string) App::auth()->user($request);
            self::sendDue($email);
            $now = Clock::now();
            $items = array_map(static fn (array $i): array => $i + [
                'left' => max(0, $i['send_at'] - $now),
                'when' => DateFormat::clock($i['send_at']),
            ], (new Outbox(App::db()))->items($email));

            return Response::html(View::render('outbox/index', [
                'title' => t('outbox.title'),
                'tab' => 'folders',
                'items' => $items,
                'notice' => Session::flash(self::FLASH),
            ], 'layouts/app'));
        });
    }

    /** POST /outbox/recall — the mail becomes a draft again. */
    public function recall(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $email = (string) App::auth()->user($request);
            $uid = (new Outbox(App::db()))->recall($email, (string) $request->input('token'), App::mail());
            if ($uid === null) {
                Session::flash(self::FLASH, 'gone');

                return Response::redirect('/outbox');
            }

            return Response::redirect(ComposeController::draftUrl($uid));
        });
    }

    /** POST /outbox/send — leaves now instead of at the planned time. */
    public function send(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $email = (string) App::auth()->user($request);
            $sent = (new Outbox(App::db()))->sendDue($email, App::mail(), App::mailSender(), true, (string) $request->input('token'));
            Session::flash(self::FLASH, $sent > 0 ? 'sent' : 'failed');

            return Response::redirect('/outbox');
        });
    }

    /** Sends what is due and runs the rules on new inbox mail for the signed-in user; a failure never breaks the page. */
    public static function sendDue(string $email): void
    {
        try {
            (new \App\Services\RuleRunner(App::db()))->runNew($email, App::mail());
            (new \App\Services\Snooze(App::db()))->wake($email, App::mail());
            $outbox = new Outbox(App::db());
            if ($outbox->pending($email) > 0) {
                $outbox->sendDue($email, App::mail(), App::mailSender());
            }
        } catch (MailStoreException $e) {
            if ($e->kind === MailStoreException::AUTH) {
                throw $e;
            }
            Logger::warning('Outbox check failed', ['kind' => $e->kind]);
        }
    }
}
