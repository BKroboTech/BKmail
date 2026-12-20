<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Clock;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Models\Folder;
use App\Services\Authenticator;
use App\Services\FolderPaths;
use App\Services\MailStoreException;

/**
 * What the mailbox screens share: the folder list (names cached in the session),
 * error handling of mail server calls and the one-line notices of actions.
 */
abstract class MailController
{
    public const NOTICE_FLASH = 'mail_notice';
    protected const FOLDER_CACHE = 'mail_folders';
    protected const FOLDER_TTL = 300;
    protected const ACTIONS = ['read', 'unread', 'star', 'unstar', 'move', 'spam', 'notspam', 'delete', 'read_all', 'empty', 'archive', 'label', 'unlabel'];
    protected const FOLDER_NOTICES = ['folder_created', 'folder_renamed', 'folder_deleted', 'folder_invalid', 'folder_exists'];

    /** @return array{key: string, count: int, name: string}|null */
    protected static function notice(): ?array
    {
        $flash = Session::flash(self::NOTICE_FLASH);
        if ($flash === null || !str_contains($flash, ':')) {
            return null;
        }
        [$key, $rest] = explode(':', $flash, 2);
        if (in_array($key, self::FOLDER_NOTICES, true)) {
            return ['key' => $key, 'count' => 0, 'name' => mb_substr($rest, 0, 80)];
        }

        return in_array($key, [...self::ACTIONS, 'purge', 'sent', 'sent_nocopy', 'draft_saved', 'draft_deleted', 'draft_missing', 'queued', 'scheduled', 'blocked', 'block_limit', 'snoozed', 'snooze_failed'], true) ? ['key' => $key, 'count' => (int) $rest, 'name' => ''] : null;
    }

    /**
     * Runs a mailbox operation; a lost password signs the user out, an
     * unreachable server shows the error page.
     *
     * @param callable(): Response $operation
     */
    protected function guard(Request $request, callable $operation): Response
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

    protected function folder(string $path): ?Folder
    {
        foreach ($this->folderList() as $folder) {
            if ($folder->path === $path || ($folder->role === 'inbox' && strtoupper($path) === 'INBOX')) {
                return $folder->selectable ? $folder : null;
            }
        }

        return null;
    }

    /** The folder with this role, or one called $name which is created first when the mailbox has none. */
    protected function ensureFolder(string $role, string $name): ?Folder
    {
        $found = $this->byRole($role);
        if ($found !== null) {
            return $found;
        }
        $store = App::mail();
        $folders = $this->folderList(true);
        $path = FolderPaths::build($folders, $store->delimiter(), null, $name);
        if (!FolderPaths::exists($folders, $path)) {
            $store->createFolder($path);
        }
        $this->folderList(true);

        return $this->byRole($role) ?? $this->folder($path);
    }

    protected function byRole(string $role): ?Folder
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
    protected function folderList(bool $fresh = false): array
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
