<?php
declare(strict_types=1);

namespace App\Models;

final class Client
{
    public function __construct(
        private readonly int $id,
        private readonly string $fullName,
        private readonly string $email,
        private readonly string $phone,
        private readonly string $passwordHash
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self((int)$row['id'], (string)$row['full_name'], (string)$row['email'], (string)$row['phone'], (string)$row['password_hash']);
    }

    public function id(): int { return $this->id; }
    public function fullName(): string { return $this->fullName; }
    public function email(): string { return $this->email; }
    public function phone(): string { return $this->phone; }
    public function passwordHash(): string { return $this->passwordHash; }

    /** @return array{id:int,full_name:string,email:string,phone:string} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'full_name' => $this->fullName, 'email' => $this->email, 'phone' => $this->phone];
    }
}
