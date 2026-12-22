<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Session;
use App\Exceptions\ForbiddenException;

final class CsrfMiddleware
{
    /** Receives the session containing the CSRF token. */
    public function __construct(private readonly Session $session)
    {
    }

    /** Verifies the request CSRF header using a constant-time comparison. */
    public function verify(Request $request): void
    {
        if (!$this->session->verifyCsrf($request->header('X-Csrf-Token'))) {
            throw new ForbiddenException();
        }
    }
}
