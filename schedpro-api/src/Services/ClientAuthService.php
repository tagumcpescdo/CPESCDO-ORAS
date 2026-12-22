<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClientSession;
use App\Exceptions\ConflictException;
use App\Exceptions\UnauthorizedException;
use App\Models\Client;
use App\Repositories\AuditLogRepositoryInterface;
use App\Repositories\ClientRepositoryInterface;
use App\Repositories\LoginAttemptRepositoryInterface;

final class ClientAuthService
{
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$TE52aGpuMkZ6YmhjMFREaA$fi6kfRaGU19fnPI08bAlN/BxYwRCQkE85A6qeKKHJtM';

    public function __construct(
        private readonly ClientRepositoryInterface $clients,
        private readonly LoginAttemptRepositoryInterface $attempts,
        private readonly AuditLogRepositoryInterface $audit,
        private readonly ClientSession $session
    ) {
    }

    public function prepareRegistration(string $email, string $password): string
    {
        if ($this->clients->findByEmail($email) !== null) {
            throw new ConflictException('An account with this email already exists.');
        }
        return $this->hashPassword($password);
    }

    public function completeRegistration(
        string $name,
        string $email,
        string $phone,
        string $passwordHash,
        string $ip
    ): Client {
        if ($this->clients->findByEmail($email) !== null) {
            throw new ConflictException('An account with this email already exists.');
        }
        $client = $this->clients->create($name, $email, $phone, $passwordHash);
        $this->audit->record(null, 'client.register', $client->id(), $ip, 'client', $client->id());
        $this->session->login($client->id(), $client->email());
        return $client;
    }

    public function verifyCredentials(string $email, string $password, string $ip): ?Client
    {
        $client = $this->clients->findByEmail($email);
        $valid = password_verify($password, $client?->passwordHash() ?? self::DUMMY_HASH);
        $locked = $this->attempts->isLocked($email, $ip, 'client');
        if (!$valid || $locked || $client === null) {
            if (!$locked) {
                $this->attempts->recordFailure($email, $ip, 'client');
            }
            $this->audit->record(null, 'client.login.failure', null, $ip, 'client');
            usleep(300000);
            return null;
        }
        if (password_needs_rehash($client->passwordHash(), PASSWORD_ARGON2ID)) {
            $this->clients->updatePasswordHash($client->id(), $this->hashPassword($password));
        }
        return $client;
    }

    public function completePasswordLogin(int $clientId, string $ip): Client
    {
        $client = $this->clients->findById($clientId);
        if ($client === null) {
            throw new UnauthorizedException('The account could not be verified. Please sign in again.');
        }
        $this->clients->markEmailVerified($clientId);
        $this->attempts->clear($client->email(), $ip, 'client');
        $this->audit->record(null, 'client.login.success', $client->id(), $ip, 'client', $client->id());
        $this->session->login($client->id(), $client->email());
        return $client;
    }

    public function requiresGoogleProfile(
        string $firebaseUid,
        string $email,
        string $name,
        string $phone,
        bool $privacyAccepted
    ): bool {
        $client = $this->clients->findByFirebaseUid($firebaseUid);
        if ($client !== null) {
            if (strcasecmp($client->email(), $email) !== 0) {
                throw new ConflictException('This Google identity is linked to a different email address.');
            }
            return false;
        }
        if ($this->clients->findByEmail($email) !== null) {
            return false;
        }
        return trim($name) === '' || trim($phone) === '' || !$privacyAccepted;
    }

    public function loginWithGoogle(
        string $firebaseUid,
        string $email,
        string $name,
        string $phone,
        bool $privacyAccepted,
        string $ip
    ): ?Client {
        $client = $this->clients->findByFirebaseUid($firebaseUid);
        if ($client !== null) {
            if (strcasecmp($client->email(), $email) !== 0) {
                throw new ConflictException('This Google identity is linked to a different email address.');
            }
            $this->completeGoogleLogin($client, $ip);
            return $client;
        }

        $client = $this->clients->findByEmail($email);
        if ($client !== null) {
            if (!$this->clients->attachFirebaseUid($client->id(), $firebaseUid)) {
                $linkedClient = $this->clients->findByFirebaseUid($firebaseUid);
                if ($linkedClient !== null) {
                    if ($linkedClient->id() !== $client->id()) {
                        throw new ConflictException('This account is already linked to another Google identity.');
                    }
                    $client = $linkedClient;
                } elseif (!$this->clients->replaceFirebaseUidAfterEmailVerification($client->id(), $email, $firebaseUid)) {
                    throw new ConflictException('This account is already linked to another Google identity.');
                }
            }
            $this->completeGoogleLogin($client, $ip);
            return $client;
        }

        if (trim($name) === '' || trim($phone) === '' || !$privacyAccepted) {
            return null;
        }

        $client = $this->clients->createGoogleAccount(
            trim($name),
            $email,
            trim($phone),
            $this->hashPassword(bin2hex(random_bytes(32))),
            $firebaseUid
        );
        $this->audit->record(null, 'client.google.register', $client->id(), $ip, 'client', $client->id());
        $this->session->login($client->id(), $client->email());
        return $client;
    }

    public function logout(string $ip): void
    {
        $clientId = $this->session->clientId();
        $this->audit->record(null, 'client.logout', $clientId, $ip, 'client', $clientId);
        $this->session->destroy();
    }

    private function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    private function completeGoogleLogin(Client $client, string $ip): void
    {
        $this->clients->markEmailVerified($client->id());
        $this->audit->record(null, 'client.google.login.success', $client->id(), $ip, 'client', $client->id());
        $this->session->login($client->id(), $client->email());
    }
}
