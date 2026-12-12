<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Http\Response;

/**
 * Keeps the cookies a browser would send back between requests in a test.
 */
final class CookieJar
{
    /** @var array<string, string> */
    public array $cookies = [];

    public function take(Response $response): Response
    {
        foreach ($response->cookies() as $cookie) {
            if ($cookie['expires'] === 1 || $cookie['value'] === '') {
                unset($this->cookies[$cookie['name']]);
            } else {
                $this->cookies[$cookie['name']] = $cookie['value'];
            }
        }

        return $response;
    }

    /** Closing the browser drops cookies without an expiry date. */
    public function forgetSessionCookies(string ...$names): void
    {
        foreach ($names as $name) {
            unset($this->cookies[$name]);
        }
    }
}
