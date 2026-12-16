<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Immutable view of the current HTTP request.
 */
final class Request
{
    /** @var array<string, string> */
    private array $params = [];

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, mixed> $cookies
     * @param array<string, mixed> $files like $_FILES
     */
    public function __construct(
        private string $method,
        private string $path,
        private array $query = [],
        private array $post = [],
        private array $server = [],
        private array $cookies = [],
        private array $files = [],
    ) {
        $this->method = strtoupper($method);
        $this->path = self::normalizePath($path);
    }

    public static function fromGlobals(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);

        /** @var array<string, mixed> $get */
        $get = $_GET;
        /** @var array<string, mixed> $post */
        $post = $_POST;
        /** @var array<string, mixed> $server */
        $server = $_SERVER;
        /** @var array<string, mixed> $cookie */
        $cookie = $_COOKIE;
        /** @var array<string, mixed> $files */
        $files = $_FILES;

        return new self(
            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            is_string($path) ? $path : '/',
            $get,
            $post,
            $server,
            $cookie,
            $files,
        );
    }

    /** "/setup/1/" → "/setup/1"; "" → "/". Dot segments are removed. */
    public static function normalizePath(string $path): string
    {
        $segments = [];
        foreach (explode('/', rawurldecode($path)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($segments);
                continue;
            }
            $segments[] = $segment;
        }

        return '/' . implode('/', $segments);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function query(string $key, ?string $default = null): ?string
    {
        $value = $this->query[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    public function input(string $key, ?string $default = null): ?string
    {
        $value = $this->post[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    /** @return list<string> values of a repeated field such as uids[] */
    public function inputList(string $key): array
    {
        $value = $this->post[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, 'is_string'));
    }

    /**
     * Uploaded files of a multiple file field (name="files[]"), errors included.
     *
     * @return list<array{name: string, type: string, tmp: string, size: int, error: int}>
     */
    public function files(string $key): array
    {
        $field = $this->files[$key] ?? null;
        if (!is_array($field) || !isset($field['name'])) {
            return [];
        }
        $names = (array) $field['name'];
        $list = [];
        foreach ($names as $i => $name) {
            $error = (int) (((array) ($field['error'] ?? []))[$i] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $list[] = [
                'name' => is_string($name) ? $name : '',
                'type' => (string) (((array) ($field['type'] ?? []))[$i] ?? ''),
                'tmp' => (string) (((array) ($field['tmp_name'] ?? []))[$i] ?? ''),
                'size' => (int) (((array) ($field['size'] ?? []))[$i] ?? 0),
                'error' => $error,
            ];
        }

        return $list;
    }

    /** True for fetch() calls of the page scripts, which want JSON back. */
    public function wantsJson(): bool
    {
        return str_contains((string) $this->server('HTTP_ACCEPT'), 'application/json');
    }

    public function cookie(string $name): ?string
    {
        $value = $this->cookies[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    public function server(string $key): ?string
    {
        $value = $this->server[$key] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function isHttps(): bool
    {
        $https = strtolower((string) $this->server('HTTPS'));
        if ($https !== '' && $https !== 'off') {
            return true;
        }
        if ($this->server('SERVER_PORT') === '443') {
            return true;
        }

        // Common on shared hosting behind a TLS-terminating proxy.
        return strtolower((string) $this->server('HTTP_X_FORWARDED_PROTO')) === 'https';
    }

    public function host(): string
    {
        $host = (string) ($this->server('HTTP_HOST') ?? 'localhost');

        return preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$|^\[[0-9A-Fa-f:.]+\](:\d{1,5})?$/', $host) === 1 ? strtolower($host) : 'localhost';
    }

    public function baseUrl(): string
    {
        return ($this->isHttps() ? 'https' : 'http') . '://' . $this->host();
    }

    public function ip(): string
    {
        $ip = (string) $this->server('REMOTE_ADDR');

        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
    }

    public function userAgent(): string
    {
        return mb_substr((string) $this->server('HTTP_USER_AGENT'), 0, 255);
    }

    /** @param array<string, string> $params */
    public function withParams(array $params): self
    {
        $clone = clone $this;
        $clone->params = $params;

        return $clone;
    }

    public function param(string $name): ?string
    {
        return $this->params[$name] ?? null;
    }
}
