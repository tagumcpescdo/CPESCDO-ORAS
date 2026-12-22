<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Database;
use App\Repositories\BookingRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class BookingReminderRepositoryTest extends TestCase
{
    private Database $database;
    private BookingRepository $bookings;

    protected function setUp(): void
    {
        $this->database = new Database(new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]));
        $pdo = $this->database->connection();
        $pdo->exec('CREATE TABLE bookings (
            id INTEGER PRIMARY KEY,
            client_id INTEGER,
            service_id INTEGER,
            meeting_type_id INTEGER,
            schedule_date TEXT,
            start_time TEXT,
            end_time TEXT,
            approval_status TEXT,
            reminder_email_sent_at TEXT
        )');
        $pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, full_name TEXT, email TEXT)');
        $pdo->exec('CREATE TABLE services (id INTEGER PRIMARY KEY, title TEXT)');
        $pdo->exec('CREATE TABLE meeting_types (id INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec("INSERT INTO clients VALUES (1, 'Test Client', 'client@example.com')");
        $pdo->exec("INSERT INTO services VALUES (1, 'Career guidance')");
        $pdo->exec("INSERT INTO meeting_types VALUES (1, 'In-person')");
        $pdo->exec("INSERT INTO bookings VALUES
            (1, 1, 1, 1, '2026-12-07', '08:00:00', '17:00:00', 'approved', NULL),
            (2, 1, 1, 1, '2026-12-07', '08:00:00', '17:00:00', 'pending', NULL),
            (3, 1, 1, 1, '2026-12-07', '08:00:00', '17:00:00', 'approved', '2026-12-07 06:00:00'),
            (4, 1, 1, 1, '2026-12-08', '08:00:00', '17:00:00', 'approved', NULL)");
        $this->bookings = new BookingRepository($this->database);
    }

    public function testOnlyApprovedUnsentBookingsForTheRequestedDateAreReturnedAndMarked(): void
    {
        $due = $this->bookings->findApprovedForReminder('2026-12-07');

        self::assertCount(1, $due);
        self::assertSame(1, $due[0]['id']);
        self::assertSame('client@example.com', $due[0]['email']);
        self::assertSame('Career guidance', $due[0]['service_title']);
        self::assertTrue($this->bookings->markReminderEmailSent(1));
        self::assertFalse($this->bookings->markReminderEmailSent(1));
        self::assertSame([], $this->bookings->findApprovedForReminder('2026-12-07'));
    }
}
