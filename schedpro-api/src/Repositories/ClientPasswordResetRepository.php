<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use Throwable;

final class ClientPasswordResetRepository implements ClientPasswordResetRepositoryInterface
{
    public function __construct(private readonly Database $database)
    {
    }

    public function create(int $clientId, string $codeHash): void
    {
        $pdo = $this->database->connection();
        $pdo->beginTransaction();
        try {
            $delete = $pdo->prepare('DELETE FROM client_password_resets WHERE client_id = :client_id');
            $delete->execute([':client_id' => $clientId]);
            $insert = $pdo->prepare(
                'INSERT INTO client_password_resets (client_id, token_hash, attempts, expires_at)
                 VALUES (:client_id, :token_hash, 0, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE))'
            );
            $insert->execute([':client_id' => $clientId, ':token_hash' => $codeHash]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function updatePassword(int $clientId, string $code, string $passwordHash): bool
    {
        $pdo = $this->database->connection();
        $pdo->beginTransaction();
        try {
            $select = $pdo->prepare(
                'SELECT id, token_hash, attempts FROM client_password_resets
                 WHERE client_id = :client_id AND expires_at > UTC_TIMESTAMP()
                 LIMIT 1 FOR UPDATE'
            );
            $select->execute([':client_id' => $clientId]);
            $reset = $select->fetch();
            if (!is_array($reset) || (int)$reset['attempts'] >= 5) {
                $pdo->commit();
                return false;
            }

            if (!password_verify($code, (string)$reset['token_hash'])) {
                $attempt = $pdo->prepare('UPDATE client_password_resets SET attempts = attempts + 1 WHERE id = :id');
                $attempt->execute([':id' => $reset['id']]);
                $pdo->commit();
                return false;
            }

            $update = $pdo->prepare('UPDATE clients SET password_hash = :password_hash WHERE id = :client_id');
            $update->execute([':password_hash' => $passwordHash, ':client_id' => $clientId]);
            $delete = $pdo->prepare('DELETE FROM client_password_resets WHERE client_id = :client_id');
            $delete->execute([':client_id' => $clientId]);
            $pdo->commit();
            return $update->rowCount() === 1;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function updatePasswordWithoutCode(int $clientId, string $passwordHash): void
    {
        $pdo = $this->database->connection();
        $pdo->beginTransaction();
        try {
            $update = $pdo->prepare('UPDATE clients SET password_hash = :password_hash WHERE id = :client_id');
            $update->execute([':password_hash' => $passwordHash, ':client_id' => $clientId]);
            if ($update->rowCount() !== 1) {
                throw new \RuntimeException('Client password could not be updated.');
            }
            $delete = $pdo->prepare('DELETE FROM client_password_resets WHERE client_id = :client_id');
            $delete->execute([':client_id' => $clientId]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
