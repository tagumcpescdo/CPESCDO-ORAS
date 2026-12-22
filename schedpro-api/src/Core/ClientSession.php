<?php
declare(strict_types=1);

namespace App\Core;

final class ClientSession
{
    private const IDLE_SECONDS = 1800;
    private const ABSOLUTE_SECONDS = 28800;

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (session_name() !== 'SCHEDPROCLIENT') {
                session_write_close();
            } else {
                return;
            }
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('SCHEDPROCLIENT');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        if (!session_start()) {
            throw new \RuntimeException('Unable to start secure client session.');
        }
    }

    public function login(int $clientId, string $email): void
    {
        $this->start();
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Unable to renew secure client session.');
        }
        $_SESSION = [
            'client_id' => $clientId,
            'client_email' => $email,
            'created_at' => time(),
            'last_activity' => time(),
            'email_verified' => true,
            'csrf_token' => bin2hex(random_bytes(32)),
        ];
    }

    public function isAuthenticated(): bool
    {
        $this->start();
        if (!isset($_SESSION['client_id'], $_SESSION['created_at'], $_SESSION['last_activity'], $_SESSION['email_verified'])
            || $_SESSION['email_verified'] !== true
            || time() - (int)$_SESSION['last_activity'] > self::IDLE_SECONDS
            || time() - (int)$_SESSION['created_at'] > self::ABSOLUTE_SECONDS) {
            if (isset($_SESSION['client_id'])) {
                $this->destroy();
            }
            return false;
        }
        $_SESSION['last_activity'] = time();
        return true;
    }

    public function clientId(): int
    {
        return (int)($_SESSION['client_id'] ?? 0);
    }

    public function email(): string
    {
        return (string)($_SESSION['client_email'] ?? '');
    }

    public function csrfToken(): string
    {
        $this->start();
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['csrf_token'];
    }

    public function verifyCsrf(?string $token): bool
    {
        return $token !== null && hash_equals($this->csrfToken(), $token);
    }

    /** Stores a short-lived, unauthenticated email-code challenge in the server-side session. */
    public function setPendingAuthChallenge(array $challenge): void
    {
        $this->start();
        if (isset($_SESSION['client_id']) && !session_regenerate_id(true)) {
            throw new \RuntimeException('Unable to renew secure client session.');
        }
        unset($_SESSION['client_id'], $_SESSION['client_email'], $_SESSION['created_at'], $_SESSION['last_activity'], $_SESSION['email_verified']);
        $_SESSION['pending_auth_challenge'] = $challenge;
    }

    /** @return array<string, mixed>|null */
    public function pendingAuthChallenge(): ?array
    {
        $this->start();
        $challenge = $_SESSION['pending_auth_challenge'] ?? null;
        return is_array($challenge) ? $challenge : null;
    }

    public function clearPendingAuthChallenge(): void
    {
        $this->start();
        unset($_SESSION['pending_auth_challenge']);
    }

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
}
