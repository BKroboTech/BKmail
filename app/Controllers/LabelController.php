<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Services\LabelStore;

/** Labels: list, edit, delete (SPEC §9E). Applying them happens in the lists and the reader. */
final class LabelController
{
    private const FLASH = 'label_notice';

    /** GET /settings/labels */
    public function index(Request $request): Response
    {
        return $this->page('settings/labels', t('labels.title'), [
            'labels' => array_values((new LabelStore(App::db()))->all(self::email($request))),
            'notice' => Session::flash(self::FLASH),
        ]);
    }

    /** GET /settings/labels/edit?id= */
    public function edit(Request $request): Response
    {
        $id = (int) $request->query('id', '0');
        $label = $id > 0 ? ((new LabelStore(App::db()))->all(self::email($request))[$id] ?? null) : null;
        if ($id > 0 && $label === null) {
            return Response::redirect('/settings/labels');
        }

        return $this->form($label['id'] ?? 0, $label['name'] ?? '', $label['color'] ?? 1, null);
    }

    /** POST /settings/labels/save */
    public function save(Request $request): Response
    {
        $id = (int) $request->input('id', '0');
        $name = trim(mb_substr((string) $request->input('name', ''), 0, LabelStore::MAX_NAME));
        $color = (int) $request->input('color', '1');
        if ($name === '') {
            return $this->form($id, $name, $color, t('labels.error.name'), 422);
        }
        if ((new LabelStore(App::db()))->save(self::email($request), $id, $name, $color) === null) {
            return $this->form($id, $name, $color, t('labels.error.limit'), 422);
        }
        Session::flash(self::FLASH, 'saved');

        return Response::redirect('/settings/labels');
    }

    /** POST /settings/labels/delete */
    public function delete(Request $request): Response
    {
        (new LabelStore(App::db()))->delete(self::email($request), (int) $request->input('id', '0'));
        Session::flash(self::FLASH, 'deleted');

        return Response::redirect('/settings/labels');
    }

    private function form(int $id, string $name, int $color, ?string $error, int $status = 200): Response
    {
        return $this->page('settings/label_form', t($id > 0 ? 'labels.edit' : 'labels.new'), ['id' => $id, 'name' => $name, 'color' => $color, 'error' => $error], $status);
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, string $title, array $data, int $status = 200): Response
    {
        return Response::html(View::render($view, $data + ['title' => $title, 'tab' => 'settings', 'saved' => null], 'layouts/app'), $status);
    }

    private static function email(Request $request): string
    {
        return (string) App::auth()->user($request);
    }
}
