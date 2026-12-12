<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Tiny router. Patterns use {name} placeholders matching one path segment.
 *
 * Route options:
 *   - csrf: false to skip CSRF verification on POST (token-authenticated endpoints only)
 *   - auth: false for pages open without signing in (the sign-in page); default true
 *
 * @phpstan-type Handler callable|array{0: class-string, 1: string}
 * @phpstan-type Route array{method: string, regex: string, handler: Handler, options: array<string, mixed>}
 * @phpstan-type RouteMatch array{status: int, handler?: Handler, params?: array<string, string>, options?: array<string, mixed>, allow?: list<string>}
 */
final class Router
{
    /** @var list<Route> */
    private array $routes = [];

    /**
     * @param Handler $handler
     * @param array<string, mixed> $options
     */
    public function get(string $pattern, callable|array $handler, array $options = []): void
    {
        $this->add('GET', $pattern, $handler, $options);
    }

    /**
     * @param Handler $handler
     * @param array<string, mixed> $options
     */
    public function post(string $pattern, callable|array $handler, array $options = []): void
    {
        $this->add('POST', $pattern, $handler, $options);
    }

    /**
     * @param Handler $handler
     * @param array<string, mixed> $options
     */
    public function add(string $method, string $pattern, callable|array $handler, array $options = []): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => self::compile($pattern),
            'handler' => $handler,
            'options' => $options + ['csrf' => true, 'auth' => true],
        ];
    }

    /** @return RouteMatch */
    public function match(string $method, string $path): array
    {
        $method = strtoupper($method);
        $allowed = [];
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $m) !== 1) {
                continue;
            }
            $methodMatches = $route['method'] === $method || ($method === 'HEAD' && $route['method'] === 'GET');
            if (!$methodMatches) {
                $allowed[] = $route['method'];
                continue;
            }
            $params = [];
            foreach ($m as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            return [
                'status' => 200,
                'handler' => $route['handler'],
                'params' => $params,
                'options' => $route['options'],
            ];
        }

        return $allowed === []
            ? ['status' => 404]
            : ['status' => 405, 'allow' => array_values(array_unique($allowed))];
    }

    private static function compile(string $pattern): string
    {
        // preg_quote() turns "{name}" into "\{name\}"; replace those with named groups.
        $quoted = preg_quote(Request::normalizePath($pattern), '#');
        $regex = (string) preg_replace_callback(
            '/\\\\\{([a-z_][a-z0-9_]*)\\\\\}/i',
            static fn (array $m): string => '(?P<' . $m[1] . '>[^/]+)',
            $quoted
        );

        return '#^' . $regex . '$#';
    }
}
