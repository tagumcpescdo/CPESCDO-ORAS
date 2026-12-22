<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Config;
use App\Exceptions\UnauthorizedException;
use App\Services\FirebaseIdentityVerifier;
use PHPUnit\Framework\TestCase;

final class FirebaseIdentityVerifierTest extends TestCase
{
    public function testVerifiedGoogleIdentityIsReturnedFromFirebaseLookup(): void
    {
        $verifier = new FirebaseIdentityVerifier(
            new Config(['FIREBASE_WEB_API_KEY' => 'public-web-api-key']),
            static function (string $apiKey, string $idToken): array {
                self::assertSame('public-web-api-key', $apiKey);
                self::assertSame('firebase-id-token', $idToken);
                return [
                    'status' => 200,
                    'body' => ['users' => [[
                        'localId' => 'firebase-uid',
                        'email' => 'CLIENT@example.com',
                        'emailVerified' => true,
                        'displayName' => 'Test Client',
                        'providerUserInfo' => [['providerId' => 'google.com']],
                    ]]],
                ];
            }
        );

        self::assertSame(
            ['uid' => 'firebase-uid', 'email' => 'client@example.com', 'name' => 'Test Client'],
            $verifier->verify('firebase-id-token')
        );
    }

    public function testVerifiedEmailCanComeFromFirebaseGoogleCredential(): void
    {
        $verifier = new FirebaseIdentityVerifier(
            new Config(['FIREBASE_WEB_API_KEY' => 'public-web-api-key']),
            static fn(string $apiKey, string $idToken): array => [
                'status' => 200,
                'body' => ['users' => [[
                    'localId' => 'firebase-uid',
                    'providerUserInfo' => [['providerId' => 'google.com']],
                ]]],
            ],
            static function (string $apiKey, string $googleAccessToken): array {
                self::assertSame('public-web-api-key', $apiKey);
                self::assertSame('google-access-token', $googleAccessToken);
                return [
                    'status' => 200,
                    'body' => [
                        'localId' => 'firebase-uid',
                        'providerId' => 'google.com',
                        'email' => 'CLIENT@example.com',
                        'emailVerified' => true,
                        'displayName' => 'Google Client',
                    ],
                ];
            }
        );

        self::assertSame(
            ['uid' => 'firebase-uid', 'email' => 'client@example.com', 'name' => 'Google Client'],
            $verifier->verify('firebase-id-token', 'google-access-token')
        );
    }

    public function testGoogleCredentialForDifferentFirebaseUserIsRejected(): void
    {
        $verifier = new FirebaseIdentityVerifier(
            new Config(['FIREBASE_WEB_API_KEY' => 'public-web-api-key']),
            static fn(string $apiKey, string $idToken): array => [
                'status' => 200,
                'body' => ['users' => [[
                    'localId' => 'firebase-uid',
                    'providerUserInfo' => [['providerId' => 'google.com']],
                ]]],
            ],
            static fn(string $apiKey, string $googleAccessToken): array => [
                'status' => 200,
                'body' => [
                    'localId' => 'different-firebase-uid',
                    'providerId' => 'google.com',
                    'email' => 'client@example.com',
                    'emailVerified' => true,
                ],
            ]
        );

        $this->expectException(UnauthorizedException::class);
        $this->expectExceptionMessage('The Google account does not match the Firebase identity.');
        $verifier->verify('firebase-id-token', 'google-access-token');
    }

    public function testUnverifiedEmailIsRejected(): void
    {
        $verifier = new FirebaseIdentityVerifier(
            new Config(['FIREBASE_WEB_API_KEY' => 'public-web-api-key']),
            static fn(string $apiKey, string $idToken): array => [
                'status' => 200,
                'body' => ['users' => [[
                    'localId' => 'firebase-uid',
                    'email' => 'client@example.com',
                    'emailVerified' => false,
                    'providerUserInfo' => [['providerId' => 'google.com']],
                ]]],
            ]
        );

        $this->expectException(UnauthorizedException::class);
        $this->expectExceptionMessage('Firebase reports this email as unverified.');
        $verifier->verify('firebase-id-token');
    }

    public function testMissingEmailIsRejectedSeparatelyFromUnverifiedEmail(): void
    {
        $verifier = new FirebaseIdentityVerifier(
            new Config(['FIREBASE_WEB_API_KEY' => 'public-web-api-key']),
            static fn(string $apiKey, string $idToken): array => [
                'status' => 200,
                'body' => ['users' => [[
                    'localId' => 'firebase-uid',
                    'emailVerified' => true,
                    'providerUserInfo' => [['providerId' => 'google.com']],
                ]]],
            ]
        );

        $this->expectException(UnauthorizedException::class);
        $this->expectExceptionMessage('Google did not return an email address.');
        $verifier->verify('firebase-id-token');
    }

    public function testNonGoogleFirebaseIdentityIsRejected(): void
    {
        $verifier = new FirebaseIdentityVerifier(
            new Config(['FIREBASE_WEB_API_KEY' => 'public-web-api-key']),
            static fn(string $apiKey, string $idToken): array => [
                'status' => 200,
                'body' => ['users' => [[
                    'localId' => 'firebase-uid',
                    'email' => 'client@example.com',
                    'emailVerified' => true,
                    'providerUserInfo' => [['providerId' => 'password']],
                ]]],
            ]
        );

        $this->expectException(UnauthorizedException::class);
        $verifier->verify('firebase-id-token');
    }
}
