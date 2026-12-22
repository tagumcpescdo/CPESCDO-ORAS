<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Session;
use App\Exceptions\ForbiddenException;
use App\Exceptions\UnauthorizedException;
use App\Repositories\AdminRepositoryInterface;

final class AdminAuthMiddleware
{
    public function __construct(
        private readonly Session $session,
        private readonly AdminRepositoryInterface $admins
    ) {
    }

    public function requireAdmin(): int
    {
        $adminId = $this->authenticatedAdminId();
        if ($adminId === null) {
            throw new UnauthorizedException();
        }
        return $adminId;
    }

    public function requireSuperadmin(): int
    {
        $adminId = $this->requireAdmin();
        if ($this->session->role() !== 'superadmin') {
            throw new ForbiddenException('Only the superadmin can manage admin accounts.');
        }
        return $adminId;
    }

    /** Returns the current admin ID, or null when no admin session is present. */
    public function authenticatedAdminId(): ?int
    {
        if (!$this->session->isAuthenticated()) {
            return null;
        }
        $admin = $this->admins->findById($this->session->adminId());
        if ($admin === null || !$admin->isActive()) {
            $this->session->destroy();
            throw new UnauthorizedException();
        }
        $this->session->refreshIdentity($admin->username(), $admin->fullName(), $admin->role());
        return $admin->id();
    }
}
