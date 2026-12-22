<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class LoginAttemptRepository implements LoginAttemptRepositoryInterface
{
    /** Receives the PDO wrapper used for login-attempt persistence. */
    public function __construct(private readonly Database $database)
    {
    }

    /** Checks the username/IP lock expiry. */
    public function isLocked(string $username, string $ip, string $actorType = 'admin'): bool
    {
        $statement = $this->database->connection()->prepare(
            'SELECT locked_until FROM login_attempts
             WHERE actor_type = :actor_type AND username = :username AND ip = :ip LIMIT 1'
        );
        $statement->execute([':actor_type' => $actorType, ':username' => $username, ':ip' => $ip]);
        $lockedUntil = $statement->fetchColumn();
        return is_string($lockedUntil) && strtotime($lockedUntil) > time();
    }

    /** Atomically records a failure and applies the 15-minute lock threshold. */
    public function recordFailure(string $username, string $ip, string $actorType = 'admin'): void
    {
        $pdo = $this->database->connection();
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare(
                'INSERT IGNORE INTO login_attempts (actor_type, username, ip, failed_attempts)
                 VALUES (:actor_type, :username, :ip, 0)'
            );
            $insert->execute([':actor_type' => $actorType, ':username' => $username, ':ip' => $ip]);
            $select = $pdo->prepare(
                'SELECT failed_attempts, locked_until FROM login_attempts
                 WHERE actor_type = :actor_type AND username = :username AND ip = :ip FOR UPDATE'
            );
            $select->execute([':actor_type' => $actorType, ':username' => $username, ':ip' => $ip]);
            $row = $select->fetch();
            $lockExpiry = is_array($row) && $row['locked_until'] !== null
                ? strtotime((string)$row['locked_until'])
                : false;
            $stillLocked = $lockExpiry !== false && $lockExpiry > time();
            $count = $stillLocked
                ? (int)$row['failed_attempts']
                : ($lockExpiry !== false ? 1 : (is_array($row) ? (int)$row['failed_attempts'] + 1 : 1));
            $lockedUntil = $count >= 5 ? date('Y-m-d H:i:s', time() + 900) : null;
            if (is_array($row)) {
                $update = $pdo->prepare(
                    'UPDATE login_attempts SET failed_attempts = :attempts, locked_until = :locked_until,
                     last_attempt_at = CURRENT_TIMESTAMP WHERE actor_type = :actor_type AND username = :username AND ip = :ip'
                );
                $update->execute([
                    ':attempts' => $count,
                    ':locked_until' => $lockedUntil,
                    ':username' => $username,
                    ':ip' => $ip,
                    ':actor_type' => $actorType,
                ]);
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /** Clears failed attempts after a successful login. */
    public function clear(string $username, string $ip, string $actorType = 'admin'): void
    {
        $statement = $this->database->connection()->prepare(
            'DELETE FROM login_attempts WHERE actor_type = :actor_type AND username = :username AND ip = :ip'
        );
        $statement->execute([':actor_type' => $actorType, ':username' => $username, ':ip' => $ip]);
    }
}
