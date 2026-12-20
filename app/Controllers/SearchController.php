<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Clock;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Models\Folder;
use App\Models\SearchQuery;
use App\Models\UserPrefs;

/**
 * Searching one folder or all of them (SPEC §8.5).
 */
final class SearchController extends MailController
{
    private const PER_FOLDER = 10;

    /** GET /search */
    public function index(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $folder = $this->folder((string) $request->query('folder', 'INBOX')) ?? $this->folder('INBOX');
            if ($folder === null) {
                return Response::redirect('/');
            }
            $query = SearchQuery::fromInput($request->query(...));
            $all = $request->query('scope') === 'all';
            $results = [];
            $store = App::mail();
            if (!$query->isEmpty() && $all) {
                foreach ($this->folderList() as $candidate) {
                    if (!$candidate->selectable) {
                        continue;
                    }
                    $found = $store->search($candidate->path, $query, 1, self::PER_FOLDER);
                    if ($found->total > 0) {
                        $results[] = ['folder' => $candidate, 'page' => $found];
                    }
                }
            } elseif (!$query->isEmpty()) {
                $size = (new UserPrefs(App::db()))->pageSize((string) App::auth()->user($request));
                $page = max(1, min(10000, (int) $request->query('page', '1')));
                $found = $store->search($folder->path, $query, $page, $size);
                if ($found->total > 0) {
                    $results[] = ['folder' => $folder, 'page' => $found];
                }
            }

            return Response::html(View::render('mail/search', [
                'pane' => true,
                'title' => t('search.title'),
                'tab' => 'inbox',
                'folder' => $folder,
                'query' => $query,
                'all' => $all,
                'results' => $results,
                'total' => array_sum(array_map(static fn (array $r): int => $r['page']->total, $results)),
                'now' => Clock::now(),
                'selecting' => $request->query('select') === '1',
                'folders' => $this->folderList(),
                'labels' => (new \App\Services\LabelStore(App::db()))->all((string) App::auth()->user($request)),
                'closeUrl' => MailboxController::listUrl('inbox', $folder, 'all'),
            ], 'layouts/app'));
        });
    }

    /** @param array<string, string|int> $extra */
    public static function url(Folder $folder, SearchQuery $query, array $extra = []): string
    {
        return '/search?' . http_build_query(['folder' => $folder->path] + $query->toParams() + $extra);
    }
}
