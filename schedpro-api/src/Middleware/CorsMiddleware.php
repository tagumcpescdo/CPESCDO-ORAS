<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Request;
use App\Exceptions\ForbiddenException;

final class CorsMiddleware
{
    /** Receives the exact allowed browser origin. */
    public function __construct(private readonly Config $config)
    {
    }

    /** Adds strict CORS headers or handles an OPTIONS preflight. */
    public function apply(Request $request): bool
    {
        $origin = $request->header('Origin');
        if ($origin !== null) {
            if (!$this->isAllowedOrigin($origin)) {
                throw new ForbiddenException('Origin is not allowed.');
            }
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Credentials: true');
            header('Vary: Origin');
        }
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
        if ($request->method() === 'OPTIONS') {
            http_response_code(204);
            return true;
        }
        return false;
    }

    private function isAllowedOrigin(string $origin): bool
    {
        if (hash_equals($this->config->get('APP_ALLOWED_ORIGIN'), $origin)) {
            return true;
        }
        $additionalOrigins = array_filter(
            array_map('trim', explode(',', $this->config->getOr('APP_ALLOWED_ORIGINS', ''))),
            static fn(string $allowedOrigin): bool => $allowedOrigin !== ''
        );
        foreach ($additionalOrigins as $allowedOrigin) {
            if (hash_equals($allowedOrigin, $origin)) {
                return true;
            }
        }
        if ($this->config->getOr('APP_ENV', 'production') !== 'development') {
            return false;
        }

        $parts = parse_url($origin);
        if (!is_array($parts)
            || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['path'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            return false;
        }

        $host = strtolower(trim((string)($parts['host'] ?? ''), '[]'));
        return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }
}
