<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Models\Admin;

final class AdminRepository implements AdminRepositoryInterface
{
    /** Receives the PDO wrapper used for admin SQL. */
    public function __construct(private readonly Database $database)
    {
    }

    /** Retrieves the stored password hash for username verification. */
    public function findByUsername(string $username): ?Admin
    {
        $statement = $this->database->connection()->prepare(
            'SELECT id, username, password_hash, full_name, role, division, is_active
             FROM admins WHERE username = :username LIMIT 1'
        );
        $statement->execute([':username' => $username]);
        $row = $statement->fetch();
        return $row === false ? null : $this->fromRow($row);
    }

    public function findById(int $id): ?Admin
    {
        $statement = $this->database->connection()->prepare(
            'SELECT id, username, password_hash, full_name, role, division, is_active
             FROM admins WHERE id = :id LIMIT 1'
        );
        $statement->execute([':id' => $id]);
        $row = $statement->fetch();
        return $row === false ? null : $this->fromRow($row);
    }

    /** Checks whether the initial admin account already exists. */
    public function exists(): bool
    {
        $statement = $this->database->connection()->prepare('SELECT id FROM admins LIMIT 1');
        $statement->execute();
        return $statement->fetch() !== false;
    }

    /** Inserts the one-time admin account. */
    public function create(string $username, string $passwordHash): int
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO admins (username, full_name, password_hash, role)
             VALUES (:username, :full_name, :password_hash, \'superadmin\')'
        );
        $statement->execute([':username' => $username, ':full_name' => $username, ':password_hash' => $passwordHash]);
        return (int)$this->database->connection()->lastInsertId();
    }

    public function createDivisionHead(string $username, string $fullName, string $passwordHash, string $division): int
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO admins (username, full_name, password_hash, role, division)
             VALUES (:username, :full_name, :password_hash, \'division_head\', :division)'
        );
        $statement->execute([
            ':username' => $username,
            ':full_name' => $fullName,
            ':password_hash' => $passwordHash,
            ':division' => $division,
        ]);
        return (int)$this->database->connection()->lastInsertId();
    }

    public function listAccounts(): array
    {
        $statement = $this->database->connection()->query(
            'SELECT id, username, full_name, role, division, is_active, created_at
             FROM admins ORDER BY role = \'superadmin\' DESC, full_name, username'
        );
        return $statement->fetchAll();
    }

    public function usernameExists(string $username, ?int $exceptId = null): bool
    {
        $sql = 'SELECT id FROM admins WHERE username = :username';
        $params = [':username' => $username];
        if ($exceptId !== null) {
            $sql .= ' AND id <> :except_id';
            $params[':except_id'] = $exceptId;
        }
        $statement = $this->database->connection()->prepare($sql . ' LIMIT 1');
        $statement->execute($params);
        return $statement->fetch() !== false;
    }

    public function updateAccount(
        int $id,
        string $username,
        string $fullName,
        ?string $passwordHash,
        bool $active,
        string $division
    ): void {
        $sql = 'UPDATE admins
                SET username = :username,
                    full_name = :full_name,
                    division = NULLIF(:division, \'\'),
                    is_active = :is_active';
        $params = [
            ':username' => $username,
            ':full_name' => $fullName,
            ':division' => $division,
            ':is_active' => $active ? 1 : 0,
            ':id' => $id,
        ];
        if ($passwordHash !== null) {
            $sql .= ', password_hash = :password_hash';
            $params[':password_hash'] = $passwordHash;
        }
        $sql .= ' WHERE id = :id';
        $statement = $this->database->connection()->prepare($sql);
        $statement->execute($params);
    }

    public function hasReferences(int $id): bool
    {
        $statement = $this->database->connection()->prepare(
            'SELECT (
                EXISTS (SELECT 1 FROM audit_logs WHERE admin_id = :audit_id)
                OR EXISTS (SELECT 1 FROM bookings WHERE reviewed_by = :reviewed_id)
                OR EXISTS (SELECT 1 FROM booking_receipts WHERE uploaded_by = :receipt_id)
                OR EXISTS (SELECT 1 FROM notifications WHERE recipient_type = \'admin\' AND recipient_id = :notification_id)
             ) AS has_references'
        );
        $statement->execute([
            ':audit_id' => $id,
            ':reviewed_id' => $id,
            ':receipt_id' => $id,
            ':notification_id' => $id,
        ]);
        return (bool)$statement->fetchColumn();
    }

    public function deleteDivisionHead(int $id): bool
    {
        $pdo = $this->database->connection();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $select = 'SELECT id FROM admins WHERE id = :id AND role = \'division_head\'';
            if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $select .= ' FOR UPDATE';
            }
            $statement = $pdo->prepare($select);
            $statement->execute([':id' => $id]);
            if ($statement->fetch() === false || $this->hasReferences($id)) {
                return false;
            }
            $delete = $pdo->prepare('DELETE FROM admins WHERE id = :id AND role = \'division_head\'');
            $delete->execute([':id' => $id]);
            if ($ownsTransaction) {
                $pdo->commit();
            }
            return $delete->rowCount() > 0;
        } finally {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    /** Updates a password hash after a successful login. */
    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $statement = $this->database->connection()->prepare(
            'UPDATE admins SET password_hash = :password_hash WHERE id = :id'
        );
        $statement->execute([':password_hash' => $passwordHash, ':id' => $id]);
    }

    /** @param array<string, mixed> $row */
    private function fromRow(array $row): Admin
    {
        return new Admin(
            (int)$row['id'],
            (string)$row['username'],
            (string)$row['password_hash'],
            (string)$row['full_name'],
            (string)$row['role'],
            (bool)$row['is_active'],
            is_string($row['division']) ? $row['division'] : null
        );
    }
}
