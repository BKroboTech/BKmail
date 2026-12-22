<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Clock;
use App\Core\DateFormat;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Models\Attachment;
use App\Models\Folder;
use App\Models\Message;
use App\Models\UserPrefs;
use App\Http\Session;
use App\Models\Rule;
use App\Services\Calendar;
use App\Services\LabelStore;
use App\Services\MailHeader;
use App\Services\Snooze;
use App\Services\Thread;
use App\Services\RuleRunner;
use App\Services\RuleStore;
use App\Services\Sanitizer;

/**
 * Reading one message (SPEC §8.3): the page, its sandboxed HTML body, attachments,
 * the raw source and the "always show images" choice.
 */
final class MessageController extends MailController
{
    /** CSP of the mail body frame: no script at all; styles inline; images only when allowed. */
    public const BODY_CSP = "default-src 'none'; style-src 'self' 'unsafe-inline'; font-src 'self'; img-src data:%s; "
        . "frame-ancestors 'self'; base-uri 'none'; form-action 'none'; "
        . 'sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox';
    private const ZIP_LIMIT = 50_000_000;
    private const THREAD_PER_FOLDER = 15;
    private const THREAD_MAX = 12;
    public const FILE_CSP = "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; object-src 'self'; frame-ancestors 'none'";

    /** GET /message?folder=…&uid=… */
    public function show(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            [$folder, $message] = $this->load($request);
            if ($folder === null || $message === null) {
                return $this->missing();
            }
            if ($folder->role === 'drafts') {
                return Response::redirect(ComposeController::draftUrl($message->uid));
            }
            if (!$message->seen) {
                App::mail()->setFlag($folder->path, [$message->uid], 'seen', true);
                $message->seen = true;
            }
            $email = (string) App::auth()->user($request);
            $sender = $message->from['email'];
            $alwaysImages = $sender !== '' && in_array($sender, (new UserPrefs(App::db()))->imageSenders($email), true);
            $images = $alwaysImages || $request->query('images') === '1';
            $view = $message->html === null || ($request->query('view') === 'text' && $message->text !== null) ? 'text' : 'html';
            $url = self::url($folder, $message->uid);
            $now = Clock::now();

            $layout = $request->query('partial') === 'pane' ? null : 'layouts/app';

            return Response::html(View::render('mail/message', [
                'title' => $message->subject !== '' ? $message->subject : t('mail.no_subject'),
                'tab' => $folder->role === 'inbox' ? 'inbox' : 'folders',
                'reader' => true,
                'folder' => $folder,
                'message' => $message,
                'url' => $url,
                'listUrl' => MailboxController::listUrl('inbox', $folder, 'all'),
                'view' => $view,
                'images' => $images,
                'alwaysImages' => $alwaysImages,
                'remote' => $view === 'html' && Sanitizer::hasRemoteImages($message->html),
                'bodyUrl' => '/message/body?' . http_build_query(['folder' => $folder->path, 'uid' => $message->uid] + ($images ? ['images' => 1] : [])),
                'textHtml' => $view === 'text' ? Sanitizer::text($message->text ?? '') : '',
                'when' => DateFormat::listTime($message->date, $now),
                'whenLong' => DateFormat::long($message->date) . ' ' . DateFormat::clock($message->date),
                'folders' => $this->folderList(),
                'trash' => $this->byRole('trash'),
                'junk' => $this->byRole('junk'),
                'notice' => self::notice(),
                'thread' => $this->thread($folder, $message),
                'event' => $this->event($message),
                'calendars' => CalendarController::writable(new \App\Services\CalendarStore(App::db()), (string) App::auth()->user($request)),
                'labels' => (new LabelStore(App::db()))->all((string) App::auth()->user($request)),
                'snoozeDelays' => Snooze::DELAYS,
                'zip' => class_exists(\ZipArchive::class) && count($message->attachments) > 1,
            ], $layout));
        });
    }

    /** GET /message/body — the cleaned HTML inside the sandboxed frame. */
    public function body(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            [, $message] = $this->load($request);
            if ($message === null || $message->html === null) {
                return Response::text('', 404);
            }
            $email = (string) App::auth()->user($request);
            $images = $request->query('images') === '1'
                || in_array($message->from['email'], (new UserPrefs(App::db()))->imageSenders($email), true);
            $html = View::render('mail/frame', ['body' => Sanitizer::html($message->html, $message->inline, $images)], null);

            return Response::html($html)
                ->withHeader('Content-Security-Policy', sprintf(self::BODY_CSP, $images ? ' https: http:' : ''))
                ->withHeader('X-Frame-Options', 'SAMEORIGIN');
        });
    }

    /** GET /message/attachment?…&part=2[&view=1] — download, or preview of safe types. */
    public function attachment(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            [, $message] = $this->load($request);
            $id = (string) $request->query('part', '');
            $attachment = $message !== null && preg_match('/^[0-9]+(\.[0-9]+)*$/', $id) === 1 ? $message->attachment($id) : null;
            $part = $attachment !== null ? $message->part($id) : null;
            if ($attachment === null || $part === null) {
                return $this->missing();
            }
            $inline = $request->query('view') === '1' && $attachment->previewable();
            $name = $attachment->name;
            $ascii = (string) preg_replace('/[^A-Za-z0-9._ -]/', '_', (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name));

            return (new Response($part->bytes(), 200, [
                'Content-Type' => $inline ? $attachment->type : 'application/octet-stream',
                'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . ($ascii !== '' ? $ascii : 'file') . "\"; filename*=UTF-8''" . rawurlencode($name),
            ]))->withHeader('Content-Security-Policy', self::FILE_CSP);
        });
    }

    /** GET /message/source — the raw message as plain text. */
    public function source(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $folder = $this->folder((string) $request->query('folder', ''));
            $uid = (int) $request->query('uid', '0');
            $data = $folder !== null && $uid > 0 ? App::mail()->raw($folder->path, $uid) : null;
            if ($data === null) {
                return $this->missing();
            }

            if ($request->query('download') === '1') {
                return (new Response($data['raw'], 200, [
                    'Content-Type' => 'message/rfc822',
                    'Content-Disposition' => 'attachment; filename="message.eml"',
                ]))->withHeader('Content-Security-Policy', self::FILE_CSP);
            }

            return Response::text(MailHeader::toUtf8($data['raw']))
                ->withHeader('Content-Disposition', 'inline')
                ->withHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        });
    }

    /** POST /message/images — always show external images of this sender. */
    public function allowImages(Request $request): Response
    {
        $folder = (string) $request->input('folder', 'INBOX');
        $uid = (int) $request->input('uid', '0');
        $email = (string) App::auth()->user($request);
        (new UserPrefs(App::db()))->allowImagesFrom($email, (string) $request->input('sender', ''), [
            'lang' => App::i18n()->locale(),
            'theme' => App::theme(),
        ]);

        return Response::redirect('/message?' . http_build_query(['folder' => $folder, 'uid' => $uid]));
    }

    /** @param array<string, int|string> $extra */
    public static function url(Folder $folder, int $uid, array $extra = []): string
    {
        return '/message?' . http_build_query(['folder' => $folder->path, 'uid' => $uid] + $extra);
    }

    /** @return array{0: ?Folder, 1: ?Message} */
    private function load(Request $request): array
    {
        $folder = $this->folder((string) $request->query('folder', ''));
        $uid = (int) $request->query('uid', '0');
        if ($folder === null || $uid <= 0) {
            return [$folder, null];
        }
        $data = App::mail()->raw($folder->path, $uid);
        if ($data === null) {
            return [$folder, null];
        }

        return [$folder, Message::fromRaw($uid, $data['raw'], $data['seen'], $data['flagged'], $data['date'])];
    }

    /** GET /message/attachments — every attachment in one ZIP file. */
    public function attachments(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            [, $message] = $this->load($request);
            if ($message === null || $message->attachments === [] || !class_exists(\ZipArchive::class)) {
                return $this->missing();
            }
            $path = tempnam(sys_get_temp_dir(), 'bkm');
            if ($path === false) {
                return $this->missing();
            }
            $zip = new \ZipArchive();
            $total = 0;
            $names = [];
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                @unlink($path);

                return $this->missing();
            }
            foreach ($message->attachments as $file) {
                $part = $message->part($file->part);
                if ($part === null) {
                    continue;
                }
                $bytes = $part->bytes();
                $total += strlen($bytes);
                if ($total > self::ZIP_LIMIT) {
                    break;
                }
                $zip->addFromString(self::zipName($file->name, $names), $bytes);
            }
            $zip->close();
            $data = (string) file_get_contents($path);
            @unlink($path);

            return (new Response($data, 200, [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => 'attachment; filename="attachments.zip"',
            ]))->withHeader('Content-Security-Policy', self::FILE_CSP);
        });
    }

    /**
     * A safe, unique file name inside the ZIP.
     *
     * @param array<string, true> $used
     */
    private static function zipName(string $name, array &$used): string
    {
        $name = trim((string) preg_replace('~[\x00-\x1F\x7F\\\\/:*?"<>|]+~u', '_', basename(str_replace('\\', '/', $name))), ' .');
        $name = $name !== '' ? mb_substr($name, 0, 120) : 'file';
        $candidate = $name;
        for ($i = 2; isset($used[mb_strtolower($candidate)]); $i++) {
            $dot = mb_strrpos($name, '.');
            $candidate = $dot !== false && $dot > 0 ? mb_substr($name, 0, $dot) . ' (' . $i . ')' . mb_substr($name, $dot) : $name . ' (' . $i . ')';
        }
        $used[mb_strtolower($candidate)] = true;

        return $candidate;
    }

    /**
     * Other messages of the same conversation in the folder, Inbox and Sent, oldest first.
     *
     * @return list<array{folder: Folder, summary: \App\Models\MessageSummary}>
     */
    private function thread(Folder $folder, Message $message): array
    {
        $key = Thread::normalize($message->subject);
        if (mb_strlen($key) < 3) {
            return [];
        }
        $paths = [$folder->path => $folder];
        foreach (['inbox', 'sent'] as $role) {
            $found = $this->byRole($role);
            if ($found !== null) {
                $paths[$found->path] = $found;
            }
        }
        $items = [];
        try {
            foreach ($paths as $candidate) {
                $page = App::mail()->search($candidate->path, new \App\Models\SearchQuery(subject: mb_substr($key, 0, 100)), 1, self::THREAD_PER_FOLDER);
                foreach ($page->messages as $summary) {
                    if (Thread::normalize($summary->subject) === $key && !($candidate->path === $folder->path && $summary->uid === $message->uid)) {
                        $items[] = ['folder' => $candidate, 'summary' => $summary];
                    }
                }
            }
        } catch (\App\Services\MailStoreException) {
            return [];
        }
        usort($items, static fn (array $a, array $b): int => $a['summary']->date <=> $b['summary']->date);

        return array_slice($items, -self::THREAD_MAX);
    }

    /** @return array{title: string, start: int, end: int|null, allDay: bool, location: string, organizer: string}|null */
    private function event(Message $message): ?array
    {
        foreach ($message->attachments as $file) {
            if ($file->type === 'text/calendar' || str_ends_with(strtolower($file->name), '.ics')) {
                $part = $message->part($file->part);

                return $part !== null ? Calendar::parse($part->bytes()) : null;
            }
        }

        return null;
    }

    /** POST /mail/snooze — the message goes to the Snoozed folder and returns, unread, when its time is due. */
    public function snooze(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $folder = $this->folder((string) $request->input('folder', ''));
            $uid = (int) $request->input('uid', '0');
            $delay = (int) $request->input('delay', '0');
            $data = $folder !== null && $uid > 0 && in_array($delay, Snooze::DELAYS, true) ? App::mail()->raw($folder->path, $uid) : null;
            if ($folder === null || $data === null) {
                return Response::redirect('/');
            }
            $message = Message::fromRaw($uid, $data['raw'], $data['seen'], $data['flagged'], $data['date']);
            $back = MailboxController::listUrl('inbox', $folder, 'all');
            if (preg_match('/<[^<>\s]+>/', $message->root->headers['message-id'] ?? '', $m) !== 1) {
                Session::flash(self::NOTICE_FLASH, 'snooze_failed:1');

                return Response::redirect(self::url($folder, $uid));
            }
            $target = $this->ensureFolder('snoozed', 'Snoozed');
            if ($target === null || $target->path === $folder->path) {
                return Response::redirect($back);
            }
            App::mail()->move($folder->path, [$uid], $target->path);
            (new Snooze(App::db()))->add((string) App::auth()->user($request), $m[0], $target->path, $delay);
            Session::flash(self::NOTICE_FLASH, 'snoozed:1');

            return Response::redirect($back);
        });
    }

    /** POST /mail/block — blocks the sender with a rule that sends their mail to Spam (SPEC §9D). */
    public function block(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $folder = $this->folder((string) $request->input('folder', ''));
            $uid = (int) $request->input('uid', '0');
            $junk = $this->byRole('junk');
            $data = $folder !== null && $uid > 0 ? App::mail()->raw($folder->path, $uid) : null;
            if ($folder === null || $junk === null || $data === null) {
                return Response::redirect('/');
            }
            $message = Message::fromRaw($uid, $data['raw'], $data['seen'], $data['flagged'], $data['date']);
            $sender = strtolower($message->from['email']);
            $back = MailboxController::listUrl('inbox', $folder, 'all');
            if ($sender === '' || !str_contains($sender, '@') || strlen($sender) > Rule::MAX_VALUE) {
                return Response::redirect($back);
            }
            $email = (string) App::auth()->user($request);
            $rules = new RuleStore(App::db());
            $existing = array_filter($rules->all($email), static fn (Rule $r): bool => $r->conditions === [['field' => 'from', 'op' => 'equals', 'value' => $sender]]);
            $notice = 'blocked';
            if ($existing === []) {
                $id = $rules->save($email, 0, t('rules.blocked_name', ['email' => $sender]), 'all', [['field' => 'from', 'op' => 'equals', 'value' => $sender]], [['type' => 'move', 'target' => $junk->path]], true);
                if ($id === null) {
                    $notice = 'block_limit';
                } else {
                    $rules->moveToTop($email, $id);
                    (new RuleRunner(App::db()))->begin($email, App::mail());
                }
            }
            if ($notice === 'blocked' && $folder->path !== $junk->path) {
                App::mail()->move($folder->path, [$uid], $junk->path);
            }
            Session::flash(self::NOTICE_FLASH, $notice . ':1');

            return Response::redirect($back);
        });
    }

    private function missing(): Response
    {
        return Response::html(View::render('mail/error', [
            'title' => t('mail.missing.title'),
            'tab' => 'inbox',
            'kind' => 'missing',
        ], 'layouts/app'), 404);
    }
}
