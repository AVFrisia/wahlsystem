<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Response helpers: redirects and error status codes in one place.
 */
final class Response
{
    public static function redirect(string $location, int $status = 303): never
    {
        header('Location: ' . $location, true, $status);
        exit;
    }

    public static function status(int $status): void
    {
        http_response_code($status);
    }

    public static function securityHeaders(bool $secure): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        // Pages carry ballots and CSRF tokens: nothing here belongs in a cache.
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");

        if ($secure) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }
}
