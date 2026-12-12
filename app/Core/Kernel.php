<?php

declare(strict_types=1);

namespace App\Core;

use App\Http\Csrf;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Http\SecurityHeaders;
use App\Http\Session;
use App\Setup\SetupController;
use Closure;
use Throwable;

/**
 * Request lifecycle: session → setup gate → schema update → routing → CSRF
 * → controller → security headers. Errors are logged and shown as a translated
 * page without technical details (SPEC §5).
 */
final class Kernel
{
    public const LANG_COOKIE = 'bkm_lang';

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
        try {
            Session::start($request->isHttps());
            $response = $this->dispatch($request);
        } catch (Throwable $e) {
            Logger::error(get_class($e) . ': ' . $e->getMessage(), [
                'file' => basename($e->getFile()) . ':' . $e->getLine(),
                'path' => $request->path(),
            ]);
            $response = $this->error(500);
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

        $handler = $match['handler'] ?? null;
        if (is_array($handler)) {
            [$class, $method] = $handler;
            $handler = [new $class(), $method];
        }
        $result = is_callable($handler) ? $handler($request) : null;

        return $result instanceof Response ? $result : $this->error(500);
    }

    /** Guest language: ?lang= → cookie → configured default → Turkish. */
    private function applyLocale(Request $request): void
    {
        $chosen = $request->query('lang');
        foreach ([$chosen, $request->cookie(self::LANG_COOKIE), App::config()->string('app.lang', I18n::FALLBACK)] as $locale) {
            if (I18n::isSupported($locale)) {
                App::i18n()->setLocale((string) $locale);
                break;
            }
        }
        if (I18n::isSupported($chosen) && $chosen !== $request->cookie(self::LANG_COOKIE) && !headers_sent()) {
            setcookie(self::LANG_COOKIE, (string) $chosen, [
                'expires' => time() + 365 * 86400,
                'path' => '/',
                'secure' => $request->isHttps(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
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
