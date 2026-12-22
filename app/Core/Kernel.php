<?php

declare(strict_types=1);

namespace App\Core;

use App\Controllers\CalendarAccountController;
use App\Http\Cookies;
use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Http\SecurityHeaders;
use App\Models\UserPrefs;
use App\Services\SessionManager;
use App\Http\Session;
use App\Setup\SetupController;
use Closure;
use Throwable;

/**
 * Request lifecycle: session → setup gate → schema update → routing → CSRF
 * → sign-in check → controller → cookies and security headers. Errors are logged and shown as a translated
 * page without technical details (SPEC §5).
 */
final class Kernel
{
    public const LANG_COOKIE = 'bkm_lang';
    public const THEME_COOKIE = 'bkm_theme';

    /** @var Closure(): SetupController */
    private Closure $setupFactory;

    /** @param (Closure(): SetupController)|null $setupFactory */
    public function __construct(private Router $router, ?Closure $setupFactory = null)
    {
        $this->setupFactory = $setupFactory ?? static fn (): SetupController => new SetupController();
    }

    public function handle(Request $request): Response
    {
        App::setRequest($request);
        App::resetAuth();
        SessionManager::resetRequest();
        Cookies::drain();
        // Google's redirect comes from another site without the Strict cookies; starting a
        // session here would replace the signed-in one (SPEC §9I).
        if ($request->path() === CalendarAccountController::CALLBACK && !$request->isPost()) {
            $this->applyLocale($request);

            return SecurityHeaders::apply(CalendarAccountController::bounce($request), $request->isHttps());
        }
        try {
            Session::start($request->isHttps());
            try {
                $response = $this->dispatch($request);
            } finally {
                App::closeMail();
            }
        } catch (Throwable $e) {
            Logger::error(get_class($e) . ': ' . $e->getMessage(), [
                'file' => basename($e->getFile()) . ':' . $e->getLine(),
                'path' => $request->path(),
            ]);
            $response = $this->error(500);
        }

        foreach (Cookies::drain() as $cookie) {
            $response = $response->withCookie($cookie);
        }

        return SecurityHeaders::apply($response, $request->isHttps());
    }

    public static function isSetupPath(string $path): bool
    {
        return $path === '/setup' || str_starts_with($path, '/setup/');
    }

    private function dispatch(Request $request): Response
    {
        $path = $request->path();
        if (!Paths::isInstalled()) {
            $this->applyLocale($request);
            if (!self::isSetupPath($path)) {
                return Response::redirect('/setup');
            }

            return ($this->setupFactory)()->handle($request);
        }
        $this->applyLocale($request);
        if (self::isSetupPath($path)) {
            return $this->error(404);
        }
        SchemaUpdater::ensureCurrent(static fn (): Database => App::db());

        $match = $this->router->match($request->method(), $path);
        if ($match['status'] === 404) {
            return $this->error(404);
        }
        if ($match['status'] === 405) {
            return $this->error(405)->withHeader('Allow', implode(', ', $match['allow'] ?? []));
        }

        $options = $match['options'] ?? [];
        $request = $request->withParams($match['params'] ?? []);
        App::setRequest($request);

        if ($request->isPost() && ($options['csrf'] ?? true) !== false && !Csrf::verifyRequest($request)) {
            return $this->error(419);
        }
        if (($options['auth'] ?? true) !== false) {
            $email = App::auth()->user($request);
            if ($email === null) {
                return Response::redirect('/login');
            }
            $this->applyUserPrefs($request, $email);
        }

        $handler = $match['handler'] ?? null;
        if (is_array($handler)) {
            [$class, $method] = $handler;
            $handler = [new $class(), $method];
        }
        $result = is_callable($handler) ? $handler($request) : null;

        return $result instanceof Response ? $result : $this->error(500);
    }

    /**
     * A signed-in user's saved language and theme. Choosing a language with ?lang=
     * saves it for the mailbox.
     */
    private function applyUserPrefs(Request $request, string $email): void
    {
        $store = new UserPrefs(App::db());
        $chosen = $request->query('lang');
        if (I18n::isSupported($chosen)) {
            $store->save($email, ['lang' => (string) $chosen], ['lang' => (string) $chosen, 'theme' => App::theme()]);
        }
        $prefs = $store->get($email);
        if ($prefs === null) {
            return;
        }
        App::i18n()->setLocale($prefs['lang']);
        App::setTheme($prefs['theme']);
    }

    /** Guest language: ?lang= → cookie → configured default → Turkish. Guest theme: cookie. */
    private function applyLocale(Request $request): void
    {
        App::setTheme((string) $request->cookie(Cookies::name(self::THEME_COOKIE, $request->isHttps())));
        $chosen = $request->query('lang');
        $saved = $request->cookie(Cookies::name(self::LANG_COOKIE, $request->isHttps()));
        foreach ([$chosen, $saved, App::config()->string('app.lang', I18n::FALLBACK)] as $locale) {
            if (I18n::isSupported($locale)) {
                App::i18n()->setLocale((string) $locale);
                break;
            }
        }
        if (I18n::isSupported($chosen) && $chosen !== $saved) {
            Cookies::set(self::LANG_COOKIE, (string) $chosen, time() + 365 * 86400, $request->isHttps());
        }
    }

    public function error(int $status): Response
    {
        $key = in_array($status, [404, 405, 419, 500], true) ? (string) $status : '500';
        try {
            $html = View::render('errors/error', [
                'title' => t('error.' . $key . '.title'),
                'message' => t('error.' . $key . '.message'),
                'status' => $status,
            ]);
        } catch (Throwable $e) {
            Logger::error('Error page failed: ' . $e->getMessage());
            $html = '<!doctype html><title>Error</title><p>Error ' . $status . '</p>';
        }

        return Response::html($html, $status);
    }
}
