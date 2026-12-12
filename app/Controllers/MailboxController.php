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
use App\Models\MessagePage;
use App\Models\UserPrefs;
use App\Services\Authenticator;
use App\Services\MailStoreException;

/**
 * Inbox, folder lists, starred messages and the list actions (SPEC §8.2).
 */
final class MailboxController
{
    public const NOTICE_FLASH = 'mail_notice';
    private const FOLDER_CACHE = 'mail_folders';
    private const FOLDER_TTL = 300;
    private const ACTIONS = ['read', 'unread', 'star', 'unstar', 'move', 'spam', 'notspam', 'delete', 'read_all'];
    private const MAX_UIDS = 500;

    /** GET / — a folder's messages; Inbox by default. */
    public function index(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $folder = $this->folder((string) $request->query('folder', 'INBOX'));
            if ($folder === null) {
                return Response::redirect('/');
            }
            $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';

            return $this->listing($request, $folder, $filter, $folder->role === 'inbox' ? 'inbox' : 'folders');
        });
    }

    /** GET /starred — starred messages of the Inbox. */
    public function starred(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $inbox = $this->folder('INBOX') ?? new Folder('INBOX', 'INBOX', 'inbox');

            return $this->listing($request, $inbox, 'flagged', 'starred');
        });
    }

    /** GET /folders — every folder with its unread count. */
    public function folders(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $folders = $this->folderList(true);
            $store = App::mail();
            foreach ($folders as $folder) {
                if ($folder->selectable) {
                    $status = $store->status($folder->path);
                    $folder->unread = $status['unread'];
                    $folder->total = $status['total'];
                }
            }

            return Response::html(View::render('mail/folders', [
                'title' => t('nav.folders'),
                'tab' => 'folders',
                'folders' => $folders,
                'email' => (string) App::auth()->user($request),
            ], 'layouts/app'));
        });
    }

    /** GET /mail/status — counts for the 60-second check of the page script. */
    public function status(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $folder = $this->folder((string) $request->query('folder', 'INBOX'));
            if ($folder === null) {
                return Response::json(['error' => 'folder'], 404);
            }
            $status = App::mail()->status($folder->path);

            return Response::json($status + ['checked' => DateFormat::clock(Clock::now())]);
        });
    }

    /** POST /mail/action — bulk and swipe actions; JSON for scripts, redirect otherwise. */
    public function action(Request $request): Response
    {
        $back = self::localPath((string) $request->input('back', '/'));

        return $this->guard($request, function () use ($request, $back): Response {
            $action = (string) $request->input('action');
            $folder = $this->folder((string) $request->input('folder', 'INBOX'));
            $uids = array_values(array_unique(array_filter(
                array_map('intval', array_slice($request->inputList('uids'), 0, self::MAX_UIDS)),
                static fn (int $uid): bool => $uid > 0
            )));
            if ($folder === null || !in_array($action, self::ACTIONS, true) || ($uids === [] && $action !== 'read_all')) {
                return $this->done($request, $back, 'none', 0, 422);
            }
            $store = App::mail();
            $count = count($uids);
            switch ($action) {
                case 'read':
                case 'unread':
                    $store->setFlag($folder->path, $uids, 'seen', $action === 'read');
                    break;
                case 'star':
                case 'unstar':
                    $store->setFlag($folder->path, $uids, 'flagged', $action === 'star');
                    break;
                case 'read_all':
                    $count = $store->markAllSeen($folder->path);
                    break;
                case 'move':
                    $target = $this->folder((string) $request->input('target'));
                    if ($target === null || !$target->selectable || $target->path === $folder->path) {
                        return $this->done($request, $back, 'none', 0, 422);
                    }
                    $store->move($folder->path, $uids, $target->path);
                    break;
                case 'spam':
                case 'notspam':
                    $target = $this->byRole($action === 'spam' ? 'junk' : 'inbox');
                    if ($target === null || $target->path === $folder->path) {
                        return $this->done($request, $back, 'none', 0, 422);
                    }
                    $store->move($folder->path, $uids, $target->path);
                    break;
                case 'delete':
                    $trash = $this->byRole('trash');
                    if ($trash === null || $trash->path === $folder->path) {
                        if ($request->input('confirm') !== '1') {
                            return $this->done($request, $back, 'confirm', 0, 409);
                        }
                        $store->expunge($folder->path, $uids);
                        $action = 'purge';
                    } else {
                        $store->move($folder->path, $uids, $trash->path);
                    }
                    break;
            }

            return $this->done($request, $back, $action, $count);
        });
    }

    private function listing(Request $request, Folder $folder, string $filter, string $tab): Response
    {
        $store = App::mail();
        $page = max(1, min(10000, (int) $request->query('page', '1')));
        $email = (string) App::auth()->user($request);
        $size = (new UserPrefs(App::db()))->pageSize($email);
        $messages = $store->messages($folder->path, $page, $size, $filter);
        $status = $store->status($folder->path);
        $inboxUnread = $folder->role === 'inbox' ? $status['unread'] : $store->status('INBOX')['unread'];
        $now = Clock::now();
        $data = [
            'title' => $tab === 'starred' ? t('nav.starred') : $folder->label(),
            'tab' => $tab,
            'folder' => $folder,
            'filter' => $filter,
            'page' => $messages,
            'status' => $status,
            'inboxUnread' => $inboxUnread,
            'groups' => self::groups($messages, $now),
            'now' => $now,
            'today' => DateFormat::long($now),
            'checked' => DateFormat::clock($now),
            'folders' => $this->folderList(),
            'selecting' => $request->query('select') === '1',
            'listUrl' => self::listUrl($tab, $folder, $filter),
            'notice' => self::notice(),
        ];
        $partial = $request->query('partial');
        if ($partial === 'rows') {
            return Response::html(View::render('mail/rows', $data, null));
        }
        if ($partial === 'region') {
            return Response::html(View::render('mail/region', $data, null));
        }

        return Response::html(View::render('mail/index', $data, 'layouts/app'));
    }

    /** @return list<array{key: string, unread: int, messages: list<\App\Models\MessageSummary>}> */
    public static function groups(MessagePage $page, int $now): array
    {
        $groups = [];
        foreach ($page->messages as $message) {
            $key = DateFormat::group($message->date, $now);
            $last = array_key_last($groups);
            if ($last === null || $groups[$last]['key'] !== $key) {
                $groups[] = ['key' => $key, 'unread' => 0, 'messages' => []];
                $last = array_key_last($groups);
            }
            $groups[$last]['messages'][] = $message;
            $groups[$last]['unread'] += $message->seen ? 0 : 1;
        }

        return $groups;
    }

    public static function listUrl(string $tab, Folder $folder, string $filter): string
    {
        if ($tab === 'starred') {
            return '/starred';
        }
        $query = [];
        if ($folder->role !== 'inbox') {
            $query['folder'] = $folder->path;
        }
        if ($filter === 'unread') {
            $query['filter'] = 'unread';
        }

        return '/' . ($query !== [] ? '?' . http_build_query($query) : '');
    }

    /**
     * Adds query parameters to a list URL.
     *
     * @param array<string, string|int> $params
     */
    public static function withQuery(string $url, array $params): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
    }

    public static function localPath(string $path): string
    {
        return str_starts_with($path, '/') && !str_starts_with($path, '//') && !str_contains($path, '\\') ? $path : '/';
    }

    private function done(Request $request, string $back, string $result, int $count, int $status = 200): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['ok' => $status === 200, 'result' => $result, 'count' => $count], $status);
        }
        if ($status === 200) {
            Session::flash(self::NOTICE_FLASH, $result . ':' . $count);
        }

        return Response::redirect($back);
    }

    /** @return array{key: string, count: int}|null */
    private static function notice(): ?array
    {
        $flash = Session::flash(self::NOTICE_FLASH);
        if ($flash === null || !str_contains($flash, ':')) {
            return null;
        }
        [$key, $count] = explode(':', $flash, 2);

        return in_array($key, [...self::ACTIONS, 'purge'], true) ? ['key' => $key, 'count' => (int) $count] : null;
    }

    /**
     * Runs a mailbox operation; a lost password signs the user out, an
     * unreachable server shows the error page.
     *
     * @param callable(): Response $operation
     */
    private function guard(Request $request, callable $operation): Response
    {
        try {
            return $operation();
        } catch (MailStoreException $e) {
            if ($e->kind === MailStoreException::AUTH) {
                App::closeMail();
                App::auth()->logout($request);
                Session::flash(Authenticator::NOTICE_FLASH, 'mail_auth');

                return $request->wantsJson() ? Response::json(['error' => 'auth'], 401) : Response::redirect('/login');
            }
            if ($e->kind === MailStoreException::FOLDER) {
                unset($_SESSION[self::FOLDER_CACHE]);
            }
            if ($request->wantsJson()) {
                return Response::json(['error' => $e->kind], 503);
            }

            return Response::html(View::render('mail/error', [
                'title' => t('mail.error.title'),
                'tab' => 'inbox',
                'kind' => $e->kind,
            ], 'layouts/app'), 503);
        }
    }

    private function folder(string $path): ?Folder
    {
        foreach ($this->folderList() as $folder) {
            if ($folder->path === $path || ($folder->role === 'inbox' && strtoupper($path) === 'INBOX')) {
                return $folder->selectable ? $folder : null;
            }
        }

        return null;
    }

    private function byRole(string $role): ?Folder
    {
        foreach ($this->folderList() as $folder) {
            if ($folder->role === $role && $folder->selectable) {
                return $folder;
            }
        }

        return null;
    }

    /**
     * Folder names are kept in the session for a few minutes (no mail content).
     *
     * @return list<Folder>
     */
    private function folderList(bool $fresh = false): array
    {
        $email = (string) App::auth()->user(App::request());
        $cached = $_SESSION[self::FOLDER_CACHE] ?? null;
        if (!$fresh && is_array($cached) && ($cached['email'] ?? '') === $email
            && (int) ($cached['at'] ?? 0) > Clock::now() - self::FOLDER_TTL && is_array($cached['list'] ?? null)) {
            /** @var list<array{path: string, name: string, role: ?string, depth: int, selectable: bool}> $list */
            $list = $cached['list'];

            return array_map(Folder::fromArray(...), $list);
        }
        $folders = App::mail()->folders();
        $_SESSION[self::FOLDER_CACHE] = [
            'email' => $email,
            'at' => Clock::now(),
            'list' => array_map(static fn (Folder $f): array => $f->toArray(), $folders),
        ];

        return $folders;
    }
}
