<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\Client;

interface ClientRepositoryInterface
{
    public function findByEmail(string $email): ?Client;
    public function findByFirebaseUid(string $firebaseUid): ?Client;
    public function findById(int $id): ?Client;
    public function findAllWithBookings(): array;
    public function create(string $name, string $email, string $phone, string $passwordHash): Client;
    public function createGoogleAccount(string $name, string $email, string $phone, string $passwordHash, string $firebaseUid): Client;
    public function attachFirebaseUid(int $id, string $firebaseUid): bool;
    public function replaceFirebaseUidAfterEmailVerification(int $id, string $email, string $firebaseUid): bool;
    public function markEmailVerified(int $id): void;
    public function updatePasswordHash(int $id, string $passwordHash): void;
}
