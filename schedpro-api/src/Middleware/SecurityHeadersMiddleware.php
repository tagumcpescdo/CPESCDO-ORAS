<?php
declare(strict_types=1);

namespace App\Middleware;

final class SecurityHeadersMiddleware
{
    /** Sends standard browser security headers for the current response. */
    public function apply(): void
    {
        header("Content-Security-Policy: default-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'self'");
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
        if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
        header('Cache-Control: no-store');
    }
}
