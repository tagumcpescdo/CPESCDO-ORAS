<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class NotificationRepository implements NotificationRepositoryInterface
{
    public function __construct(private readonly Database $database)
    {
    }

    public function notifyAdmins(string $type, string $message, ?int $bookingId): void
    {
        $statement = $this->database->connection()->prepare(
            "INSERT INTO notifications (recipient_type, recipient_id, type, message, booking_id)
             SELECT 'admin', id, :type, :message, :booking_id FROM admins"
        );
        $statement->execute([':type' => $type, ':message' => $message, ':booking_id' => $bookingId]);
    }

    public function createClient(int $clientId, string $type, string $message, ?int $bookingId): void
    {
        $statement = $this->database->connection()->prepare(
            "INSERT INTO notifications (recipient_type, recipient_id, type, message, booking_id)
             VALUES ('client', :recipient_id, :type, :message, :booking_id)"
        );
        $statement->execute([':recipient_id' => $clientId, ':type' => $type, ':message' => $message, ':booking_id' => $bookingId]);
    }

    public function list(string $recipientType, int $recipientId): array
    {
        $statement = $this->database->connection()->prepare(
            'SELECT n.id, n.type, n.message, n.booking_id,
                    CASE WHEN :receipt_recipient_type = \'client\' AND n.type = \'booking.approved\'
                         AND EXISTS (SELECT 1 FROM booking_receipts r WHERE r.booking_id = n.booking_id)
                         THEN 1 ELSE 0 END AS has_receipt,
                    n.is_read, n.created_at
             FROM notifications n
             WHERE n.recipient_type = :recipient_type AND n.recipient_id = :recipient_id
             ORDER BY n.created_at DESC, n.id DESC LIMIT 100'
        );
        $statement->execute([
            ':receipt_recipient_type' => $recipientType,
            ':recipient_type' => $recipientType,
            ':recipient_id' => $recipientId,
        ]);
        return $statement->fetchAll();
    }

    public function countUnread(string $recipientType, int $recipientId): int
    {
        $statement = $this->database->connection()->prepare(
            'SELECT COUNT(*) FROM notifications
             WHERE recipient_type = :recipient_type AND recipient_id = :recipient_id AND is_read = 0'
        );
        $statement->execute([':recipient_type' => $recipientType, ':recipient_id' => $recipientId]);
        return (int)$statement->fetchColumn();
    }

    public function markRead(int $id, string $recipientType, int $recipientId): bool
    {
        $statement = $this->database->connection()->prepare(
            'UPDATE notifications SET is_read = 1
             WHERE id = :id AND recipient_type = :recipient_type AND recipient_id = :recipient_id'
        );
        $statement->execute([':id' => $id, ':recipient_type' => $recipientType, ':recipient_id' => $recipientId]);
        return $statement->rowCount() > 0;
    }

    public function markAllRead(string $recipientType, int $recipientId): void
    {
        $statement = $this->database->connection()->prepare(
            'UPDATE notifications SET is_read = 1 WHERE recipient_type = :recipient_type AND recipient_id = :recipient_id AND is_read = 0'
        );
        $statement->execute([':recipient_type' => $recipientType, ':recipient_id' => $recipientId]);
    }
}
