<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Security headers on every dynamic response (SPEC §6): strict CSP with
 * first-party resources only (no inline script), no framing, no referrer.
 */
final class SecurityHeaders
{
    public const CSP = "default-src 'self'; "
        . "script-src 'self'; "
        . "style-src 'self'; "
        . "img-src 'self' data: blob:; "
        . "font-src 'self'; "
        . "connect-src 'self'; "
        . "manifest-src 'self'; "
        . "worker-src 'self'; "
        . "frame-src 'self'; "
        . "object-src 'none'; "
        . "base-uri 'none'; "
        . "form-action 'self'; "
        . "frame-ancestors 'none'";

    public const PERMISSIONS = 'camera=(), microphone=(), geolocation=(), payment=(), usb=()';

    public static function apply(Response $response, bool $https): Response
    {
        if ($response->header('Content-Security-Policy') === null) {
            $response = $response->withHeader('Content-Security-Policy', self::CSP);
        }
        $response = $response
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', $response->header('X-Frame-Options') === 'SAMEORIGIN' ? 'SAMEORIGIN' : 'DENY')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('Permissions-Policy', self::PERMISSIONS)
            ->withHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->withHeader('Cross-Origin-Resource-Policy', 'same-origin');

        if ($https) {
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        if ($response->header('Cache-Control') === null) {
            // Pages may contain mail data: never store them in shared caches.
            $response = $response->withHeader('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
