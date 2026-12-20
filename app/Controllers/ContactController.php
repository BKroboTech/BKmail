<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Services\ContactStore;

/** The address book: list, edit, delete (SPEC §9E). Its entries also fill the compose suggestions. */
final class ContactController
{
    private const FLASH = 'contact_notice';

    /** GET /settings/contacts */
    public function index(Request $request): Response
    {
        return $this->page('settings/contacts', t('contacts.title'), [
            'contacts' => (new ContactStore(App::db()))->all(self::email($request)),
            'notice' => Session::flash(self::FLASH),
        ]);
    }

    /** GET /settings/contacts/edit?id= */
    public function edit(Request $request): Response
    {
        $id = (int) $request->query('id', '0');
        $contact = $id > 0 ? (new ContactStore(App::db()))->find(self::email($request), $id) : null;
        if ($id > 0 && $contact === null) {
            return Response::redirect('/settings/contacts');
        }

        return $this->form($contact['id'] ?? 0, $contact['name'] ?? '', $contact['address'] ?? '', $contact['note'] ?? '', null);
    }

    /** POST /settings/contacts/save */
    public function save(Request $request): Response
    {
        $id = (int) $request->input('id', '0');
        $name = trim(mb_substr((string) $request->input('name', ''), 0, ContactStore::MAX_NAME));
        $address = trim(mb_substr((string) $request->input('address', ''), 0, 190));
        $note = trim(mb_substr((string) $request->input('note', ''), 0, ContactStore::MAX_NOTE));
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return $this->form($id, $name, $address, $note, t('contacts.error.address'), 422);
        }
        if ((new ContactStore(App::db()))->save(self::email($request), $id, $name !== '' ? $name : $address, $address, $note) === null) {
            return $this->form($id, $name, $address, $note, t('contacts.error.limit'), 422);
        }
        Session::flash(self::FLASH, 'saved');

        return Response::redirect('/settings/contacts');
    }

    /** POST /settings/contacts/delete */
    public function delete(Request $request): Response
    {
        (new ContactStore(App::db()))->delete(self::email($request), (int) $request->input('id', '0'));
        Session::flash(self::FLASH, 'deleted');

        return Response::redirect('/settings/contacts');
    }

    private function form(int $id, string $name, string $address, string $note, ?string $error, int $status = 200): Response
    {
        return $this->page('settings/contact_form', t($id > 0 ? 'contacts.edit' : 'contacts.new'), ['id' => $id, 'name' => $name, 'address' => $address, 'note' => $note, 'error' => $error], $status);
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
