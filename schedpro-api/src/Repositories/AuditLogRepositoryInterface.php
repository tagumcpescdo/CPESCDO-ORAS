<?php
declare(strict_types=1);

namespace App\Repositories;

interface AuditLogRepositoryInterface
{
    /** Records an admin or login action with its request IP. */
    public function record(?int $adminId, string $action, ?int $targetId, string $ip, string $actorType = 'admin', ?int $clientId = null): void;
}
