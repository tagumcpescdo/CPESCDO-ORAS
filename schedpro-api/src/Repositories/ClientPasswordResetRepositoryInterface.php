<?php
declare(strict_types=1);

namespace App\Repositories;

interface ClientPasswordResetRepositoryInterface
{
    public function create(int $clientId, string $codeHash): void;
    public function updatePassword(int $clientId, string $code, string $passwordHash): bool;
    public function updatePasswordWithoutCode(int $clientId, string $passwordHash): void;
}
