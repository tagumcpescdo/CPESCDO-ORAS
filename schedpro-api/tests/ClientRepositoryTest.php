<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Database;
use App\Repositories\ClientRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class ClientRepositoryTest extends TestCase
{
    public function testFindAllWithBookingsIncludesUsersAndBookingTimestampsWithoutCredentials(): void
    {
        $database = new Database(new PDO('sqlite::memory:'));
        $pdo = $database->connection();
        $pdo->exec(
            'CREATE TABLE clients (
                id INTEGER PRIMARY KEY,
                full_name TEXT NOT NULL,
                email TEXT NOT NULL,
                phone TEXT NOT NULL,
                password_hash TEXT NOT NULL,
                firebase_uid TEXT,
                created_at TEXT NOT NULL
            )'
        );
        $pdo->exec(
            'CREATE TABLE bookings (
                id INTEGER PRIMARY KEY,
                client_id INTEGER NOT NULL,
                service_id INTEGER NOT NULL,
                meeting_type_id INTEGER NOT NULL,
                schedule_date TEXT NOT NULL,
                start_time TEXT NOT NULL,
                end_time TEXT NOT NULL,
                company_name TEXT,
                purpose TEXT NOT NULL,
                approval_status TEXT NOT NULL,
                created_at TEXT NOT NULL,
                reviewed_at TEXT
            )'
        );
        $pdo->exec('CREATE TABLE services (id INTEGER PRIMARY KEY, title TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE meeting_types (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $pdo->exec(
            "INSERT INTO clients VALUES
                (1, 'Alex Client', 'alex@example.com', '09120000000', 'secret-hash', 'secret-uid', '2026-01-01 09:00:00'),
                (2, 'No Booking', 'none@example.com', '09121111111', 'another-hash', NULL, '2026-01-02 09:00:00')"
        );
        $pdo->exec("INSERT INTO services VALUES (4, 'Career guidance')");
        $pdo->exec("INSERT INTO meeting_types VALUES (2, 'In-person')");
        $pdo->exec(
            "INSERT INTO bookings VALUES
                (7, 1, 4, 2, '2026-12-10', '08:00:00', '17:00:00', 'Northstar Works', 'Career advice', 'approved', '2026-12-01 10:00:00', '2026-12-02 11:00:00')"
        );

        $rows = (new ClientRepository($database))->findAllWithBookings();

        self::assertCount(2, $rows);
        self::assertSame(1, (int)$rows[0]['client_id']);
        self::assertSame(7, (int)$rows[0]['booking_id']);
        self::assertSame('Northstar Works', $rows[0]['company_name']);
        self::assertSame('2026-12-01 10:00:00', $rows[0]['requested_at']);
        self::assertSame('2026-12-02 11:00:00', $rows[0]['reviewed_at']);
        self::assertNull($rows[1]['booking_id']);
        self::assertArrayNotHasKey('password_hash', $rows[0]);
        self::assertArrayNotHasKey('firebase_uid', $rows[0]);
    }

    public function testGoogleIdentityCanBeRelinkedForMatchingVerifiedEmail(): void
    {
        $database = new Database(new PDO('sqlite::memory:'));
        $pdo = $database->connection();
        $pdo->exec(
            'CREATE TABLE clients (
                id INTEGER PRIMARY KEY,
                full_name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                phone TEXT NOT NULL,
                password_hash TEXT NOT NULL,
                firebase_uid TEXT UNIQUE,
                email_verified_at TEXT
            )'
        );
        $pdo->exec(
            "INSERT INTO clients (id, full_name, email, phone, password_hash, firebase_uid)
             VALUES (6, 'Test Client', 'client@example.com', '09123456789', 'hash', 'old-firebase-uid')"
        );

        $updated = (new ClientRepository($database))->replaceFirebaseUidAfterEmailVerification(
            6,
            'client@example.com',
            'new-firebase-uid'
        );
        $client = $pdo->query('SELECT firebase_uid, email_verified_at FROM clients WHERE id = 6')->fetch();

        self::assertTrue($updated);
        self::assertSame('new-firebase-uid', $client['firebase_uid']);
        self::assertNotNull($client['email_verified_at']);
    }

    public function testGoogleIdentityCannotRelinkWhenEmailDoesNotMatchClient(): void
    {
        $database = new Database(new PDO('sqlite::memory:'));
        $pdo = $database->connection();
        $pdo->exec(
            'CREATE TABLE clients (
                id INTEGER PRIMARY KEY,
                full_name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                phone TEXT NOT NULL,
                password_hash TEXT NOT NULL,
                firebase_uid TEXT UNIQUE,
                email_verified_at TEXT
            )'
        );
        $pdo->exec(
            "INSERT INTO clients (id, full_name, email, phone, password_hash, firebase_uid)
             VALUES (6, 'Test Client', 'client@example.com', '09123456789', 'hash', 'old-firebase-uid')"
        );

        $updated = (new ClientRepository($database))->replaceFirebaseUidAfterEmailVerification(
            6,
            'different@example.com',
            'new-firebase-uid'
        );
        $uid = $pdo->query('SELECT firebase_uid FROM clients WHERE id = 6')->fetchColumn();

        self::assertFalse($updated);
        self::assertSame('old-firebase-uid', $uid);
    }
}
