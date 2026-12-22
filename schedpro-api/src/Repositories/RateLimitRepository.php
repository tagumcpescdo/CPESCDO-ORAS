<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class RateLimitRepository
{
    /** Receives the PDO wrapper used for request counters. */
    public function __construct(private readonly Database $database)
    {
    }

    /** Increments a fixed-window IP bucket and returns whether it is allowed. */
    public function hit(string $bucket, string $ip, int $limit, int $windowSeconds): bool
    {
        $pdo = $this->database->connection();
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare(
                'INSERT IGNORE INTO request_limits (bucket, ip, request_count, window_started_at)
                 VALUES (:bucket, :ip, 0, CURRENT_TIMESTAMP)'
            );
            $insert->execute([':bucket' => $bucket, ':ip' => $ip]);
            $statement = $pdo->prepare(
                'SELECT request_count,
                 TIMESTAMPDIFF(SECOND, window_started_at, CURRENT_TIMESTAMP) >= :window_seconds AS window_expired
                 FROM request_limits
                 WHERE bucket = :bucket AND ip = :ip FOR UPDATE'
            );
            $statement->bindValue(':window_seconds', $windowSeconds, \PDO::PARAM_INT);
            $statement->bindValue(':bucket', $bucket, \PDO::PARAM_STR);
            $statement->bindValue(':ip', $ip, \PDO::PARAM_STR);
            $statement->execute();
            $row = $statement->fetch();
            if ($row === false) {
                throw new \RuntimeException('Request limit row could not be locked.');
            }
            $expired = (int)$row['window_expired'] === 1;
            $count = $expired ? 1 : (int)$row['request_count'] + 1;
            $update = $pdo->prepare(
                'UPDATE request_limits SET request_count = :request_count,
                 window_started_at = CASE WHEN :expired = 1 THEN CURRENT_TIMESTAMP ELSE window_started_at END
                 WHERE bucket = :bucket AND ip = :ip'
            );
            $update->execute([
                ':request_count' => $count,
                ':expired' => $expired ? 1 : 0,
                ':bucket' => $bucket,
                ':ip' => $ip,
            ]);
            $pdo->commit();
            return $count <= $limit;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
