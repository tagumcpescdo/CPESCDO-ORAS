<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Database;
use App\Repositories\NotificationRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class NotificationRepositoryTest extends TestCase
{
    public function testClientApprovalNotificationIndicatesOnlyItsAttachedReceipt(): void
    {
        $database = new Database(new PDO('sqlite::memory:'));
        $pdo = $database->connection();
        $pdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY, recipient_type TEXT, recipient_id INTEGER, type TEXT, message TEXT, booking_id INTEGER, is_read INTEGER, created_at TEXT)');
        $pdo->exec('CREATE TABLE booking_receipts (id INTEGER PRIMARY KEY, booking_id INTEGER)');
        $pdo->exec("INSERT INTO notifications VALUES (1, 'client', 3, 'booking.approved', 'Approved', 42, 0, '2026-11-18 10:00:00')");
        $pdo->exec("INSERT INTO notifications VALUES (2, 'client', 3, 'booking.submitted', 'Pending', 43, 0, '2026-11-18 09:00:00')");
        $pdo->exec("INSERT INTO notifications VALUES (3, 'admin', 1, 'booking.approved', 'Reviewed', 42, 0, '2026-11-18 08:00:00')");
        $pdo->exec('INSERT INTO booking_receipts (id, booking_id) VALUES (75, 42)');

        $repository = new NotificationRepository($database);
        $clientNotifications = $repository->list('client', 3);
        $adminNotifications = $repository->list('admin', 1);

        self::assertSame(1, (int)$clientNotifications[0]['has_receipt']);
        self::assertSame(0, (int)$clientNotifications[1]['has_receipt']);
        self::assertSame(0, (int)$adminNotifications[0]['has_receipt']);
    }
}
