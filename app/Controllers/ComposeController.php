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
use App\Models\Folder;
use App\Models\Message;
use App\Models\OutgoingMessage;
use App\Models\UserPrefs;
use App\Services\Compose;
use App\Services\Draft;
use App\Services\MailHeader;
use App\Services\MailSendException;
use App\Services\MailStoreException;
use App\Services\Outbox;
use App\Services\Sanitizer;
use App\Services\Uploads;

/**
 * New mail, reply, reply all, forward and drafts (SPEC §8.4).
 */
final class ComposeController extends MailController
{
    private const CONTACTS = 200;
    private const SCHEDULE_MIN = 60;
    private const SCHEDULE_MAX = 2_592_000; // 30 days

    /** GET /compose */
    public function show(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            if ($request->query('draft') !== null) {
                return $this->openDraft($request);
            }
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
                'draft_key' => '',
                'draft_uid' => 0,
                'kept' => [],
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

    /** POST /compose/draft — autosave (JSON) and the "Save draft" button without JavaScript. */
    public function saveDraft(Request $request): Response
    {
        $uploads = new Uploads();
        try {
            return $this->guard($request, fn (): Response => $this->saveDraftNow($request, $uploads));
        } finally {
            $uploads->cleanup();
        }
    }

    /** POST /compose/discard — deletes the draft for good. */
    public function discard(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $drafts = $this->byRole('drafts');
            if ($drafts !== null) {
                App::mail()->expunge($drafts->path, $this->draftVersions($request, $drafts));
            }
            Session::flash(self::NOTICE_FLASH, 'draft_deleted:1');

            return $request->wantsJson() ? Response::json(['ok' => true, 'redirect' => '/']) : Response::redirect('/');
        });
    }

    /** GET /compose/contacts — recent recipients from the Sent folder, for autocomplete. */
    public function contacts(Request $request): Response
    {
        try {
            $sent = $this->byRole('sent');
            $list = $sent !== null ? App::mail()->recipients($sent->path, self::CONTACTS) : [];
            $known = (new \App\Services\ContactStore(App::db()))->suggestions((string) App::auth()->user($request));
            $seen = [];
            $merged = [];
            foreach ([...$known, ...$list] as $entry) {
                $key = strtolower($entry['email']);
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $merged[] = $entry;
                }
            }
            $list = $merged;
        } catch (MailStoreException) {
            $list = [];
        }

        return Response::json(['contacts' => $list]);
    }

    private function openDraft(Request $request): Response
    {
        $drafts = $this->byRole('drafts');
        [$folder, $draft] = $drafts !== null
            ? $this->original($drafts->path, (int) $request->query('draft', '0'))
            : [null, null];
        if ($drafts === null || $draft === null) {
            Session::flash(self::NOTICE_FLASH, 'draft_missing:1');

            return Response::redirect('/');
        }
        $state = Draft::state($draft);
        $mode = $state['mode'] ?? 'new';
        $folder = null;
        $original = null;
        if ($state !== null && $mode !== 'new') {
            [$folder, $original] = $this->original($state['folder'], $state['uid']);
            if ($folder === null || $original === null) {
                $mode = 'new';
            }
        }
        $html = $draft->html !== null ? Sanitizer::compose($draft->html) : '';
        $bcc = MailHeader::addresses($draft->root->headers['bcc'] ?? '');
        $form = [
            'to' => $state['to'] ?? Compose::format($draft->to),
            'cc' => $state['cc'] ?? Compose::format($draft->cc),
            'bcc' => $state['bcc'] ?? Compose::format($bcc),
            'subject' => $draft->subject,
            'body_text' => $draft->text ?? ($html !== '' ? Sanitizer::toText($html) : ''),
            'body_html' => $html,
            'quote' => $state['quote'] ?? true,
            'forward_parts' => $state['forward_parts'] ?? [],
            'draft_key' => Draft::key($draft),
            'draft_uid' => $draft->uid,
            'kept' => self::kept($draft),
        ];

        return $this->form($request, $mode, $folder, $original, $form, [], 200);
    }

    private function saveDraftNow(Request $request, Uploads $uploads): Response
    {
        $json = $request->wantsJson();
        $form = self::input($request);
        $drafts = $this->byRole('drafts');
        if ($drafts === null) {
            return $this->draftFailed($request, $form, 'compose.draft.no_folder');
        }
        $stored = $uploads->store($request->files('files'));
        if ($stored['error'] !== null) {
            return $this->draftFailed($request, $form, 'compose.error.upload_' . $stored['error']);
        }
        if (!Draft::validKey($form['draft_key'])) {
            $form['draft_key'] = Draft::newKey();
        }
        $store = App::mail();
        $old = $this->draftVersions($request, $drafts);
        $attachments = $this->keptAttachments($drafts, $old, $request->inputList('keep')) ?? [];
        foreach ($stored['files'] as $file) {
            $attachments[] = ['name' => $file['name'], 'type' => $file['type'], 'bytes' => (string) file_get_contents($file['path'])];
        }
        [$html, $text] = self::body($form);
        $email = (string) App::auth()->user($request);
        $context = ['mode' => self::postedMode($request), 'folder' => (string) $request->input('folder', ''), 'uid' => (int) $request->input('uid', '0')];
        $raw = Draft::build($form['draft_key'], $email, $form, $context, $html, $text, $attachments, Clock::now());
        // The new version first, then the old ones go: a failure never loses the draft.
        $store->append($drafts->path, $raw, true, true);
        $store->expunge($drafts->path, $old);

        if ($json) {
            return Response::json([
                'ok' => true,
                'key' => $form['draft_key'],
                'attachments' => self::kept(Message::fromRaw(0, $raw, true, false, 0)),
                'message' => t('compose.draft.saved', ['time' => DateFormat::clock(Clock::now())]),
            ]);
        }
        $versions = $store->findByHeader($drafts->path, Draft::KEY_HEADER, $form['draft_key']);
        Session::flash(self::NOTICE_FLASH, 'draft_saved:1');

        return Response::redirect($versions !== [] ? self::draftUrl(max($versions)) : '/');
    }

    /** @param array<string, mixed> $form */
    private function draftFailed(Request $request, array $form, string $key): Response
    {
        $message = t($key, ['size' => format_bytes(Uploads::limit())]);
        if ($request->wantsJson()) {
            return Response::json(['ok' => false, 'message' => $message], 422);
        }
        $mode = self::postedMode($request);
        [$folder, $original] = $mode !== 'new'
            ? $this->original((string) $request->input('folder', ''), (int) $request->input('uid', '0'))
            : [null, null];

        return $this->form($request, $original !== null ? $mode : 'new', $folder, $original, $form, [$message], 422);
    }

    /**
     * Every stored version of the draft the form belongs to.
     *
     * @return list<int>
     */
    private function draftVersions(Request $request, Folder $drafts): array
    {
        $key = (string) $request->input('draft_key', '');
        $uids = Draft::validKey($key) ? App::mail()->findByHeader($drafts->path, Draft::KEY_HEADER, $key) : [];
        $uid = (int) $request->input('draft_uid', '0');
        if ($uid > 0 && !in_array($uid, $uids, true)) {
            // A draft of another mail program has no key; only its UID identifies it.
            [, $message] = $this->original($drafts->path, $uid);
            if ($message !== null && in_array(Draft::key($message), ['', $key], true)) {
                array_unshift($uids, $uid);
            }
        }

        return $uids;
    }

    /**
     * The attachments kept from the newest stored version; null when one of them is gone.
     *
     * @param list<int> $versions
     * @param list<string> $parts
     * @return list<array{name: string, type: string, bytes: string}>|null
     */
    private function keptAttachments(Folder $drafts, array $versions, array $parts): ?array
    {
        if ($parts === []) {
            return [];
        }
        $draft = $versions !== [] ? $this->original($drafts->path, (int) end($versions))[1] : null;
        if ($draft === null) {
            return null;
        }
        $files = [];
        foreach ($draft->attachments as $file) {
            if (in_array($file->part, $parts, true)) {
                $files[] = ['name' => $file->name, 'type' => $file->type, 'bytes' => $draft->part($file->part)?->bytes() ?? ''];
            }
        }

        return count($files) === count(array_unique($parts)) ? $files : null;
    }

    /** @return list<array{part: string, name: string, size: int}> */
    private static function kept(Message $draft): array
    {
        return array_map(static fn ($a): array => ['part' => $a->part, 'name' => $a->name, 'size' => $a->size], $draft->attachments);
    }

    public static function draftUrl(int $uid): string
    {
        return '/compose?draft=' . $uid;
    }

    private static function postedMode(Request $request): string
    {
        return in_array($request->input('mode'), Compose::MODES, true) ? (string) $request->input('mode') : 'new';
    }

    /**
     * @param array<string, mixed> $form
     * @return array{0: string, 1: string} html and plain text of what was written
     */
    private static function body(array $form): array
    {
        if (trim(strip_tags($form['body_html'])) !== '' || str_contains($form['body_html'], '<')) {
            $html = Sanitizer::compose($form['body_html']);

            return [$html, Sanitizer::toText($html)];
        }
        $text = rtrim($form['body_text']);

        return [nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), false), $text];
    }

    /** @return array{to: string, cc: string, bcc: string, subject: string, body_text: string, body_html: string, quote: bool, forward_parts: list<string>, draft_key: string, draft_uid: int, kept: list<array{part: string, name: string, size: int}>} */
    private static function input(Request $request): array
    {
        return [
            'to' => (string) $request->input('to', ''),
            'cc' => (string) $request->input('cc', ''),
            'bcc' => (string) $request->input('bcc', ''),
            'subject' => Compose::cleanSubject((string) $request->input('subject', '')),
            'body_text' => str_replace("\r\n", "\n", (string) $request->input('body_text', '')),
            'body_html' => (string) $request->input('body_html', ''),
            'quote' => $request->input('quote') === '1',
            'forward_parts' => array_values(array_filter($request->inputList('forward_parts'), static fn (string $p): bool => preg_match('/^[0-9]+(\.[0-9]+)*$/', $p) === 1)),
            'draft_key' => (string) $request->input('draft_key', ''),
            'draft_uid' => (int) $request->input('draft_uid', '0'),
            'kept' => [],
        ];
    }

    private function sendNow(Request $request, Uploads $uploads): Response
    {
        $mode = self::postedMode($request);
        $email = (string) App::auth()->user($request);
        $form = self::input($request);
        $drafts = $this->byRole('drafts');
        $versions = $drafts !== null ? $this->draftVersions($request, $drafts) : [];
        $kept = $drafts !== null ? $this->keptAttachments($drafts, $versions, $request->inputList('keep')) : [];
        if ($drafts !== null && $versions !== []) {
            // Shown again if the form comes back with an error.
            $latest = $this->original($drafts->path, (int) end($versions))[1];
            $form['kept'] = $latest !== null ? array_values(array_filter(self::kept($latest), static fn (array $a): bool => in_array($a['part'], $request->inputList('keep'), true))) : [];
        }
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
        if ($kept === null) {
            $errors[] = t('compose.error.draft_files');
        }
        $scheduled = (int) $request->input('send_at', '0');
        $now = Clock::now();
        if ($scheduled !== 0 && ($scheduled < $now + self::SCHEDULE_MIN || $scheduled > $now + self::SCHEDULE_MAX)) {
            $errors[] = t('compose.error.schedule');
        }
        if ($errors !== []) {
            return $this->failed($request, $mode, $folder, $original, $form, $errors);
        }

        [$html, $text] = self::body($form);
        $attachments = [...$kept, ...$stored['files']];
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

        $delay = $scheduled !== 0 ? $scheduled - $now : (new UserPrefs(App::db()))->undoDelay($email);
        if ($delay > 5) {
            $queued = (new Outbox(App::db()))->queue(
                $email, $outgoing, $form,
                ['mode' => $mode, 'folder' => $original !== null && $folder !== null ? $folder->path : '', 'uid' => $original !== null ? $original->uid : 0],
                $versions, $delay
            );
            if ($queued !== null) {
                Session::flash(self::NOTICE_FLASH, ($scheduled !== 0 ? 'scheduled:' : 'queued:') . $delay);

                return $request->wantsJson() ? Response::json(['ok' => true, 'redirect' => '/']) : Response::redirect('/');
            }
        }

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

        if ($drafts !== null && $versions !== []) {
            try {
                App::mail()->expunge($drafts->path, $versions);
            } catch (MailStoreException) {
                // The mail is out; a leftover draft is not worth an error page.
            }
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
            'templates' => (new \App\Services\TemplateStore(App::db()))->all((string) App::auth()->user($request)),
            'quoteText' => mb_substr($quote, 0, 4000),
            'errors' => $errors,
            'limit' => Uploads::limit(),
            'draftsAvailable' => $this->byRole('drafts') !== null,
            'notice' => self::notice(),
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
