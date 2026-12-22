<?php
declare(strict_types=1);

namespace App\Models;

final class Admin
{
    /** Creates an immutable admin identity. */
    public function __construct(
        private readonly int $id,
        private readonly string $username,
        private readonly string $passwordHash,
        private readonly string $fullName = '',
        private readonly string $role = 'division_head',
        private readonly bool $active = true,
        private readonly ?string $division = null
    ) {
    }

    /** Returns the persisted admin identifier. */
    public function id(): int
    {
        return $this->id;
    }

    /** Returns the account username. */
    public function username(): string
    {
        return $this->username;
    }

    /** Returns the stored password hash. */
    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function fullName(): string
    {
        return $this->fullName;
    }

    public function role(): string
    {
        return $this->role;
    }

    public function division(): ?string
    {
        return $this->division;
    }

    public function isActive(): bool
    {
        return $this->active;
    }
}
