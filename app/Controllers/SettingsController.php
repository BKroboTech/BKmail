<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Kernel;
use App\Core\View;
use App\Http\Cookies;
use App\Http\Request;
use App\Http\Response;
use App\Models\UserPrefs;

/**
 * Settings (SPEC §8.6). v0.3.0 brings the appearance section (theme and language);
 * the rest of the screen follows in v0.8.0.
 */
final class SettingsController
{
    public function index(Request $request): Response
    {
        return Response::html(View::render('settings/index', [
            'title' => t('settings.title'),
            'email' => (string) App::auth()->user($request),
            'theme' => App::theme(),
            'tab' => 'settings',
        ], 'layouts/app'));
    }

    /** POST /theme — open to guests too (the sign-in page has a theme button). */
    public function theme(Request $request): Response
    {
        $theme = (string) $request->input('theme');
        $back = (string) $request->input('back', '/');
        if (in_array($theme, UserPrefs::THEMES, true)) {
            Cookies::set(Kernel::THEME_COOKIE, $theme, time() + 365 * 86400, $request->isHttps());
            $email = App::auth()->user($request);
            if ($email !== null) {
                (new UserPrefs(App::db()))->save($email, ['theme' => $theme], [
                    'lang' => App::i18n()->locale(),
                    'theme' => 'auto',
                ]);
            }
        }

        return Response::redirect($back);
    }
}
