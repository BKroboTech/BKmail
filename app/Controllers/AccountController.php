<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Services\SessionManager;

/** Several mailboxes in one browser session (SPEC §9F): add an account, switch between them. */
final class AccountController
{
    /** GET /account/add */
    public function form(Request $request): Response
    {
        return $this->page(null, '', 200);
    }

    /** POST /account/add */
    public function add(Request $request): Response
    {
        $email = (string) $request->input('email', '');
        $result = App::auth()->addAccount($request, $email, (string) $request->input('password', ''));
        if ($result['status'] === 'ok') {
            return Response::redirect('/');
        }
        $error = match ($result['status']) {
            'locked' => t('login.error.locked', ['time' => AuthController::duration($result['retry'])]),
            'unavailable' => t('login.error.unavailable'),
            'missing' => t('login.error.missing'),
            'limit' => t('accounts.error.limit', ['max' => (string) SessionManager::MAX_ACCOUNTS]),
            default => t('login.error.invalid'),
        };
        $status = match ($result['status']) {
            'locked' => 429,
            'unavailable' => 503,
            default => 422,
        };

        return $this->page($error, mb_substr(trim($email), 0, 191), $status);
    }

    /** POST /account/switch */
    public function switch(Request $request): Response
    {
        App::auth()->switchAccount((string) $request->input('email', ''));

        return Response::redirect('/');
    }

    private function page(?string $error, string $email, int $status): Response
    {
        $domains = App::config()->get('mail.allowed_domains');

        return Response::html(View::render('settings/account_add', [
            'title' => t('accounts.add'),
            'tab' => 'settings',
            'saved' => null,
            'error' => $error,
            'email' => $email,
            'domain' => is_array($domains) && is_string($domains[0] ?? null) ? $domains[0] : '',
        ]), $status);
    }
}
