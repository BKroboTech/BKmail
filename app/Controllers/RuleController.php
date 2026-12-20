<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Logger;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Models\Folder;
use App\Models\Rule;
use App\Services\RuleRunner;
use App\Services\RuleStore;

/**
 * Mail rules: list, edit, order, switch on and off, and run once over existing mail (SPEC §9C).
 */
final class RuleController extends MailController
{
    private const FLASH = 'rule_notice';
    private const FORM_ROWS = 3;

    /** GET /settings/rules */
    public function index(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $email = (string) App::auth()->user($request);
            $folders = [];
            foreach ($this->folderList() as $folder) {
                $folders[$folder->path] = $folder->label();
            }

            return $this->page('settings/rules', t('rules.title'), [
                'rules' => (new RuleStore(App::db()))->all($email),
                'folders' => $folders,
                'notice' => Session::flash(self::FLASH),
            ]);
        });
    }

    /** GET /settings/rules/edit?id= */
    public function edit(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $email = (string) App::auth()->user($request);
            $id = (int) $request->query('id', '0');
            $rule = $id > 0 ? (new RuleStore(App::db()))->find($email, $id) : null;
            if ($id > 0 && $rule === null) {
                return Response::redirect('/settings/rules');
            }

            if ($rule === null) {
                return $this->form(0, '', 'all', [], [], false, null);
            }

            return $this->form($rule->id, $rule->name, $rule->match, $rule->conditions, $rule->actions, $rule->stop, null);
        });
    }

    /** POST /settings/rules/save */
    public function save(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $email = (string) App::auth()->user($request);
            $id = (int) $request->input('id', '0');
            $name = trim(mb_substr((string) $request->input('name', ''), 0, Rule::MAX_NAME));
            $match = $request->input('match') === 'any' ? 'any' : 'all';
            $stop = $request->input('stop') === '1';
            $conditions = self::conditions($request);
            $actions = $this->actions($request);
            $error = match (true) {
                $name === '' => 'rules.error.name',
                $conditions === [] => 'rules.error.conditions',
                $actions === [] => 'rules.error.actions',
                default => null,
            };
            if ($error === null) {
                $store = new RuleStore(App::db());
                $saved = $store->save($email, $id, $name, $match, $conditions, $actions, $stop);
                if ($saved === null) {
                    $error = 'rules.error.limit';
                } else {
                    $this->startPosition($email);
                    Session::flash(self::FLASH, 'saved');

                    return Response::redirect('/settings/rules');
                }
            }

            return $this->form($id, $name, $match, $conditions, $actions, $stop, t($error), 422);
        });
    }

    /** POST /settings/rules/toggle|delete|move|apply */
    public function change(Request $request): Response
    {
        return $this->guard($request, function () use ($request): Response {
            $email = (string) App::auth()->user($request);
            $store = new RuleStore(App::db());
            $id = (int) $request->input('id', '0');
            $rule = $store->find($email, $id);
            if ($rule === null) {
                return Response::redirect('/settings/rules');
            }
            $notice = 'saved';
            switch ((string) $request->input('do')) {
                case 'toggle':
                    $store->setEnabled($email, $id, !$rule->enabled);
                    if (!$rule->enabled) {
                        $this->startPosition($email);
                    }
                    break;
                case 'delete':
                    $store->delete($email, $id);
                    $notice = 'deleted';
                    break;
                case 'up':
                case 'down':
                    $store->move($email, $id, $request->input('do') === 'up' ? -1 : 1);
                    break;
                case 'apply':
                    $count = (new RuleRunner(App::db()))->runExisting($rule, App::mail());
                    $notice = 'applied:' . $count;
                    break;
            }
            Session::flash(self::FLASH, $notice);

            return Response::redirect('/settings/rules');
        });
    }

    /** The automatic run starts from the mail that arrives after the first rule was saved. */
    private function startPosition(string $email): void
    {
        $store = new RuleStore(App::db());
        if ($store->nextUid($email) !== null) {
            return;
        }
        foreach ($this->folderList() as $folder) {
            if ($folder->role === 'inbox') {
                $store->setNextUid($email, App::mail()->status($folder->path)['uidnext']);

                return;
            }
        }
    }

    /** @return list<array{field: string, op: string, value: string}> */
    private static function conditions(Request $request): array
    {
        $fields = $request->inputList('cond_field');
        $ops = $request->inputList('cond_op');
        $values = $request->inputList('cond_value');
        $out = [];
        foreach ($fields as $i => $field) {
            $op = $ops[$i] ?? '';
            $value = trim(mb_substr($values[$i] ?? '', 0, Rule::MAX_VALUE));
            if (!in_array($field, Rule::FIELDS, true) || !in_array($op, Rule::OPS, true)) {
                continue;
            }
            if ($field === 'attachment') {
                $out[] = ['field' => 'attachment', 'op' => 'exists', 'value' => ''];
            } elseif ($value !== '' && $op !== 'exists') {
                $out[] = ['field' => $field, 'op' => $op, 'value' => $value];
            }
            if (count($out) >= Rule::MAX_CONDITIONS) {
                break;
            }
        }

        return $out;
    }

    /** @return list<array{type: string, target?: string}> */
    private function actions(Request $request): array
    {
        $out = [];
        $target = (string) $request->input('move_to', '');
        if ($request->input('act_move') === '1' && $target !== '') {
            $folder = $this->folder($target);
            if ($folder !== null && $folder->selectable && $folder->role !== 'inbox') {
                $out[] = ['type' => 'move', 'target' => $folder->path];
            }
        }
        foreach (['read', 'star', 'delete'] as $type) {
            if ($request->input('act_' . $type) === '1') {
                $out[] = ['type' => $type];
            }
        }

        return $out;
    }

    /**
     * @param list<array{field: string, op: string, value: string}> $conditions
     * @param list<array{type: string, target?: string}> $actions
     */
    private function form(int $id, string $name, string $match, array $conditions, array $actions, bool $stop, ?string $error, int $status = 200): Response
    {
        $rows = $conditions;
        while (count($rows) < min(Rule::MAX_CONDITIONS, max(self::FORM_ROWS, count($conditions) + 1))) {
            $rows[] = ['field' => 'from', 'op' => 'contains', 'value' => ''];
        }
        $targets = array_values(array_filter($this->folderList(), static fn (Folder $f): bool => $f->selectable && $f->role !== 'inbox'));
        $chosen = ['move' => null, 'read' => false, 'star' => false, 'delete' => false];
        foreach ($actions as $action) {
            $chosen[$action['type']] = $action['type'] === 'move' ? ($action['target'] ?? '') : true;
        }

        return $this->page('settings/rule_form', t($id > 0 ? 'rules.edit' : 'rules.new'), [
            'id' => $id, 'name' => $name, 'match' => $match, 'rows' => $rows, 'stop' => $stop,
            'chosen' => $chosen, 'targets' => $targets, 'error' => $error,
        ], $status);
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, string $title, array $data, int $status = 200): Response
    {
        return Response::html(View::render($view, $data + ['title' => $title, 'tab' => 'settings', 'saved' => null], 'layouts/app'), $status);
    }
}
