<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Models\Folder;
use App\Models\Message;
use App\Models\OutgoingMessage;
use App\Models\UserPrefs;
use App\Services\Compose;
use App\Services\MailSendException;
use App\Services\MailStoreException;
use App\Services\Sanitizer;
use App\Services\Uploads;

/**
 * New mail, reply, reply all and forward (SPEC §8.4).
 */
final class ComposeController extends MailController
{
    private const CONTACTS = 200;

    /** GET /compose */
    public function show(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $mode = self::mode($request->query('reply'), $request->query('reply_all'), $request->query('forward'));
            $folder = null;
            $original = null;
            if ($mode !== 'new') {
                [$folder, $original] = $this->original((string) $request->query('folder', ''), (int) $request->query('uid', '0'));
                if ($folder === null || $original === null) {
                    $mode = 'new';
                }
            }
            $email = (string) App::auth()->user($request);
            $signature = (new UserPrefs(App::db()))->signature($email);
            $recipients = $original !== null ? Compose::recipients($mode, $original, $email) : ['to' => [], 'cc' => []];
            $form = [
                'to' => Compose::format($recipients['to']),
                'cc' => Compose::format($recipients['cc']),
                'bcc' => '',
                'subject' => $original !== null ? Compose::subject($mode, $original->subject) : '',
                'body_text' => $signature !== '' && $mode !== 'forward' ? "\n\n-- \n" . Sanitizer::toText($signature) : '',
                'body_html' => $signature !== '' && $mode !== 'forward' ? '<p><br></p><p>-- <br>' . $signature . '</p>' : '',
                'quote' => true,
                'forward_parts' => $original !== null && $mode === 'forward' ? array_map(static fn ($a): string => $a->part, $original->attachments) : [],
            ];

            return $this->form($request, $mode, $folder, $original, $form, [], 200);
        });
    }

    /** POST /compose/send — JSON for the page script, redirect otherwise. */
    public function send(Request $request): Response
    {
        $uploads = new Uploads();
        try {
            return $this->guard($request, fn (): Response => $this->sendNow($request, $uploads));
        } finally {
            $uploads->cleanup();
        }
    }

    /** GET /compose/contacts — recent recipients from the Sent folder, for autocomplete. */
    public function contacts(Request $request): Response
    {
        try {
            $sent = $this->byRole('sent');
            $list = $sent !== null ? App::mail()->recipients($sent->path, self::CONTACTS) : [];
        } catch (MailStoreException) {
            $list = [];
        }

        return Response::json(['contacts' => $list]);
    }

    private function sendNow(Request $request, Uploads $uploads): Response
    {
        $mode = in_array($request->input('mode'), Compose::MODES, true) ? (string) $request->input('mode') : 'new';
        $email = (string) App::auth()->user($request);
        $form = [
            'to' => (string) $request->input('to', ''),
            'cc' => (string) $request->input('cc', ''),
            'bcc' => (string) $request->input('bcc', ''),
            'subject' => Compose::cleanSubject((string) $request->input('subject', '')),
            'body_text' => str_replace("\r\n", "\n", (string) $request->input('body_text', '')),
            'body_html' => (string) $request->input('body_html', ''),
            'quote' => $request->input('quote') === '1',
            'forward_parts' => array_values(array_filter($request->inputList('forward_parts'), static fn (string $p): bool => preg_match('/^[0-9]+(\.[0-9]+)*$/', $p) === 1)),
        ];
        [$folder, $original] = $mode !== 'new'
            ? $this->original((string) $request->input('folder', ''), (int) $request->input('uid', '0'))
            : [null, null];
        if ($mode !== 'new' && $original === null) {
            $mode = 'new';
        }

        $errors = [];
        $to = Compose::parse($form['to']);
        $cc = Compose::parse($form['cc']);
        $bcc = Compose::parse($form['bcc']);
        $invalid = [...$to['invalid'], ...$cc['invalid'], ...$bcc['invalid']];
        $count = count($to['valid']) + count($cc['valid']) + count($bcc['valid']);
        if ($invalid !== []) {
            $errors[] = t('compose.error.invalid', ['list' => implode(', ', array_slice($invalid, 0, 5))]);
        } elseif ($count === 0) {
            $errors[] = t('compose.error.no_recipient');
        } elseif ($count > Compose::MAX_RECIPIENTS) {
            $errors[] = t('compose.error.too_many', ['count' => Compose::MAX_RECIPIENTS]);
        }
        $stored = $uploads->store($request->files('files'));
        if ($stored['error'] !== null) {
            $errors[] = t('compose.error.upload_' . $stored['error'], ['size' => format_bytes(Uploads::limit())]);
        }
        if ($errors !== []) {
            return $this->failed($request, $mode, $folder, $original, $form, $errors);
        }

        if (trim(strip_tags($form['body_html'])) !== '' || str_contains($form['body_html'], '<')) {
            $html = Sanitizer::compose($form['body_html']);
            $text = Sanitizer::toText($html);
        } else {
            $text = rtrim($form['body_text']);
            $html = nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), false);
        }
        $attachments = $stored['files'];
        $thread = ['inReplyTo' => null, 'references' => []];
        if ($original !== null) {
            if ($form['quote']) {
                $quote = Compose::quote($mode, $original);
                $html .= '<br>' . $quote['html'];
                $text .= "\n\n" . $quote['text'];
            }
            if ($mode === 'forward') {
                foreach ($original->attachments as $file) {
                    if (in_array($file->part, $form['forward_parts'], true)) {
                        $attachments[] = ['name' => $file->name, 'type' => $file->type, 'bytes' => $original->part($file->part)?->bytes() ?? ''];
                    }
                }
            } else {
                $thread = Compose::thread($original);
            }
        }
        $subject = $form['subject'] !== '' ? $form['subject'] : '';
        $outgoing = new OutgoingMessage($email, $to['valid'], $cc['valid'], $bcc['valid'], $subject,
            '<div>' . $html . '</div>', $text, $attachments, $thread['inReplyTo'], $thread['references']);

        try {
            $raw = App::mailSender()->send($outgoing);
        } catch (MailSendException $e) {
            return $this->failed($request, $mode, $folder, $original, $form, [t('compose.error.send_' . $e->kind)]);
        }

        $notice = 'sent';
        $sent = $this->byRole('sent');
        try {
            if ($sent === null) {
                $notice = 'sent_nocopy';
            } else {
                App::mail()->append($sent->path, $raw, true);
            }
            if ($original !== null && $folder !== null && $mode !== 'forward') {
                App::mail()->setFlag($folder->path, [$original->uid], 'answered', true);
            }
        } catch (MailStoreException $e) {
            if ($e->kind === MailStoreException::AUTH) {
                throw $e;
            }
            $notice = 'sent_nocopy';
        }

        $back = $original !== null && $folder !== null ? MessageController::url($folder, $original->uid) : '/';
        Session::flash(self::NOTICE_FLASH, $notice . ':1');
        if ($request->wantsJson()) {
            return Response::json(['ok' => true, 'redirect' => $back]);
        }

        return Response::redirect($back);
    }

    /**
     * @param array<string, mixed> $form
     * @param list<string> $errors
     */
    private function failed(Request $request, string $mode, ?Folder $folder, ?Message $original, array $form, array $errors): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['ok' => false, 'errors' => $errors], 422);
        }

        return $this->form($request, $mode, $folder, $original, $form, $errors, 422);
    }

    /**
     * @param array<string, mixed> $form
     * @param list<string> $errors
     */
    private function form(Request $request, string $mode, ?Folder $folder, ?Message $original, array $form, array $errors, int $status): Response
    {
        $quote = $original !== null && $mode !== 'new' ? Compose::quote($mode, $original)['text'] : '';

        return Response::html(View::render('compose/index', [
            'title' => t('compose.title.' . $mode),
            'tab' => 'compose',
            'reader' => true,
            'mode' => $mode,
            'folder' => $folder,
            'original' => $original,
            'from' => (string) App::auth()->user($request),
            'form' => $form,
            'quoteText' => mb_substr($quote, 0, 4000),
            'errors' => $errors,
            'limit' => Uploads::limit(),
            'closeUrl' => $original !== null && $folder !== null ? MessageController::url($folder, $original->uid) : '/',
        ], 'layouts/app'), $status);
    }

    /** @return array{0: ?Folder, 1: ?Message} */
    private function original(string $path, int $uid): array
    {
        $folder = $this->folder($path);
        if ($folder === null || $uid <= 0) {
            return [null, null];
        }
        $data = App::mail()->raw($folder->path, $uid);
        if ($data === null) {
            return [$folder, null];
        }

        return [$folder, Message::fromRaw($uid, $data['raw'], $data['seen'], $data['flagged'], $data['date'])];
    }

    private static function mode(?string $reply, ?string $replyAll, ?string $forward): string
    {
        return match (true) {
            $replyAll === '1' => 'reply_all',
            $reply === '1' => 'reply',
            $forward === '1' => 'forward',
            default => 'new',
        };
    }
}
