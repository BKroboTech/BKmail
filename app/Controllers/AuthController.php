<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\View;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Services\Authenticator;

/**
 * Sign-in page, sign-in and sign-out (SPEC §5, §8.1).
 */
final class AuthController
{
    public function show(Request $request): Response
    {
        if (App::auth()->user($request) !== null) {
            return Response::redirect('/');
        }
        $notice = Session::flash(Authenticator::NOTICE_FLASH);

        return $this->page([
            'notice' => in_array($notice, ['logged_out', 'timeout', 'mail_auth'], true) ? t('login.notice.' . $notice) : null,
        ]);
    }

    public function login(Request $request): Response
    {
        if (App::auth()->user($request) !== null) {
            return Response::redirect('/');
        }
        $email = (string) $request->input('email', '');
        $remember = $request->input('remember') === '1';
        $result = App::auth()->attempt($request, $email, (string) $request->input('password', ''), $remember);
        if ($result['status'] === 'ok') {
            return Response::redirect('/');
        }

        $status = match ($result['status']) {
            'locked' => 429,
            'unavailable' => 503,
            default => 422,
        };
        $error = match ($result['status']) {
            'locked' => t('login.error.locked', ['time' => self::duration($result['retry'])]),
            'unavailable' => t('login.error.unavailable'),
            'missing' => t('login.error.missing'),
            default => t('login.error.invalid'),
        };

        return $this->page([
            'email' => mb_substr(trim($email), 0, 191),
            'remember' => $remember,
            'error' => $error,
            'retry' => $result['status'] === 'locked' ? $result['retry'] : 0,
        ], $status);
    }

    public function logout(Request $request): Response
    {
        $next = App::auth()->logout($request);

        return Response::redirect($next === null ? '/login' : '/');
    }

    /** "4:05" style minutes and seconds. */
    public static function duration(int $seconds): string
    {
        $seconds = max(0, $seconds);

        return intdiv($seconds, 60) . ':' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
    }

    /** @param array<string, mixed> $data */
    private function page(array $data, int $status = 200): Response
    {
        $domains = App::config()->get('mail.allowed_domains');
        $domain = is_array($domains) && is_string($domains[0] ?? null) ? $domains[0] : '';

        return Response::html(View::render('auth/login', $data + [
            'title' => t('login.submit'),
            'email' => '',
            'remember' => false,
            'error' => null,
            'notice' => null,
            'retry' => 0,
            'domain' => $domain,
        ], 'layouts/auth'), $status);
    }
}
