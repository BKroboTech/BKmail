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
use App\Services\LabelStore;
use App\Services\Outbox;

/**
 * Inbox, folder lists, starred messages and the list actions (SPEC §8.2).
 */
final class MailboxController extends MailController
{
    private const MAX_UIDS = 500;
    private const MAX_ALL = 5000;
    private const CHUNK = 200;

    /** A list filter from the request: the fixed ones or label:<id> of one of the user's labels; anything else shows all. */
    public static function filterFrom(?string $value, string $email): string
    {
        if (in_array($value, ['unread', 'flagged', 'attachment'], true)) {
            return (string) $value;
        }
        if ($value !== null && preg_match('/^label:(\d+)$/', $value, $m) === 1 && isset((new LabelStore(App::db()))->all($email)[(int) $m[1]])) {
            return $value;
        }

        return 'all';
    }

    /** GET / — a folder's messages; Inbox by default. */
    public function index(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $folder = $this->folder((string) $request->query('folder', 'INBOX'));
            if ($folder === null) {
                return Response::redirect('/');
            }
            $filter = self::filterFrom($request->query('filter'), (string) App::auth()->user($request));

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
                'edit' => $request->query('edit') === '1',
                'notice' => self::notice(),
            ], 'layouts/app'));
        });
    }

    /** GET /mail/sidebar — folders with unread counts and the quota, for wide screens. */
    public function sidebar(Request $request): Response
    {
        return $this->guard($request, function (): Response {
            $folders = $this->folderList();
            $store = App::mail();
            foreach ($folders as $folder) {
                if ($folder->selectable) {
                    $folder->unread = $store->status($folder->path)['unread'];
                }
            }

            return Response::html(View::render('mail/sidebar', [
                'folders' => $folders,
                'quota' => $store->quota(),
            ], null));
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
            OutboxController::sendDue((string) App::auth()->user($request));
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
            if (!in_array($action, self::ACTIONS, true)) {
                return $this->done($request, $back, 'none', 0, 422);
            }
            $store = App::mail();
            $groups = $this->targets($request, $action);
            if ($groups === null) {
                return $this->done($request, $back, 'none', 0, 422);
            }
            if ($action === 'empty') {
                return $this->emptyFolder($request, $back, $groups);
            }
            $count = 0;
            foreach ($groups as $path => $uids) {
                $folder = $this->folder((string) $path);
                if ($folder === null) {
                    return $this->done($request, $back, 'none', 0, 422);
                }
                $done = $this->apply($request, $store, $folder, $action, $uids);
                if ($done instanceof Response) {
                    return $done;
                }
                $count += $done['count'];
                $action = $done['action'];
            }

            return $this->done($request, $back, $action, $count);
        });
    }

    /**
     * Folder path → UIDs of one request: the listed UIDs, "path|uid" items of a
     * search result, or every UID of the folder when scope=all (SPEC §9A).
     * Null when the request makes no sense.
     *
     * @return array<string, list<int>>|null
     */
    private function targets(Request $request, string $action): ?array
    {
        $groups = [];
        $folder = $this->folder((string) $request->input('folder', 'INBOX'));
        foreach (array_slice($request->inputList('items'), 0, self::MAX_UIDS) as $item) {
            [$path, $uid] = array_pad(explode('|', $item, 2), 2, '');
            if ($path !== '' && (int) $uid > 0) {
                $groups[$path][] = (int) $uid;
            }
        }
        if ($groups !== []) {
            return array_map(static fn (array $u): array => array_values(array_unique($u)), $groups);
        }
        if ($folder === null) {
            return null;
        }
        if ($action === 'empty') {
            return [$folder->path => []];
        }
        if ($request->input('scope') === 'all' && $action !== 'read_all') {
            $filter = self::filterFrom($request->input('filter'), (string) App::auth()->user($request));
            $uids = array_slice(App::mail()->uids($folder->path, $filter), 0, self::MAX_ALL);

            return $uids === [] ? null : [$folder->path => $uids];
        }
        $uids = array_values(array_unique(array_filter(
            array_map('intval', array_slice($request->inputList('uids'), 0, self::MAX_UIDS)),
            static fn (int $uid): bool => $uid > 0
        )));
        if ($uids === [] && $action !== 'read_all') {
            return null;
        }

        return [$folder->path => $uids];
    }

    /**
     * @param list<int> $uids
     * @return array{count: int, action: string}|Response
     */
    private function apply(Request $request, \App\Services\MailStore $store, Folder $folder, string $action, array $uids): array|Response
    {
        $back = self::localPath((string) $request->input('back', '/'));
        $count = count($uids);
        switch ($action) {
            case 'read':
            case 'unread':
                foreach (array_chunk($uids, self::CHUNK) as $chunk) {
                    $store->setFlag($folder->path, $chunk, 'seen', $action === 'read');
                }
                break;
            case 'star':
            case 'unstar':
                foreach (array_chunk($uids, self::CHUNK) as $chunk) {
                    $store->setFlag($folder->path, $chunk, 'flagged', $action === 'star');
                }
                break;
            case 'read_all':
                $count = $store->markAllSeen($folder->path);
                break;
            case 'move':
                $target = $this->folder((string) $request->input('target'));
                if ($target === null || !$target->selectable || $target->path === $folder->path) {
                    return $this->done($request, $back, 'none', 0, 422);
                }
                foreach (array_chunk($uids, self::CHUNK) as $chunk) {
                    $store->move($folder->path, $chunk, $target->path);
                }
                break;
            case 'spam':
            case 'notspam':
                $target = $this->byRole($action === 'spam' ? 'junk' : 'inbox');
                if ($target === null || $target->path === $folder->path) {
                    return $this->done($request, $back, 'none', 0, 422);
                }
                foreach (array_chunk($uids, self::CHUNK) as $chunk) {
                    $store->move($folder->path, $chunk, $target->path);
                }
                break;
            case 'label':
            case 'unlabel':
                $label = (int) $request->input('label', '0');
                if (!isset((new LabelStore(App::db()))->all((string) App::auth()->user($request))[$label])) {
                    return $this->done($request, $back, 'none', 0, 422);
                }
                foreach (array_chunk($uids, self::CHUNK) as $chunk) {
                    $store->setKeyword($folder->path, $chunk, LabelStore::keyword($label), $action === 'label');
                }
                break;
            case 'archive':
                $target = $this->ensureFolder('archive', 'Archive');
                if ($target === null || $target->path === $folder->path) {
                    return $this->done($request, $back, 'none', 0, 422);
                }
                foreach (array_chunk($uids, self::CHUNK) as $chunk) {
                    $store->move($folder->path, $chunk, $target->path);
                }
                break;
            case 'delete':
                $trash = $this->byRole('trash');
                if ($trash === null || $trash->path === $folder->path) {
                    if ($request->input('confirm') !== '1') {
                        return $this->done($request, $back, 'confirm', 0, 409);
                    }
                    foreach (array_chunk($uids, self::CHUNK) as $chunk) {
                        $store->expunge($folder->path, $chunk);
                    }
                    $action = 'purge';
                } else {
                    foreach (array_chunk($uids, self::CHUNK) as $chunk) {
                        $store->move($folder->path, $chunk, $trash->path);
                    }
                }
                break;
        }

        return ['count' => $count, 'action' => $action];
    }

    /**
     * Empties Trash or Spam for good; asks for confirmation first.
     *
     * @param array<string, list<int>> $groups
     */
    private function emptyFolder(Request $request, string $back, array $groups): Response
    {
        $folder = $this->folder((string) array_key_first($groups));
        if ($folder === null || !in_array($folder->role, ['trash', 'junk'], true)) {
            return $this->done($request, $back, 'none', 0, 422);
        }
        if ($request->input('confirm') !== '1') {
            return $this->done($request, $back, 'confirm', 0, 409);
        }

        return $this->done($request, $back, 'empty', App::mail()->emptyFolder($folder->path));
    }

    private function listing(Request $request, Folder $folder, string $filter, string $tab): Response
    {
        $email = (string) App::auth()->user($request);
        if ($request->query('partial') === null) {
            OutboxController::sendDue($email);
        }
        $store = App::mail();
        $page = max(1, min(10000, (int) $request->query('page', '1')));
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
            'outbox' => (new Outbox(App::db()))->pending($email),
            'labels' => (new LabelStore(App::db()))->all($email),
            'pane' => true,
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
        if ($filter !== 'all') {
            $query['filter'] = $filter;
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
        return str_starts_with($path, '/') && !str_starts_with($path, '//') && preg_match('#[\\\\\x00-\x1F\x7F]#', $path) !== 1 ? $path : '/';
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
}
