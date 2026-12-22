<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\Admin;

interface AdminRepositoryInterface
{
    /** Finds the single configured admin account by username. */
    public function findByUsername(string $username): ?Admin;
    /** Finds an admin account by its persisted ID. */
    public function findById(int $id): ?Admin;
    /** Reports whether an admin account has already been created. */
    public function exists(): bool;
    /** Creates the initial admin account and returns its identifier. */
    public function create(string $username, string $passwordHash): int;
    /** Creates a division-head account with local username and password credentials. */
    public function createDivisionHead(string $username, string $fullName, string $passwordHash, string $division): int;
    /** Lists account profiles without passwords or Firebase identifiers. */
    public function listAccounts(): array;
    /** Checks whether a username is already assigned, optionally excluding an account ID. */
    public function usernameExists(string $username, ?int $exceptId = null): bool;
    /** Updates an admin profile; a null password hash leaves the password unchanged. */
    public function updateAccount(int $id, string $username, string $fullName, ?string $passwordHash, bool $active, string $division): void;
    /** Reports whether a division-head account is referenced by audit or booking history. */
    public function hasReferences(int $id): bool;
    /** Deletes a division-head account and returns whether a row was removed. */
    public function deleteDivisionHead(int $id): bool;
    /** Replaces an admin password hash after successful verification. */
    public function updatePasswordHash(int $id, string $passwordHash): void;
}
