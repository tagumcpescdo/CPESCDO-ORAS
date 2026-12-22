<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Exceptions\AppException;
use App\Exceptions\UnauthorizedException;
use Closure;

final class FirebaseIdentityVerifier
{
    private ?Closure $request;
    private ?Closure $googleRequest;

    /**
     * The optional request callback keeps Firebase verification testable without network access.
     * @param null|Closure(string, string): array{status:int, body:array<string, mixed>} $request
     * @param null|Closure(string, string): array{status:int, body:array<string, mixed>} $googleRequest
     */
    public function __construct(
        private readonly Config $config,
        ?Closure $request = null,
        ?Closure $googleRequest = null
    ) {
        $this->request = $request;
        $this->googleRequest = $googleRequest;
    }

    /** @return array{uid:string, email:string, name:string} */
    public function verify(string $idToken, ?string $googleAccessToken = null): array
    {
        $apiKey = $this->config->getOr('FIREBASE_WEB_API_KEY', '');
        if ($apiKey === '') {
            throw new AppException('Google sign-in is not configured on the server.', 503);
        }
        $result = $this->request !== null
            ? ($this->request)($apiKey, $idToken)
            : $this->lookup($apiKey, $idToken);
        $status = $result['status'];
        $body = $result['body'];

        if ($status !== 200) {
            $errorMessage = is_array($body['error'] ?? null) ? (string)($body['error']['message'] ?? '') : '';
            if ($status === 400 && preg_match('/INVALID_ID_TOKEN|TOKEN_EXPIRED|USER_DISABLED|USER_NOT_FOUND|INVALID_LOGIN_CREDENTIALS/', $errorMessage) === 1) {
                throw new UnauthorizedException('Your Google sign-in has expired or is invalid. Please try again.');
            }
            throw new AppException('Google sign-in is temporarily unavailable.', 503);
        }

        $user = $body['users'][0] ?? null;
        $providers = is_array($user) && is_array($user['providerUserInfo'] ?? null) ? $user['providerUserInfo'] : [];
        $hasGoogleProvider = count(array_filter(
            $providers,
            static fn(mixed $provider): bool => is_array($provider) && ($provider['providerId'] ?? null) === 'google.com'
        )) > 0;
        $uid = is_array($user) && is_string($user['localId'] ?? null) ? $user['localId'] : '';
        $email = is_array($user) && is_string($user['email'] ?? null) ? strtolower(trim($user['email'])) : '';
        $name = is_array($user) && is_string($user['displayName'] ?? null) ? trim($user['displayName']) : '';

        if ($uid === '' || !$hasGoogleProvider) {
            throw new UnauthorizedException('Firebase could not confirm this account is signed in with Google. Choose a Google account and try again.');
        }

        if ($googleAccessToken !== null && $googleAccessToken !== '') {
            $googleResult = $this->googleRequest !== null
                ? ($this->googleRequest)($apiKey, $googleAccessToken)
                : $this->signInWithGoogleAccessToken($apiKey, $googleAccessToken);
            if ($googleResult['status'] !== 200) {
                if ($googleResult['status'] === 400) {
                    throw new UnauthorizedException('Google could not verify this sign-in. Choose your account again and accept the requested permissions.');
                }
                throw new AppException('Google sign-in is temporarily unavailable.', 503);
            }

            $googleUser = $googleResult['body'];
            $googleUid = is_string($googleUser['localId'] ?? null) ? $googleUser['localId'] : '';
            if (($googleUser['providerId'] ?? null) !== 'google.com' || $googleUid !== $uid) {
                throw new UnauthorizedException('The Google account does not match the Firebase identity. Sign in again.');
            }

            $googleEmail = is_string($googleUser['email'] ?? null) ? strtolower(trim($googleUser['email'])) : '';
            if (!filter_var($googleEmail, FILTER_VALIDATE_EMAIL) || strlen($googleEmail) > 254) {
                throw new UnauthorizedException('Google did not return an email address. Accept the email permission and try again.');
            }
            if (($googleUser['emailVerified'] ?? false) !== true) {
                throw new UnauthorizedException('Google reports this email as unverified. Verify the email address with Google and try again.');
            }

            $googleName = is_string($googleUser['displayName'] ?? null) ? trim($googleUser['displayName']) : $name;
            return ['uid' => $uid, 'email' => $googleEmail, 'name' => $googleName];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            throw new UnauthorizedException('Google did not return an email address. Accept the email permission and try again.');
        }
        if (($user['emailVerified'] ?? false) !== true) {
            throw new UnauthorizedException('Firebase reports this email as unverified. Verify the email address with Google and try again.');
        }

        return ['uid' => $uid, 'email' => $email, 'name' => $name];
    }

    /** @return array{status:int, body:array<string, mixed>} */
    private function lookup(string $apiKey, string $idToken): array
    {
        return $this->postJson(
            'https://identitytoolkit.googleapis.com/v1/accounts:lookup?key=' . rawurlencode($apiKey),
            ['idToken' => $idToken]
        );
    }

    /** @return array{status:int, body:array<string, mixed>} */
    private function signInWithGoogleAccessToken(string $apiKey, string $googleAccessToken): array
    {
        $authDomain = $this->config->getOr('FIREBASE_AUTH_DOMAIN', 'localhost');
        return $this->postJson(
            'https://identitytoolkit.googleapis.com/v1/accounts:signInWithIdp?key=' . rawurlencode($apiKey),
            [
                'postBody' => http_build_query([
                    'access_token' => $googleAccessToken,
                    'providerId' => 'google.com',
                ], '', '&', PHP_QUERY_RFC3986),
                'requestUri' => 'https://' . $authDomain,
                'returnSecureToken' => true,
                'returnIdpCredential' => true,
            ]
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{status:int, body:array<string, mixed>}
     */
    private function postJson(string $url, array $payload): array
    {
        $encodedPayload = json_encode($payload, JSON_THROW_ON_ERROR);
        if (function_exists('curl_init')) {
            $handle = curl_init($url);
            if ($handle === false) {
                throw new AppException('Google sign-in is temporarily unavailable.', 503);
            }
            $configured = curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $encodedPayload,
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            if (!$configured) {
                curl_close($handle);
                throw new AppException('Google sign-in is temporarily unavailable.', 503);
            }
            $response = curl_exec($handle);
            $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            curl_close($handle);
            if (!is_string($response)) {
                throw new AppException('Google sign-in is temporarily unavailable.', 503);
            }
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Accept: application/json\r\nContent-Type: application/json\r\n",
                    'content' => $encodedPayload,
                    'timeout' => 8,
                    'ignore_errors' => true,
                ],
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                ],
            ]);
            $response = @file_get_contents($url, false, $context);
            $headers = isset($http_response_header) && is_array($http_response_header) ? $http_response_header : [];
            $status = 0;
            foreach ($headers as $header) {
                if (preg_match('/^HTTP\/\S+\s+([0-9]{3})\b/', $header, $matches) === 1) {
                    $status = (int)$matches[1];
                }
            }
            if (!is_string($response) || $status === 0) {
                throw new AppException('Google sign-in is temporarily unavailable.', 503);
            }
        }

        $body = json_decode($response, true);
        if (!is_array($body)) {
            throw new AppException('Google sign-in returned an invalid response.', 503);
        }

        return ['status' => $status, 'body' => $body];
    }
}
