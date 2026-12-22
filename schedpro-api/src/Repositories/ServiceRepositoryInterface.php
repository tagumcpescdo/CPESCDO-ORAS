<?php
declare(strict_types=1);

namespace App\Repositories;

interface ServiceRepositoryInterface
{
    public function listActiveServices(): array;
    public function listActiveMeetingTypes(): array;
    public function isActiveService(int $id): bool;
    public function isActiveMeetingType(int $id): bool;
    public function serviceExists(int $id): bool;
}
