<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Session;
use App\Exceptions\UnauthorizedException;

final class AuthMiddleware
{
    /** Receives the session used to authorize admin-only routes. */
    public function __construct(private readonly Session $session)
    {
    }

    /** Requires a valid admin session and returns its identity. */
    public function requireAdmin(): int
    {
        if (!$this->session->isAuthenticated()) {
            throw new UnauthorizedException();
        }
        return $this->session->adminId();
    }
}
