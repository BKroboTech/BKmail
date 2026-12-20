<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Services\TemplateStore;

/** Reply templates: list, edit, delete (SPEC §9D). They are inserted from the compose screen. */
final class TemplateController
{
    private const FLASH = 'template_notice';

    /** GET /settings/templates */
    public function index(Request $request): Response
    {
        $email = self::email($request);

        return $this->page('settings/templates', t('templates.title'), [
            'templates' => (new TemplateStore(App::db()))->all($email),
            'notice' => Session::flash(self::FLASH),
        ]);
    }

    /** GET /settings/templates/edit?id= */
    public function edit(Request $request): Response
    {
        $email = self::email($request);
        $id = (int) $request->query('id', '0');
        $template = $id > 0 ? (new TemplateStore(App::db()))->find($email, $id) : null;
        if ($id > 0 && $template === null) {
            return Response::redirect('/settings/templates');
        }

        return $this->form($template['id'] ?? 0, $template['name'] ?? '', $template['body'] ?? '', null);
    }

    /** POST /settings/templates/save */
    public function save(Request $request): Response
    {
        $email = self::email($request);
        $id = (int) $request->input('id', '0');
        $name = trim(mb_substr((string) $request->input('name', ''), 0, TemplateStore::MAX_NAME));
        $body = trim(str_replace("\r\n", "\n", mb_substr((string) $request->input('body', ''), 0, TemplateStore::MAX_BODY)));
        if ($name === '' || $body === '') {
            return $this->form($id, $name, $body, t($name === '' ? 'templates.error.name' : 'templates.error.body'), 422);
        }
        if ((new TemplateStore(App::db()))->save($email, $id, $name, $body) === null) {
            return $this->form($id, $name, $body, t('templates.error.limit'), 422);
        }
        Session::flash(self::FLASH, 'saved');

        return Response::redirect('/settings/templates');
    }

    /** POST /settings/templates/delete */
    public function delete(Request $request): Response
    {
        (new TemplateStore(App::db()))->delete(self::email($request), (int) $request->input('id', '0'));
        Session::flash(self::FLASH, 'deleted');

        return Response::redirect('/settings/templates');
    }

    private function form(int $id, string $name, string $body, ?string $error, int $status = 200): Response
    {
        return $this->page('settings/template_form', t($id > 0 ? 'templates.edit' : 'templates.new'), ['id' => $id, 'name' => $name, 'body' => $body, 'error' => $error], $status);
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
