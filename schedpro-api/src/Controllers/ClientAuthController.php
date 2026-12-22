<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ClientSession;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\UnauthorizedException;
use App\Exceptions\ValidationException;
use App\Repositories\ClientRepositoryInterface;
use App\Services\ClientAuthService;
use App\Services\ClientEmailChallengeService;
use App\Services\FirebaseIdentityVerifier;
use App\Services\ClientPasswordResetService;

final class ClientAuthController
{
    public function __construct(
        private readonly ClientAuthService $auth,
        private readonly ClientSession $session,
        private readonly ClientRepositoryInterface $clients,
        private readonly ClientPasswordResetService $passwordResets,
        private readonly FirebaseIdentityVerifier $firebaseIdentityVerifier,
        private readonly ClientEmailChallengeService $emailChallenges
    ) {
    }

    public function csrf(): Response { return Response::success(['csrfToken' => $this->session->csrfToken()]); }

    public function register(Request $request): Response
    {
        $input = $request->json();
        if (array_diff(array_keys($input), ['full_name', 'email', 'phone', 'password', 'confirm_password', 'privacy_accepted']) !== []) {
            throw new ValidationException('Invalid registration request.');
        }
        $name = trim(is_string($input['full_name'] ?? null) ? $input['full_name'] : '');
        $email = strtolower(trim(is_string($input['email'] ?? null) ? $input['email'] : ''));
        $phone = trim(is_string($input['phone'] ?? null) ? $input['phone'] : '');
        $password = $input['password'] ?? null;
        if ($name === '' || mb_strlen($name) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254
            || preg_match('/^[0-9+() .-]{7,30}$/', $phone) !== 1
            || !is_string($password) || strlen($password) < 12 || strlen($password) > 200
            || !is_string($input['confirm_password'] ?? null) || !hash_equals($password, $input['confirm_password'])
            || ($input['privacy_accepted'] ?? false) !== true) {
            throw new ValidationException('Check your details, use a password with at least 12 characters, and accept the privacy notice.');
        }
        $passwordHash = $this->auth->prepareRegistration($email, $password);
        $this->emailChallenges->issue($email, 'signup', [
            'full_name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password_hash' => $passwordHash,
        ]);
        return Response::success([
            'verification_required' => true,
            'email' => $email,
        ], 'A verification code has been sent to your email.');
    }

    public function login(Request $request): Response
    {
        $input = $request->json();
        if (array_diff(array_keys($input), ['email', 'password']) !== []
            || !is_string($input['email'] ?? null) || !is_string($input['password'] ?? null)
            || strlen($input['email']) > 254 || strlen($input['password']) > 200) {
            throw new ValidationException('Invalid login request.');
        }
        $email = strtolower(trim($input['email']));
        $client = $this->auth->verifyCredentials($email, $input['password'], $request->ip());
        if ($client === null) {
            throw new UnauthorizedException('Invalid email or password.');
        }
        $this->emailChallenges->issue($client->email(), 'login', ['client_id' => $client->id()]);
        return Response::success([
            'verification_required' => true,
            'email' => $client->email(),
        ], 'A sign-in verification code has been sent to your email.');
    }

    public function googleLogin(Request $request): Response
    {
        $input = $request->json();
        if (array_diff(array_keys($input), ['id_token', 'google_access_token', 'full_name', 'phone', 'privacy_accepted']) !== []
            || !is_string($input['id_token'] ?? null) || trim($input['id_token']) === '' || strlen($input['id_token']) > 8192
            || !is_string($input['google_access_token'] ?? null) || trim($input['google_access_token']) === '' || strlen($input['google_access_token']) > 8192
            || !is_string($input['full_name'] ?? '') || mb_strlen(trim($input['full_name'] ?? '')) > 150
            || !is_string($input['phone'] ?? '') || strlen(trim($input['phone'] ?? '')) > 30
            || !is_bool($input['privacy_accepted'] ?? false)) {
            throw new ValidationException('Invalid Google sign-in request.');
        }

        $identity = $this->firebaseIdentityVerifier->verify(
            trim($input['id_token']),
            trim($input['google_access_token'])
        );
        $name = trim($input['full_name'] ?? '') ?: $identity['name'];
        $phone = trim($input['phone'] ?? '');
        $privacyAccepted = $input['privacy_accepted'] ?? false;
        if ($phone !== '' && preg_match('/^[0-9+() .-]{7,30}$/', $phone) !== 1) {
            throw new ValidationException('Enter a valid phone number.');
        }

        if ($this->auth->requiresGoogleProfile(
            $identity['uid'],
            $identity['email'],
            $name,
            $phone,
            $privacyAccepted
        )) {
            return Response::success([
                'status' => 'profile_required',
                'authenticated' => false,
                'profile' => ['full_name' => $identity['name'], 'email' => $identity['email']],
                'csrfToken' => $this->session->csrfToken(),
            ], 'Add your phone number and accept the privacy notice to finish creating your account.');
        }

        $this->emailChallenges->issue($identity['email'], 'google', [
            'firebase_uid' => $identity['uid'],
            'email' => $identity['email'],
            'full_name' => $name,
            'phone' => $phone,
            'privacy_accepted' => $privacyAccepted,
        ]);
        return Response::success([
            'status' => 'verification_required',
            'verification_required' => true,
            'email' => $identity['email'],
        ], 'A sign-in verification code has been sent to your email.');
    }

    public function verifyEmailCode(Request $request): Response
    {
        $input = $request->json();
        if (array_diff(array_keys($input), ['code']) !== []
            || !is_string($input['code'] ?? null) || preg_match('/^[0-9]{6}$/', $input['code']) !== 1) {
            throw new ValidationException('Enter the 6-digit verification code from your email.');
        }

        $challenge = $this->emailChallenges->verify($input['code']);
        $payload = $challenge['payload'];
        if ($challenge['purpose'] === 'signup'
            && is_string($payload['full_name'] ?? null)
            && is_string($payload['email'] ?? null)
            && is_string($payload['phone'] ?? null)
            && is_string($payload['password_hash'] ?? null)) {
            $client = $this->auth->completeRegistration(
                $payload['full_name'],
                $payload['email'],
                $payload['phone'],
                $payload['password_hash'],
                $request->ip()
            );
        } elseif ($challenge['purpose'] === 'login' && is_int($payload['client_id'] ?? null)) {
            $client = $this->auth->completePasswordLogin($payload['client_id'], $request->ip());
        } elseif ($challenge['purpose'] === 'google'
            && is_string($payload['firebase_uid'] ?? null)
            && is_string($payload['email'] ?? null)
            && is_string($payload['full_name'] ?? null)
            && is_string($payload['phone'] ?? null)
            && is_bool($payload['privacy_accepted'] ?? null)) {
            $client = $this->auth->loginWithGoogle(
                $payload['firebase_uid'],
                $payload['email'],
                $payload['full_name'],
                $payload['phone'],
                $payload['privacy_accepted'],
                $request->ip()
            );
            if ($client === null) {
                throw new ValidationException('Finish your account profile and try signing in again.');
            }
        } else {
            throw new ValidationException('Your verification request is no longer valid. Please start again.');
        }

        return Response::success([
            'authenticated' => true,
            'client' => $client->toArray(),
            'csrfToken' => $this->session->csrfToken(),
        ], 'Email verified. You are signed in.');
    }

    public function resendEmailCode(Request $request): Response
    {
        if (array_keys($request->json()) !== []) {
            throw new ValidationException('Invalid verification-code resend request.');
        }
        $email = $this->emailChallenges->resend();
        return Response::success(['verification_required' => true, 'email' => $email], 'A new verification code has been sent.');
    }

    public function requestPasswordReset(Request $request): Response
    {
        $input = $request->json();
        $email = strtolower(trim(is_string($input['email'] ?? null) ? $input['email'] : ''));
        if (array_diff(array_keys($input), ['email']) !== []
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            throw new ValidationException('Enter a valid signup email address.');
        }

        $localTestMode = $this->passwordResets->request($email, $request->ip());
        $message = $localTestMode
            ? 'Local test mode: create a new password for an existing signup account.'
            : 'If an account exists for that email, a verification code will be sent.';
        return Response::success(['message' => $message, 'localTestMode' => $localTestMode], $message);
    }

    public function completePasswordReset(Request $request): Response
    {
        $input = $request->json();
        $email = strtolower(trim(is_string($input['email'] ?? null) ? $input['email'] : ''));
        $code = $input['code'] ?? null;
        $password = $input['password'] ?? null;
        $confirmation = $input['confirm_password'] ?? null;
        $localTestMode = $this->passwordResets->isLocalTestMode($request->ip());
        if (array_diff(array_keys($input), ['email', 'code', 'password', 'confirm_password']) !== []
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254
            || ($localTestMode
                ? (isset($code) && $code !== '')
                : (!is_string($code) || preg_match('/^[0-9]{6}$/', $code) !== 1))
            || !is_string($password) || strlen($password) < 12 || strlen($password) > 200
            || !is_string($confirmation) || !hash_equals($password, $confirmation)) {
            throw new ValidationException('Enter the signup email and a matching password with at least 12 characters.');
        }

        $this->passwordResets->complete($email, is_string($code) ? $code : '', $password, $request->ip());
        $this->session->destroy();
        return Response::success(['passwordReset' => true], 'Password updated.');
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($request->ip());
        return Response::success(['authenticated' => false], 'Logged out.');
    }

    public function me(): Response
    {
        $authenticated = $this->session->isAuthenticated();
        $client = $authenticated ? $this->clients->findById($this->session->clientId()) : null;
        return Response::success([
            'authenticated' => $client !== null,
            'client' => $client?->toArray(),
            'csrfToken' => $this->session->csrfToken(),
        ]);
    }
}
