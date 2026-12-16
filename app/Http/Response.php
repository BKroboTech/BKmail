<?php

declare(strict_types=1);

namespace App\Http;

/**
 * HTTP response value object.
 *
 * @phpstan-import-type Cookie from Cookies
 */
final class Response
{
    /** @var list<Cookie> */
    private array $cookies = [];

    /** @param array<string, string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function text(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(
            (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }

    /** Local redirects only: an absolute or protocol-relative URL is replaced by "/". */
    public static function redirect(string $location, int $status = 303): self
    {
        // Control characters are refused too: browsers drop tabs, and withHeader() drops
        // CR/LF, either of which would turn "/\t/host" into the external "//host".
        if (!str_starts_with($location, '/') || str_starts_with($location, '//') || preg_match('#[\\\\\x00-\x1F\x7F]#', $location) === 1) {
            $location = '/';
        }

        return new self('', $status, ['Location' => $location]);
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[$name] = str_replace(["\r", "\n"], '', $value);

        return $clone;
    }

    /** @param Cookie $cookie */
    public function withCookie(array $cookie): self
    {
        $clone = clone $this;
        $clone->cookies[] = $cookie;

        return $clone;
    }

    /** @return list<Cookie> */
    public function cookies(): array
    {
        return $this->cookies;
    }

    /** Value of a cookie set on this response, by its full name. */
    public function cookie(string $name): ?string
    {
        $value = null;
        foreach ($this->cookies as $cookie) {
            if ($cookie['name'] === $name) {
                $value = $cookie['value'];
            }
        }

        return $value;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function header(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(bool $withBody = true): void
    {
        if (!headers_sent()) {
            header_remove('X-Powered-By');
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
            foreach ($this->cookies as $cookie) {
                setcookie($cookie['name'], $cookie['value'], [
                    'expires' => $cookie['expires'],
                    'path' => '/',
                    'secure' => $cookie['secure'],
                    'httponly' => true,
                    'samesite' => 'Strict',
                ]);
            }
        }
        if ($withBody) {
            echo $this->body;
        }
    }
}
