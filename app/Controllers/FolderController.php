<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Models\Folder;
use App\Services\FolderPaths;
use App\Services\MailStoreException;

/**
 * Create, rename and delete the user's own folders (SPEC §9A). System folders
 * (inbox, drafts, sent, archive, junk, trash) are never touched.
 */
final class FolderController extends MailController
{
    /** POST /folders/create */
    public function create(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $store = App::mail();
            $name = trim((string) $request->input('name'));
            $folders = $this->folderList(true);
            $delimiter = $store->delimiter();
            $parent = null;
            $parentPath = (string) $request->input('parent');
            if ($parentPath !== '') {
                $parent = $this->folder($parentPath);
                if ($parent === null || $parent->role !== null) {
                    return $this->back('folder_invalid');
                }
            }
            if (!FolderPaths::validName($name, $delimiter)) {
                return $this->back('folder_invalid');
            }
            $path = FolderPaths::build($folders, $delimiter, $parent?->path, $name);
            if (FolderPaths::exists($folders, $path)) {
                return $this->back('folder_exists');
            }
            $store->createFolder($path);

            return $this->back('folder_created', $name);
        });
    }

    /** POST /folders/rename */
    public function rename(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $store = App::mail();
            $folder = $this->userFolder((string) $request->input('folder'));
            $name = trim((string) $request->input('name'));
            $delimiter = $store->delimiter();
            if ($folder === null || !FolderPaths::validName($name, $delimiter)) {
                return $this->back('folder_invalid');
            }
            $to = FolderPaths::renamed($folder->path, $delimiter, $name);
            if ($to === $folder->path) {
                return $this->back('folder_renamed', $name);
            }
            if (FolderPaths::exists($this->folderList(true), $to)) {
                return $this->back('folder_exists');
            }
            $store->renameFolder($folder->path, $to);

            return $this->back('folder_renamed', $name);
        });
    }

    /** POST /folders/delete */
    public function delete(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $folder = $this->userFolder((string) $request->input('folder'));
            if ($folder === null || $request->input('confirm') !== '1') {
                return $this->back('folder_invalid');
            }
            App::mail()->deleteFolder($folder->path);

            return $this->back('folder_deleted', $folder->name);
        });
    }

    /** A folder the user made: never a system folder, never the inbox. */
    private function userFolder(string $path): ?Folder
    {
        $folder = $this->folder($path);

        return $folder !== null && $folder->role === null && strtoupper($folder->path) !== 'INBOX' ? $folder : null;
    }

    private function back(string $key, string $name = ''): Response
    {
        unset($_SESSION[self::FOLDER_CACHE]);
        Session::flash(self::NOTICE_FLASH, $key . ':' . $name);

        return Response::redirect('/folders?edit=1');
    }
}
