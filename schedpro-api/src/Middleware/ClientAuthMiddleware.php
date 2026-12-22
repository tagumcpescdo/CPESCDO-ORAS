<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\ClientSession;
use App\Exceptions\UnauthorizedException;

final class ClientAuthMiddleware
{
    public function __construct(private readonly ClientSession $session)
    {
    }

    public function requireClient(): int
    {
        if (!$this->session->isAuthenticated()) {
            throw new UnauthorizedException('Please log in to continue.');
        }
        return $this->session->clientId();
    }
}
