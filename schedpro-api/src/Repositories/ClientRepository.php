<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Exceptions\ConflictException;
use App\Models\Client;
use PDOException;

final class ClientRepository implements ClientRepositoryInterface
{
    public function __construct(private readonly Database $database)
    {
    }

    public function findByEmail(string $email): ?Client
    {
        $statement = $this->database->connection()->prepare('SELECT id, full_name, email, phone, password_hash FROM clients WHERE email = :email LIMIT 1');
        $statement->execute([':email' => $email]);
        $row = $statement->fetch();
        return is_array($row) ? Client::fromRow($row) : null;
    }

    public function findByFirebaseUid(string $firebaseUid): ?Client
    {
        $statement = $this->database->connection()->prepare('SELECT id, full_name, email, phone, password_hash FROM clients WHERE firebase_uid = :firebase_uid LIMIT 1');
        $statement->execute([':firebase_uid' => $firebaseUid]);
        $row = $statement->fetch();
        return is_array($row) ? Client::fromRow($row) : null;
    }

    public function findById(int $id): ?Client
    {
        $statement = $this->database->connection()->prepare('SELECT id, full_name, email, phone, password_hash FROM clients WHERE id = :id LIMIT 1');
        $statement->execute([':id' => $id]);
        $row = $statement->fetch();
        return is_array($row) ? Client::fromRow($row) : null;
    }

    public function findAllWithBookings(): array
    {
        $statement = $this->database->connection()->prepare(
            'SELECT c.id AS client_id, c.full_name, c.email, c.phone, c.created_at AS user_created_at,
                    b.id AS booking_id, s.title AS service_title, mt.name AS meeting_type,
                    b.schedule_date, b.start_time, b.end_time, b.company_name, b.purpose, b.approval_status,
                    b.created_at AS requested_at, b.reviewed_at
             FROM clients c
             LEFT JOIN bookings b ON b.client_id = c.id
             LEFT JOIN services s ON s.id = b.service_id
             LEFT JOIN meeting_types mt ON mt.id = b.meeting_type_id
             ORDER BY c.full_name ASC, b.created_at DESC, b.id DESC'
        );
        $statement->execute();
        return $statement->fetchAll();
    }

    public function create(string $name, string $email, string $phone, string $passwordHash): Client
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO clients (full_name, email, phone, password_hash, email_verified_at)
             VALUES (:name, :email, :phone, :password_hash, CURRENT_TIMESTAMP)'
        );
        $statement->execute([':name' => $name, ':email' => $email, ':phone' => $phone, ':password_hash' => $passwordHash]);
        return $this->findById((int)$this->database->connection()->lastInsertId())
            ?? throw new \RuntimeException('Created client could not be reloaded.');
    }

    public function createGoogleAccount(string $name, string $email, string $phone, string $passwordHash, string $firebaseUid): Client
    {
        try {
            $statement = $this->database->connection()->prepare(
                'INSERT INTO clients (full_name, email, phone, password_hash, firebase_uid, email_verified_at)
                 VALUES (:name, :email, :phone, :password_hash, :firebase_uid, CURRENT_TIMESTAMP)'
            );
            $statement->execute([
                ':name' => $name,
                ':email' => $email,
                ':phone' => $phone,
                ':password_hash' => $passwordHash,
                ':firebase_uid' => $firebaseUid,
            ]);
        } catch (PDOException $error) {
            if ((string)$error->getCode() === '23000') {
                throw new ConflictException('An account with this email or Google identity already exists.');
            }
            throw $error;
        }

        return $this->findById((int)$this->database->connection()->lastInsertId())
            ?? throw new \RuntimeException('Created client could not be reloaded.');
    }

    public function attachFirebaseUid(int $id, string $firebaseUid): bool
    {
        try {
            $statement = $this->database->connection()->prepare(
                'UPDATE clients
                 SET firebase_uid = :firebase_uid, email_verified_at = COALESCE(email_verified_at, CURRENT_TIMESTAMP)
                 WHERE id = :id AND (firebase_uid IS NULL OR firebase_uid = :existing_firebase_uid)'
            );
            $statement->execute([
                ':firebase_uid' => $firebaseUid,
                ':existing_firebase_uid' => $firebaseUid,
                ':id' => $id,
            ]);
        } catch (PDOException $error) {
            if ((string)$error->getCode() === '23000') {
                return false;
            }
            throw $error;
        }
        return $statement->rowCount() === 1;
    }

    public function replaceFirebaseUidAfterEmailVerification(int $id, string $email, string $firebaseUid): bool
    {
        try {
            $statement = $this->database->connection()->prepare(
                'UPDATE clients
                 SET firebase_uid = :firebase_uid, email_verified_at = COALESCE(email_verified_at, CURRENT_TIMESTAMP)
                 WHERE id = :id AND email = :email AND firebase_uid IS NOT NULL AND firebase_uid <> :previous_firebase_uid'
            );
            $statement->execute([
                ':firebase_uid' => $firebaseUid,
                ':id' => $id,
                ':email' => $email,
                ':previous_firebase_uid' => $firebaseUid,
            ]);
        } catch (PDOException $error) {
            if ((string)$error->getCode() === '23000') {
                return false;
            }
            throw $error;
        }
        return $statement->rowCount() === 1;
    }

    public function markEmailVerified(int $id): void
    {
        $statement = $this->database->connection()->prepare(
            'UPDATE clients SET email_verified_at = COALESCE(email_verified_at, CURRENT_TIMESTAMP) WHERE id = :id'
        );
        $statement->execute([':id' => $id]);
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $statement = $this->database->connection()->prepare('UPDATE clients SET password_hash = :password_hash WHERE id = :id');
        $statement->execute([':password_hash' => $passwordHash, ':id' => $id]);
    }
}
