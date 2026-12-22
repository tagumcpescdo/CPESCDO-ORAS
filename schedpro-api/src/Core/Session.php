<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    private const IDLE_SECONDS = 1800;
    private const ABSOLUTE_SECONDS = 28800;

    /** Starts a strict, cookie-only PHP session with secure attributes. */
    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('SCHEDPROSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $this->isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        if (!session_start()) {
            throw new \RuntimeException('Unable to start secure session.');
        }
    }

    /** Rotates the session ID and initializes an authenticated session. */
    public function login(int $adminId, string $username, string $fullName, string $role): void
    {
        $this->start();
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Unable to renew secure session.');
        }
        $_SESSION = [
            'admin_id' => $adminId,
            'username' => $username,
            'full_name' => $fullName,
            'role' => $role,
            'created_at' => time(),
            'last_activity' => time(),
            'csrf_token' => bin2hex(random_bytes(32)),
        ];
    }

    /** Checks authentication and enforces the idle and absolute session limits. */
    public function isAuthenticated(): bool
    {
        $this->start();
        if (!isset($_SESSION['admin_id'], $_SESSION['created_at'], $_SESSION['last_activity'])
            || time() - (int)$_SESSION['last_activity'] > self::IDLE_SECONDS
            || time() - (int)$_SESSION['created_at'] > self::ABSOLUTE_SECONDS) {
            if (isset($_SESSION['admin_id'])) {
                $this->destroy();
            }
            return false;
        }
        $_SESSION['last_activity'] = time();
        return true;
    }

    /** Returns the authenticated admin ID. */
    public function adminId(): int
    {
        return (int)($_SESSION['admin_id'] ?? 0);
    }

    /** Returns the authenticated admin username. */
    public function username(): string
    {
        return (string)($_SESSION['username'] ?? '');
    }

    public function fullName(): string
    {
        return (string)($_SESSION['full_name'] ?? '');
    }

    public function role(): string
    {
        return (string)($_SESSION['role'] ?? '');
    }

    /** Refreshes role and profile data after the persisted account has been checked. */
    public function refreshIdentity(string $username, string $fullName, string $role): void
    {
        if (isset($_SESSION['admin_id'])) {
            $_SESSION['username'] = $username;
            $_SESSION['full_name'] = $fullName;
            $_SESSION['role'] = $role;
        }
    }

    /** Returns the current session CSRF token, creating one if needed. */
    public function csrfToken(): string
    {
        $this->start();
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['csrf_token'];
    }

    /** Compares a supplied token with the session token in constant time. */
    public function verifyCsrf(?string $token): bool
    {
        return $token !== null && hash_equals($this->csrfToken(), $token);
    }

    /** Clears session state and expires the session cookie. */
    public function destroy(): void
    {
        $this->start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => (bool)$params['secure'],
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }
        session_destroy();
    }

    private function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }
}
