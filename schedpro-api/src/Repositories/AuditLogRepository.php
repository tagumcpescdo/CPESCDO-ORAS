<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class AuditLogRepository implements AuditLogRepositoryInterface
{
    /** Receives the PDO wrapper used for audit inserts. */
    public function __construct(private readonly Database $database)
    {
    }

    /** Persists an auditable action with bound fields. */
    public function record(?int $adminId, string $action, ?int $targetId, string $ip, string $actorType = 'admin', ?int $clientId = null): void
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO audit_logs (actor_type, admin_id, client_id, action, target_id, ip)
             VALUES (:actor_type, :admin_id, :client_id, :action, :target_id, :ip)'
        );
        $statement->execute([
            ':actor_type' => $actorType,
            ':admin_id' => $adminId,
            ':client_id' => $clientId,
            ':action' => $action,
            ':target_id' => $targetId,
            ':ip' => $ip,
        ]);
    }
}
