<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\ClientSession;
use App\Core\Request;
use App\Exceptions\ForbiddenException;

final class ClientCsrfMiddleware
{
    public function __construct(private readonly ClientSession $session)
    {
    }

    public function verify(Request $request): void
    {
        if (!$this->session->verifyCsrf($request->header('X-Csrf-Token'))) {
            throw new ForbiddenException();
        }
    }
}
