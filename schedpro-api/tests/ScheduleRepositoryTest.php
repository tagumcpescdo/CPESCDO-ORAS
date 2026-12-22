<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Database;
use App\Repositories\ScheduleRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class ScheduleRepositoryTest extends TestCase
{
    private Database $database;

    protected function setUp(): void
    {
        $this->database = new Database(new PDO('sqlite::memory:'));
        $this->database->connection()->exec(
            'CREATE TABLE schedules (schedule_date TEXT, start_time TEXT, end_time TEXT, status TEXT, type TEXT, title TEXT)'
        );
        $this->database->connection()->exec(
            'CREATE TABLE bookings (schedule_date TEXT, start_time TEXT, end_time TEXT, approval_status TEXT, service_id INTEGER, client_id INTEGER)'
        );
        $this->database->connection()->exec(
            'CREATE TABLE services (id INTEGER PRIMARY KEY, title TEXT, is_active INTEGER NOT NULL DEFAULT 1)'
        );
    }

    public function testPublicDayExposesPendingStateWithoutClientDetails(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec("INSERT INTO services (id, title) VALUES (1, 'Career guidance')");
        $pdo->exec("INSERT INTO schedules (schedule_date, start_time, end_time, status, type) VALUES ('2026-11-23', '09:00:00', '10:00:00', 'available', 'meeting')");
        $pdo->exec("INSERT INTO schedules (schedule_date, start_time, end_time, status, type) VALUES ('2026-11-23', '10:00:00', '11:00:00', 'available', 'meeting')");
        $pdo->exec("INSERT INTO bookings (schedule_date, start_time, end_time, approval_status, service_id) VALUES ('2026-11-23', '09:00:00', '10:00:00', 'pending', 1)");
        $pdo->exec("INSERT INTO bookings (schedule_date, start_time, end_time, approval_status, service_id) VALUES ('2026-11-23', '10:00:00', '11:00:00', 'approved', 1)");

        $rows = array_map(
            static fn($schedule): array => $schedule->toPublicArray(),
            (new ScheduleRepository($this->database))->findPublicByDate('2026-11-23')
        );

        $bookings = array_values(array_filter($rows, static fn(array $row): bool => $row['is_client_booking']));
        $available = array_values(array_filter($rows, static fn(array $row): bool => $row['status'] === 'available'));

        self::assertCount(3, $rows);
        self::assertCount(2, $bookings);
        self::assertSame('Career guidance', $bookings[0]['service_title']);
        self::assertSame('pending', $bookings[0]['booking_status']);
        self::assertSame('Career guidance', $bookings[1]['service_title']);
        self::assertArrayNotHasKey('booking_status', $bookings[1]);
        self::assertArrayNotHasKey('client_id', $bookings[0]);
        self::assertArrayNotHasKey('description', $bookings[0]);
        self::assertCount(1, $available);
        self::assertSame('booked', $bookings[0]['status']);
        self::assertSame('available', $available[0]['status']);
        self::assertSame('09:00:00', $available[0]['start_time']);
    }

    public function testPublicEventIsIdentifiedWithoutExposingItsTitleOrDescription(): void
    {
        $this->database->connection()->exec(
            "INSERT INTO schedules (schedule_date, start_time, end_time, status, type, title)
             VALUES ('2026-11-23', '13:00:00', '14:00:00', 'booked', 'event', 'Private event title')"
        );

        $rows = (new ScheduleRepository($this->database))->findPublicByDate('2026-11-23');
        $event = $rows[0]->toPublicArray();

        self::assertSame([
            'schedule_date' => '2026-11-23',
            'start_time' => '13:00:00',
            'end_time' => '14:00:00',
            'status' => 'booked',
            'is_event' => true,
            'is_client_booking' => false,
        ], $event);
    }

    public function testPublicScheduleShowsOnlyTitlesMatchingAnActiveService(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec("INSERT INTO services (id, title) VALUES (1, 'Employment assistance')");
        $pdo->exec("INSERT INTO schedules (schedule_date, start_time, end_time, status, type, title)
            VALUES
            ('2026-11-23', '08:00:00', '17:00:00', 'booked', 'meeting', 'Employment assistance'),
            ('2026-11-23', '13:00:00', '14:00:00', 'booked', 'meeting', 'Private staff meeting')");

        $rows = array_map(
            static fn($schedule): array => $schedule->toPublicArray(),
            (new ScheduleRepository($this->database))->findPublicByDate('2026-11-23')
        );
        $monthRows = array_map(
            static fn($schedule): array => $schedule->toPublicArray(),
            (new ScheduleRepository($this->database))->findPublicByMonth('2026-11')
        );

        self::assertSame('Employment assistance', $rows[0]['service_title']);
        self::assertArrayNotHasKey('service_title', $rows[1]);
        self::assertArrayNotHasKey('description', $rows[0]);
        self::assertArrayNotHasKey('title', $rows[0]);
        self::assertSame('Employment assistance', $monthRows[0]['service_title']);
    }

    public function testPublicDayShowsPendingStateForOtherClientsWithoutPrivateDetails(): void
    {
        $database = new Database(new PDO('sqlite::memory:'));
        $pdo = $database->connection();
        $pdo->exec('CREATE TABLE schedules (schedule_date TEXT, start_time TEXT, end_time TEXT, status TEXT, type TEXT, title TEXT)');
        $pdo->exec('CREATE TABLE bookings (schedule_date TEXT, start_time TEXT, end_time TEXT, approval_status TEXT, client_id INTEGER, service_id INTEGER)');
        $pdo->exec('CREATE TABLE services (id INTEGER PRIMARY KEY, title TEXT, is_active INTEGER NOT NULL DEFAULT 1)');
        $pdo->exec("INSERT INTO services (id, title) VALUES (1, 'Career guidance'), (2, 'Job Posting')");
        $pdo->exec("INSERT INTO bookings VALUES ('2026-11-23', '08:00:00', '09:00:00', 'approved', 7, 1)");
        $pdo->exec("INSERT INTO bookings VALUES ('2026-11-23', '09:00:00', '10:00:00', 'approved', 8, 2)");
        $pdo->exec("INSERT INTO bookings VALUES ('2026-11-23', '10:00:00', '17:00:00', 'pending', 7, 2)");

        $ownerRows = array_map(
            static fn($schedule): array => $schedule->toPublicArray(),
            (new ScheduleRepository($database))->findPublicByDate('2026-11-23', 7)
        );
        $otherRows = array_map(
            static fn($schedule): array => $schedule->toPublicArray(),
            (new ScheduleRepository($database))->findPublicByDate('2026-11-23', 9)
        );

        self::assertSame('Career guidance', $ownerRows[0]['service_title']);
        self::assertTrue($ownerRows[0]['is_client_booking']);
        self::assertTrue($ownerRows[0]['is_owned_by_client']);
        self::assertSame('Job Posting', $ownerRows[1]['service_title']);
        self::assertArrayNotHasKey('booking_status', $ownerRows[1]);
        self::assertFalse($ownerRows[1]['is_owned_by_client']);
        self::assertSame('Job Posting', $ownerRows[2]['service_title']);
        self::assertTrue($ownerRows[2]['is_owned_by_client']);
        self::assertSame('pending', $ownerRows[2]['booking_status']);
        self::assertTrue($otherRows[0]['is_client_booking']);
        self::assertFalse($otherRows[0]['is_owned_by_client']);
        self::assertSame('Career guidance', $otherRows[0]['service_title']);
        self::assertArrayNotHasKey('booking_status', $otherRows[0]);
        self::assertSame('Job Posting', $otherRows[1]['service_title']);
        self::assertArrayNotHasKey('booking_status', $otherRows[1]);
        self::assertFalse($otherRows[1]['is_owned_by_client']);
        self::assertSame('Job Posting', $otherRows[2]['service_title']);
        self::assertSame('pending', $otherRows[2]['booking_status']);
        self::assertFalse($otherRows[2]['is_owned_by_client']);
        self::assertArrayNotHasKey('client_id', $otherRows[0]);
        self::assertArrayNotHasKey('description', $otherRows[0]);
        self::assertArrayNotHasKey('client_id', $otherRows[2]);
        self::assertArrayNotHasKey('description', $otherRows[2]);
        self::assertCount(3, $otherRows);
    }

    public function testPublicMonthShowsPendingStateForOtherClientsWithoutPrivateDetails(): void
    {
        $database = new Database(new PDO('sqlite::memory:'));
        $pdo = $database->connection();
        $pdo->exec('CREATE TABLE schedules (schedule_date TEXT, start_time TEXT, end_time TEXT, status TEXT, type TEXT, title TEXT)');
        $pdo->exec('CREATE TABLE bookings (schedule_date TEXT, start_time TEXT, end_time TEXT, approval_status TEXT, client_id INTEGER, service_id INTEGER)');
        $pdo->exec('CREATE TABLE services (id INTEGER PRIMARY KEY, title TEXT, is_active INTEGER NOT NULL DEFAULT 1)');
        $pdo->exec("INSERT INTO services (id, title) VALUES (1, 'Career guidance'), (2, 'Job Posting')");
        $pdo->exec("INSERT INTO bookings VALUES ('2026-11-23', '08:00:00', '09:00:00', 'approved', 7, 1)");
        $pdo->exec("INSERT INTO bookings VALUES ('2026-11-23', '09:00:00', '10:00:00', 'approved', 8, 2)");
        $pdo->exec("INSERT INTO bookings VALUES ('2026-11-23', '10:00:00', '11:00:00', 'pending', 7, 2)");

        $ownerRows = array_map(
            static fn($schedule): array => $schedule->toPublicArray(),
            (new ScheduleRepository($database))->findPublicByMonth('2026-11', 7)
        );
        $otherRows = array_map(
            static fn($schedule): array => $schedule->toPublicArray(),
            (new ScheduleRepository($database))->findPublicByMonth('2026-11', 9)
        );
        $guestRows = array_map(
            static fn($schedule): array => $schedule->toPublicArray(),
            (new ScheduleRepository($database))->findPublicByMonth('2026-11')
        );

        self::assertSame('Career guidance', $ownerRows[0]['service_title']);
        self::assertTrue($ownerRows[0]['is_client_booking']);
        self::assertTrue($ownerRows[0]['is_owned_by_client']);
        self::assertSame('Job Posting', $ownerRows[1]['service_title']);
        self::assertArrayNotHasKey('booking_status', $ownerRows[1]);
        self::assertFalse($ownerRows[1]['is_owned_by_client']);
        self::assertSame('Job Posting', $ownerRows[2]['service_title']);
        self::assertTrue($ownerRows[2]['is_owned_by_client']);
        self::assertSame('pending', $ownerRows[2]['booking_status']);
        self::assertTrue($otherRows[0]['is_client_booking']);
        self::assertFalse($otherRows[0]['is_owned_by_client']);
        self::assertSame('Career guidance', $otherRows[0]['service_title']);
        self::assertArrayNotHasKey('booking_status', $otherRows[0]);
        self::assertSame('Job Posting', $otherRows[1]['service_title']);
        self::assertArrayNotHasKey('booking_status', $otherRows[1]);
        self::assertFalse($otherRows[1]['is_owned_by_client']);
        self::assertArrayNotHasKey('client_id', $otherRows[0]);
        self::assertArrayNotHasKey('description', $otherRows[0]);
        self::assertCount(3, $otherRows);
        self::assertSame('Job Posting', $otherRows[2]['service_title']);
        self::assertSame('pending', $otherRows[2]['booking_status']);
        self::assertCount(3, $guestRows);
        self::assertTrue($guestRows[0]['is_client_booking']);
        self::assertArrayNotHasKey('is_owned_by_client', $guestRows[0]);
        foreach (array_slice($guestRows, 0, 2) as $row) {
            self::assertArrayHasKey('service_title', $row);
            self::assertArrayNotHasKey('booking_status', $row);
        }
        self::assertSame('pending', $guestRows[2]['booking_status']);
        self::assertArrayNotHasKey('client_id', $guestRows[2]);
        self::assertArrayNotHasKey('description', $guestRows[2]);
    }

    public function testServiceScopedCalendarIncludesOnlyThatServiceAndTheRecruitmentPair(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec("INSERT INTO services (id, title) VALUES
            (1, 'Career guidance'),
            (2, 'Employment assistance'),
            (3, 'Local Recruitment Activity'),
            (4, 'Special Recruitment Activity')");
        $pdo->exec("INSERT INTO bookings (schedule_date, start_time, end_time, approval_status, service_id, client_id) VALUES
            ('2026-11-23', '08:00:00', '17:00:00', 'approved', 1, 7),
            ('2026-11-23', '08:00:00', '17:00:00', 'approved', 2, 8),
            ('2026-11-24', '08:00:00', '17:00:00', 'approved', 3, 7),
            ('2026-11-24', '08:00:00', '17:00:00', 'approved', 4, 8)");

        $careerRows = array_map(
            static fn($schedule): array => $schedule->toPublicArray(),
            (new ScheduleRepository($this->database))->findPublicByDate('2026-11-23', null, 1)
        );
        $recruitmentRows = array_map(
            static fn($schedule): array => $schedule->toPublicArray(),
            (new ScheduleRepository($this->database))->findPublicByDate('2026-11-24', null, 3)
        );

        self::assertCount(1, $careerRows);
        self::assertSame('Career guidance', $careerRows[0]['service_title']);
        self::assertCount(2, $recruitmentRows);
        self::assertSame(
            ['Local Recruitment Activity', 'Special Recruitment Activity'],
            array_column($recruitmentRows, 'service_title')
        );
    }

    public function testSuggestedDateBusyIntervalsExcludePendingRequests(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec("INSERT INTO schedules (schedule_date, start_time, end_time, status, type) VALUES ('2026-11-23', '09:00:00', '10:00:00', 'booked', 'meeting')");
        $pdo->exec("INSERT INTO bookings (schedule_date, start_time, end_time, approval_status) VALUES ('2026-11-23', '10:00:00', '11:00:00', 'pending')");
        $pdo->exec("INSERT INTO bookings (schedule_date, start_time, end_time, approval_status) VALUES ('2026-11-23', '11:00:00', '12:00:00', 'approved')");

        $rows = (new ScheduleRepository($this->database))->busyIntervals('2026-11-23', '2026-11-23');

        self::assertSame([
            ['schedule_date' => '2026-11-23', 'start_time' => '09:00:00', 'end_time' => '10:00:00'],
            ['schedule_date' => '2026-11-23', 'start_time' => '11:00:00', 'end_time' => '12:00:00'],
        ], $rows);
    }

    public function testServiceScopedBusyIntervalsExcludeDifferentServicesAndMergeRecruitment(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec("INSERT INTO services (id, title) VALUES
            (1, 'Career guidance'),
            (2, 'Employment assistance'),
            (3, 'Local Recruitment Activity'),
            (4, 'Special Recruitment Activity')");
        $pdo->exec("INSERT INTO bookings (schedule_date, start_time, end_time, approval_status, service_id) VALUES
            ('2026-11-23', '08:00:00', '17:00:00', 'approved', 1),
            ('2026-11-23', '08:00:00', '17:00:00', 'approved', 2),
            ('2026-11-24', '08:00:00', '17:00:00', 'approved', 4)");

        $careerIntervals = (new ScheduleRepository($this->database))->busyIntervals('2026-11-23', '2026-11-23', 1);
        $recruitmentIntervals = (new ScheduleRepository($this->database))->busyIntervals('2026-11-24', '2026-11-24', 3);

        self::assertCount(1, $careerIntervals);
        self::assertCount(1, $recruitmentIntervals);
        self::assertSame('2026-11-24', $recruitmentIntervals[0]['schedule_date']);
    }
}
