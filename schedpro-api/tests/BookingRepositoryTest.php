<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Database;
use App\Repositories\BookingRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class BookingRepositoryTest extends TestCase
{
    private Database $database;
    private BookingRepository $bookings;

    protected function setUp(): void
    {
        $this->database = new Database(new PDO('sqlite::memory:'));
        $pdo = $this->database->connection();
        $pdo->exec('CREATE TABLE schedules (id INTEGER PRIMARY KEY, schedule_date TEXT, start_time TEXT, end_time TEXT, status TEXT)');
        $pdo->exec('CREATE TABLE bookings (id INTEGER PRIMARY KEY, service_id INTEGER, schedule_date TEXT, start_time TEXT, end_time TEXT, approval_status TEXT)');
        $pdo->exec('CREATE TABLE services (id INTEGER PRIMARY KEY, title TEXT)');
        $pdo->exec("INSERT INTO services VALUES (1, 'Local Recruitment Activity'), (2, 'Special Recruitment Activity'), (3, 'Career guidance'), (4, 'Job Posting')");
        $this->bookings = new BookingRepository($this->database);
    }

    public function testAllowsAnyDifferentServiceButBlocksTheSameService(): void
    {
        $this->database->connection()->exec(
            "INSERT INTO bookings VALUES (1, 1, '2026-12-10', '08:00:00', '17:00:00', 'approved')"
        );

        self::assertFalse($this->bookings->overlaps('2026-12-10', '08:00:00', '17:00:00', null, 2));
        self::assertFalse($this->bookings->overlaps('2026-12-10', '08:00:00', '17:00:00', null, 3));
        self::assertTrue($this->bookings->overlaps('2026-12-10', '08:00:00', '17:00:00', null, 1));
        self::assertFalse($this->bookings->overlaps('2026-12-10', '08:00:00', '17:00:00', 1, 1));
    }

    public function testPendingRequestsDoNotBlockAndApprovedBookingsOnlyBlockTheirService(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec("INSERT INTO bookings VALUES (1, 1, '2026-12-10', '08:00:00', '17:00:00', 'pending')");
        $pdo->exec("INSERT INTO bookings VALUES (2, 3, '2026-12-11', '08:00:00', '17:00:00', 'approved')");

        self::assertFalse($this->bookings->overlaps('2026-12-10', '08:00:00', '17:00:00', null, 1));
        self::assertFalse($this->bookings->overlaps('2026-12-11', '08:00:00', '17:00:00', null, 2));
        self::assertFalse($this->bookings->overlaps('2026-12-11', '08:00:00', '17:00:00', null, 4));
        self::assertTrue($this->bookings->overlaps('2026-12-11', '08:00:00', '17:00:00', null, 3));
        self::assertFalse($this->bookings->overlaps('2026-12-12', '08:00:00', '17:00:00', null, 3));
    }

    public function testPendingRequestOnlyBlocksItsOwnClientFromRepeatingTheService(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec('ALTER TABLE bookings ADD COLUMN client_id INTEGER');
        $pdo->exec(
            "INSERT INTO bookings (id, service_id, schedule_date, start_time, end_time, approval_status, client_id)
             VALUES (1, 1, '2026-12-10', '08:00:00', '17:00:00', 'pending', 7)"
        );

        self::assertFalse($this->bookings->overlaps('2026-12-10', '08:00:00', '17:00:00', null, 1, 8));
        self::assertTrue($this->bookings->overlaps('2026-12-10', '08:00:00', '17:00:00', null, 1, 7));
    }

    public function testCreatePersistsTheOptionalCompanyName(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec('ALTER TABLE bookings ADD COLUMN client_id INTEGER');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN meeting_type_id INTEGER');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN company_name TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN purpose TEXT');

        $this->bookings->create([
            'client_id' => 7,
            'service_id' => 3,
            'meeting_type_id' => 1,
            'schedule_date' => '2026-12-10',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'company_name' => 'Northstar Works',
            'purpose' => 'Employment support',
        ]);

        self::assertSame('Northstar Works', $pdo->query('SELECT company_name FROM bookings')->fetchColumn());
    }

    public function testAdminBookedScheduleStillBlocksRecruitmentActivity(): void
    {
        $this->database->connection()->exec(
            "INSERT INTO schedules VALUES (1, '2026-12-10', '08:00:00', '17:00:00', 'booked')"
        );

        self::assertTrue($this->bookings->overlaps('2026-12-10', '08:00:00', '17:00:00', null, 1));
    }

    public function testFindDetailReturnsRequestAndReviewTimestamps(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec('ALTER TABLE bookings ADD COLUMN client_id INTEGER');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN meeting_type_id INTEGER');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN purpose TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN company_name TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN admin_remark TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN prebook_requirements TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN prebook_payment_instructions TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN prebook_confirmations TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN prebook_submitted_at TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN created_at TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN reviewed_at TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN reviewed_by INTEGER');
        $pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, full_name TEXT, email TEXT, phone TEXT)');
        $pdo->exec('CREATE TABLE admins (id INTEGER PRIMARY KEY, username TEXT, full_name TEXT)');
        $pdo->exec('CREATE TABLE meeting_types (id INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec('CREATE TABLE booking_files (id INTEGER PRIMARY KEY, booking_id INTEGER, original_name TEXT, mime_type TEXT, size_bytes INTEGER, is_prebook_submission INTEGER NOT NULL DEFAULT 0, is_signed_noc INTEGER NOT NULL DEFAULT 0)');
        $pdo->exec('CREATE TABLE booking_receipts (id INTEGER PRIMARY KEY, booking_id INTEGER, original_name TEXT, mime_type TEXT, size_bytes INTEGER, receipt_type TEXT, created_at TEXT)');
        $pdo->exec('CREATE TABLE service_booking_requirements (service_id INTEGER, requirements_json TEXT, payment_instructions TEXT)');
        $pdo->exec("INSERT INTO clients VALUES (1, 'Test Client', 'client@example.com', '09120000000')");
        $pdo->exec("INSERT INTO admins VALUES (5, 'reviewer', 'Reviewing Admin')");
        $pdo->exec("INSERT INTO meeting_types VALUES (1, 'In-person')");
        $pdo->exec("INSERT INTO booking_files (booking_id, original_name, mime_type, size_bytes, is_signed_noc) VALUES (1, 'signed-noc.pdf', 'application/pdf', 100, 1)");
        $pdo->exec(
            "INSERT INTO bookings (id, client_id, service_id, meeting_type_id, schedule_date, start_time, end_time, company_name, purpose, approval_status, admin_remark, created_at, reviewed_at, reviewed_by)
             VALUES (1, 1, 1, 1, '2026-12-10', '08:00:00', '17:00:00', 'Northstar Works', 'Career support', 'approved', '', '2026-12-01 09:15:00', '2026-12-02 10:20:00', 5)"
        );

        $detail = $this->bookings->findDetail(1, true);

        self::assertIsArray($detail);
        self::assertSame('2026-12-01 09:15:00', $detail['created_at']);
        self::assertSame('Northstar Works', $detail['company_name']);
        self::assertSame('2026-12-02 10:20:00', $detail['reviewed_at']);
        self::assertSame([], $detail['service_requirements']);
        self::assertNull($detail['service_payment_instructions']);
        self::assertSame('Reviewing Admin', $detail['reviewer_full_name']);
        self::assertSame('reviewer', $detail['reviewer_username']);
        self::assertSame(1, $detail['files'][0]['is_signed_noc']);
        self::assertArrayNotHasKey('reviewer_full_name', $this->bookings->findDetail(1));

        $requests = $this->bookings->findRequests('approved', true);
        self::assertCount(1, $requests);
        self::assertSame('Reviewing Admin', $requests[0]['reviewer_full_name']);
        self::assertArrayNotHasKey('reviewer_full_name', $this->bookings->findRequests('approved')[0]);
    }

    public function testClientDetailsUpdateClearsThePendingRequestMarker(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec('ALTER TABLE bookings ADD COLUMN client_id INTEGER');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN purpose TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN company_name TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN admin_remark TEXT');
        $pdo->exec(
            "INSERT INTO bookings (id, service_id, schedule_date, start_time, end_time, approval_status, client_id, purpose)
             VALUES (42, 3, '2026-12-10', '08:00:00', '17:00:00', 'pending', 7, 'Initial purpose')"
        );
        $pdo->exec('CREATE TABLE booking_files (id INTEGER PRIMARY KEY, booking_id INTEGER, is_prebook_submission INTEGER NOT NULL DEFAULT 0)');
        $pdo->exec('INSERT INTO booking_files (booking_id) VALUES (42), (42)');

        self::assertSame(2, $this->bookings->countFilesForBooking(42));
        self::assertTrue($this->bookings->requestClientDetails(42, 'Please attach your resume.'));
        self::assertTrue($this->bookings->updateClientDetails(42, 7, 'Updated employment history.', 'Northstar Works'));

        $booking = $pdo->query('SELECT purpose, company_name, approval_status, admin_remark FROM bookings WHERE id = 42')->fetch(PDO::FETCH_ASSOC);
        self::assertSame('Updated employment history.', $booking['purpose']);
        self::assertSame('Northstar Works', $booking['company_name']);
        self::assertSame('pending', $booking['approval_status']);
        self::assertNull($booking['admin_remark']);
        self::assertFalse($this->bookings->updateClientDetails(42, 8, 'Unauthorized update.'));
    }

    public function testPostNocFileCountExcludesOriginalRequestAttachments(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec('CREATE TABLE booking_files (id INTEGER PRIMARY KEY, booking_id INTEGER, is_prebook_submission INTEGER NOT NULL DEFAULT 0)');
        $pdo->exec('INSERT INTO booking_files (booking_id, is_prebook_submission) VALUES (42, 0), (42, 1)');

        self::assertSame(1, $this->bookings->countPrebookingFilesForBooking(42));
    }

    public function testPostNocAttachmentsAreMarkedSeparatelyFromOriginalFiles(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec('CREATE TABLE booking_files (id INTEGER PRIMARY KEY, booking_id INTEGER, original_name TEXT, stored_name TEXT, mime_type TEXT, size_bytes INTEGER, is_prebook_submission INTEGER NOT NULL DEFAULT 0, is_signed_noc INTEGER NOT NULL DEFAULT 0)');
        $this->bookings->addFiles(42, [[
            'original_name' => 'initial.pdf',
            'stored_name' => 'initial',
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
        ]]);
        $this->bookings->addPrebookingFiles(42, [[
            'original_name' => 'permit.pdf',
            'stored_name' => 'permit',
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
        ]]);
        $this->bookings->addSignedNocFile(42, [
            'original_name' => 'signed-noc.pdf',
            'stored_name' => 'signed-noc',
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
        ]);

        self::assertSame(3, $this->bookings->countFilesForBooking(42));
        self::assertSame(1, $this->bookings->countPrebookingFilesForBooking(42));
        self::assertSame(1, (int)$pdo->query("SELECT is_signed_noc FROM booking_files WHERE original_name = 'signed-noc.pdf'")->fetchColumn());
    }

    public function testPrebookingStoresServiceSnapshotAndOneClientSubmission(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec('ALTER TABLE bookings ADD COLUMN client_id INTEGER');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN prebook_requirements TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN prebook_payment_instructions TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN prebook_confirmations TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN prebook_submitted_at TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN admin_remark TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN reviewed_by INTEGER');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN reviewed_at TEXT');
        $pdo->exec("INSERT INTO bookings (id, service_id, schedule_date, start_time, end_time, approval_status, client_id) VALUES (42, 3, '2026-12-10', '08:00:00', '17:00:00', 'pending', 7)");
        $pdo->exec('CREATE TABLE booking_receipts (id INTEGER PRIMARY KEY, booking_id INTEGER, receipt_type TEXT)');
        $pdo->exec("INSERT INTO booking_receipts (booking_id, receipt_type) VALUES (42, 'payment')");

        self::assertTrue($this->bookings->prebook(42, ['Photo ID', 'Application form'], 'Pay at the office.'));
        $prebook = $pdo->query('SELECT approval_status, prebook_requirements, prebook_payment_instructions FROM bookings WHERE id = 42')->fetch(PDO::FETCH_ASSOC);
        self::assertSame('prebooked', $prebook['approval_status']);
        self::assertSame(['Photo ID', 'Application form'], json_decode($prebook['prebook_requirements'], true));
        self::assertSame('Pay at the office.', $prebook['prebook_payment_instructions']);
        self::assertFalse($this->bookings->transition(42, 'approved', '', 1));

        self::assertTrue($this->bookings->submitPrebooking(42, 7, ['Photo ID', 'Application form']));
        self::assertFalse($this->bookings->submitPrebooking(42, 7, ['Photo ID', 'Application form']));
        self::assertSame(1, $this->bookings->countPaymentReceipts(42));
        self::assertTrue($this->bookings->transition(42, 'approved', 'Reviewed', 1));
        self::assertSame('approved', $pdo->query('SELECT approval_status FROM bookings WHERE id = 42')->fetchColumn());
    }

    public function testDirectApprovalCanApprovePendingBookingsWhenEnabled(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec('ALTER TABLE bookings ADD COLUMN admin_remark TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN prebook_submitted_at TEXT');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN reviewed_by INTEGER');
        $pdo->exec('ALTER TABLE bookings ADD COLUMN reviewed_at TEXT');
        $pdo->exec(
            "INSERT INTO bookings (id, service_id, schedule_date, start_time, end_time, approval_status)
             VALUES (42, 3, '2026-12-10', '08:00:00', '17:00:00', 'pending')"
        );

        self::assertFalse($this->bookings->transition(42, 'approved', '', 1));
        self::assertTrue($this->bookings->transition(42, 'approved', '', 1, true));
        self::assertSame('approved', $pdo->query('SELECT approval_status FROM bookings WHERE id = 42')->fetchColumn());
    }
}
