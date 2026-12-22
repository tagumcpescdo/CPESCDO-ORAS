<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\DTO\LoginRequest;
use App\Exceptions\UnauthorizedException;
use App\Services\AuthService;

final class AuthController
{
    /** Receives auth and session services used by auth actions. */
    public function __construct(
        private readonly AuthService $auth,
        private readonly Session $session
    ) {
    }

    /** Returns or creates the current session CSRF token. */
    public function csrf(): Response
    {
        return Response::success(['csrfToken' => $this->session->csrfToken()]);
    }

    /** Verifies credentials and returns the authenticated session state. */
    public function login(Request $request): Response
    {
        $credentials = LoginRequest::fromArray($request->json());
        if (!$this->auth->login($credentials->username(), $credentials->password(), $request->ip())) {
            throw new UnauthorizedException('Invalid username or password.');
        }
        return Response::success([
            'authenticated' => true,
            'username' => $this->session->username(),
            'fullName' => $this->session->fullName(),
            'role' => $this->session->role(),
            'csrfToken' => $this->session->csrfToken(),
        ], 'Logged in.');
    }

    /** Audits and destroys the authenticated session. */
    public function logout(Request $request): Response
    {
        $this->auth->logout($request->ip());
        return Response::success(['authenticated' => false], 'Logged out.');
    }

    /** Returns whether the current browser session is authenticated. */
    public function me(): Response
    {
        $admin = $this->auth->currentAdmin();
        $authenticated = $admin !== null;
        return Response::success([
            'authenticated' => $authenticated,
            'username' => $admin?->username(),
            'fullName' => $admin?->fullName(),
            'role' => $admin?->role(),
            'csrfToken' => $this->session->csrfToken(),
        ]);
    }
}
