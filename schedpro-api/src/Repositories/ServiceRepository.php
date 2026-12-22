<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class ServiceRepository implements ServiceRepositoryInterface
{
    public function __construct(private readonly Database $database)
    {
    }

    public function listActiveServices(): array
    {
        $statement = $this->database->connection()->query('SELECT id, title, description FROM services WHERE is_active = 1 ORDER BY title');
        return $statement->fetchAll();
    }

    public function listActiveMeetingTypes(): array
    {
        $statement = $this->database->connection()->query('SELECT id, name FROM meeting_types WHERE is_active = 1 ORDER BY name');
        return $statement->fetchAll();
    }

    public function isActiveService(int $id): bool
    {
        $statement = $this->database->connection()->prepare('SELECT 1 FROM services WHERE id = :id AND is_active = 1');
        $statement->execute([':id' => $id]);
        return $statement->fetchColumn() !== false;
    }

    public function isActiveMeetingType(int $id): bool
    {
        $statement = $this->database->connection()->prepare('SELECT 1 FROM meeting_types WHERE id = :id AND is_active = 1');
        $statement->execute([':id' => $id]);
        return $statement->fetchColumn() !== false;
    }

    public function serviceExists(int $id): bool
    {
        $statement = $this->database->connection()->prepare('SELECT 1 FROM services WHERE id = :id');
        $statement->execute([':id' => $id]);
        return $statement->fetchColumn() !== false;
    }

}
