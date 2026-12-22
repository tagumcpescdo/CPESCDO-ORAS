<?php
declare(strict_types=1);

namespace App\Repositories;

interface LoginAttemptRepositoryInterface
{
    /** Checks whether this username and IP are currently locked. */
    public function isLocked(string $username, string $ip, string $actorType = 'admin'): bool;
    /** Increments failed attempts and starts a lock after the threshold. */
    public function recordFailure(string $username, string $ip, string $actorType = 'admin'): void;
    /** Removes failed-attempt state after successful authentication. */
    public function clear(string $username, string $ip, string $actorType = 'admin'): void;
}
