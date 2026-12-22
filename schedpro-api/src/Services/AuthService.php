<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\AdminRepositoryInterface;
use App\Repositories\AuditLogRepositoryInterface;
use App\Repositories\LoginAttemptRepositoryInterface;
use App\Core\Session;
use App\Models\Admin;

final class AuthService
{
    private const DUMMY_BCRYPT_HASH = '$2y$12$GIt2Zdn6vzzHodWj29QjV.k6T6xOlByduOrMGXr4/HeJtspExwsDa';
    private const DUMMY_ARGON2ID_HASH = '$argon2id$v=19$m=65536,t=4,p=1$TE52aGpuMkZ6YmhjMFREaA$fi6kfRaGU19fnPI08bAlN/BxYwRCQkE85A6qeKKHJtM';

    /** Receives admin, lockout, audit, and session collaborators. */
    public function __construct(
        private readonly AdminRepositoryInterface $admins,
        private readonly LoginAttemptRepositoryInterface $attempts,
        private readonly AuditLogRepositoryInterface $auditLog,
        private readonly Session $session
    ) {
    }

    /** Verifies credentials and records lockout and audit state. */
    public function login(string $username, string $password, string $ip): bool
    {
        $admin = $this->admins->findByUsername($username);
        $usernameMatches = hash_equals(
            $admin === null ? hash('sha256', 'schedpro-invalid-admin') : hash('sha256', $admin->username()),
            hash('sha256', $username)
        );
        $hash = $admin?->passwordHash() ?? $this->dummyPasswordHash();
        $passwordMatches = password_verify($password, $hash);
        $locked = $this->attempts->isLocked($username, $ip);
        if (!$usernameMatches || !$passwordMatches || $locked || $admin === null || !$admin->isActive()) {
            if (!$locked) {
                $this->attempts->recordFailure($username, $ip);
            }
            $this->auditLog->record($admin?->id(), 'login.failure', null, $ip);
            usleep(300000);
            return false;
        }

        $algorithm = $this->passwordAlgorithm();
        $options = $algorithm === PASSWORD_BCRYPT ? ['cost' => 12] : [];
        if (password_needs_rehash($admin->passwordHash(), $algorithm, $options)) {
            $this->admins->updatePasswordHash($admin->id(), password_hash($password, $algorithm, $options));
        }
        $this->attempts->clear($username, $ip);
        $this->auditLog->record($admin->id(), 'login.success', null, $ip);
        $this->session->login($admin->id(), $admin->username(), $admin->fullName(), $admin->role());
        return true;
    }

    /** Revalidates the current account and refreshes the session identity. */
    public function currentAdmin(): ?Admin
    {
        if (!$this->session->isAuthenticated()) {
            return null;
        }
        $admin = $this->admins->findById($this->session->adminId());
        if ($admin === null || !$admin->isActive()) {
            $this->session->destroy();
            return null;
        }
        $this->session->refreshIdentity($admin->username(), $admin->fullName(), $admin->role());
        return $admin;
    }

    /** Audits and destroys the current admin session. */
    public function logout(string $ip): void
    {
        $this->auditLog->record($this->session->adminId(), 'logout', null, $ip);
        $this->session->destroy();
    }

    private function passwordAlgorithm(): string|int
    {
        return defined('PASSWORD_ARGON2ID') ? constant('PASSWORD_ARGON2ID') : PASSWORD_BCRYPT;
    }

    private function dummyPasswordHash(): string
    {
        return defined('PASSWORD_ARGON2ID') ? self::DUMMY_ARGON2ID_HASH : self::DUMMY_BCRYPT_HASH;
    }
}
