<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Config;
use App\Core\Database;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepositoryInterface;
use App\Repositories\BookingRepository;
use App\Repositories\BookingRepositoryInterface;
use App\Repositories\NotificationRepositoryInterface;
use App\Repositories\ServiceRepositoryInterface;
use App\Services\BookingService;
use App\Services\BookingDecisionEmailService;
use App\Services\BookingFileStorageInterface;
use App\Services\FileStorageService;
use App\Services\NotificationService;
use PDO;
use PHPUnit\Framework\TestCase;

final class BookingServiceTest extends TestCase
{
    private Database $database;

    protected function setUp(): void
    {
        $this->database = new Database(new PDO('sqlite::memory:'));
    }

    public function testCreateRejectsAnOverlappingFullDayAppointment(): void
    {
        $booking = $this->booking();
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->expects(self::once())->method('lockDate')->with($booking['schedule_date']);
        $bookings->expects(self::once())->method('overlaps')->with($booking['schedule_date'], '08:00:00', '17:00:00', null, 5)->willReturn(true);
        $bookings->expects(self::never())->method('create');

        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $notifications->expects(self::never())->method('notifyAdmins');
        $notifications->expects(self::never())->method('createClient');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::never())->method('record');
        $service = $this->service($bookings, $notifications, $audit);

        $this->expectException(ConflictException::class);
        $service->create(3, $booking, null, '127.0.0.1');
    }

    public function testCreateStoresPendingBookingAndNotifiesBothRecipients(): void
    {
        $booking = $this->booking();
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('overlaps')->willReturn(false);
        $bookings->expects(self::once())->method('create')->with(self::callback(
            static fn(array $booking): bool => $booking['company_name'] === 'Northstar Works'
        ))->willReturn(42);
        $bookings->expects(self::once())->method('addFiles')->with(42, []);
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $notifications->expects(self::once())->method('notifyAdmins')->with('booking.created', 'A new booking request is waiting for review.', 42);
        $notifications->expects(self::once())->method('createClient')->with(3, 'booking.submitted', 'Your booking request was submitted and is pending review.', 42);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(null, 'booking.create', 42, '127.0.0.1', 'client', 3);

        self::assertSame(42, $this->service($bookings, $notifications, $audit)->create(3, $booking, null, '127.0.0.1'));
    }

    public function testCreateRejectsPartialDayAppointments(): void
    {
        $booking = $this->booking();
        $booking['start_time'] = '09:00:00';
        $booking['end_time'] = '10:00:00';
        $service = $this->service(
            $this->createMock(BookingRepositoryInterface::class),
            $this->createMock(NotificationRepositoryInterface::class),
            $this->createMock(AuditLogRepositoryInterface::class)
        );

        $this->expectException(ValidationException::class);
        $service->create(3, $booking, null, '127.0.0.1');
    }

    public function testCreateRejectsWeekendAppointments(): void
    {
        $booking = $this->booking();
        $booking['schedule_date'] = (new \DateTimeImmutable('next saturday', new \DateTimeZone('Asia/Manila')))->format('Y-m-d');
        $service = $this->service(
            $this->createMock(BookingRepositoryInterface::class),
            $this->createMock(NotificationRepositoryInterface::class),
            $this->createMock(AuditLogRepositoryInterface::class)
        );

        $this->expectException(ValidationException::class);
        $service->create(3, $booking, null, '127.0.0.1');
    }

    public function testCreateRejectsFullDayAppointmentsAfterOfficeHoursStartToday(): void
    {
        $booking = $this->booking();
        $timezone = new \DateTimeZone('Asia/Manila');
        $booking['schedule_date'] = (new \DateTimeImmutable('today', $timezone))->format('Y-m-d');
        $booking['start_time'] = '08:00:00';
        $booking['end_time'] = '17:00:00';
        if ((new \DateTimeImmutable('now', $timezone))->format('H:i:s') < '08:00:00') {
            self::markTestSkipped('Office hours have not started on this clock.');
        }
        $service = $this->service(
            $this->createMock(BookingRepositoryInterface::class),
            $this->createMock(NotificationRepositoryInterface::class),
            $this->createMock(AuditLogRepositoryInterface::class)
        );

        $this->expectException(ValidationException::class);
        $service->create(3, $booking, null, '127.0.0.1');
    }

    public function testReviewCannotTransitionABookingTwice(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'service_title' => 'Local Recruitment Activity',
            'approval_status' => 'prebooked',
            'prebook_submitted_at' => '2026-11-20 09:00:00',
            'prebook_requirements' => [],
            'schedule_date' => '2026-11-20',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ]);
        $bookings->expects(self::once())->method('countPaymentReceipts')->with(42)->willReturn(1);
        $bookings->expects(self::once())->method('lockDate')->with('2026-11-20');
        $bookings->expects(self::once())->method('overlaps')->with('2026-11-20', '08:00:00', '17:00:00', 42, null)->willReturn(false);
        $bookings->expects(self::once())->method('transition')->with(42, 'approved', '', 1)->willReturn(false);
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $notifications->expects(self::never())->method('createClient');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::never())->method('record');

        $this->expectException(ConflictException::class);
        $this->service($bookings, $notifications, $audit)->review(42, 'approved', '', 1, '127.0.0.1');
    }

    public function testReviewApprovesSubmittedPrebookingAndNotifiesItsClient(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'service_id' => 7,
            'service_title' => 'Local Recruitment Activity',
            'approval_status' => 'prebooked',
            'prebook_submitted_at' => '2026-11-20 09:00:00',
            'prebook_requirements' => [],
            'schedule_date' => '2026-11-20',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ]);
        $bookings->expects(self::once())->method('countPaymentReceipts')->with(42)->willReturn(1);
        $bookings->expects(self::once())->method('lockDate')->with('2026-11-20');
        $bookings->expects(self::once())->method('overlaps')->with('2026-11-20', '08:00:00', '17:00:00', 42, 7)->willReturn(false);
        $bookings->expects(self::once())->method('transition')->with(42, 'approved', 'Confirmed', 1)->willReturn(true);
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $notifications->expects(self::once())->method('createClient')->with(3, 'booking.approved', 'Your booking request was approved. Admin remark: Confirmed', 42);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(1, 'booking.approved', 42, '127.0.0.1');

        $this->service($bookings, $notifications, $audit)->review(42, 'approved', 'Confirmed', 1, '127.0.0.1');
        self::assertFalse($this->database->connection()->inTransaction());
    }

    public function testCareerAndTrainingBookingsCanBeApprovedWithoutPrebookingOrPayment(): void
    {
        foreach (['Career guidance', 'Skills and training'] as $serviceTitle) {
            $bookings = $this->createMock(BookingRepositoryInterface::class);
            $bookings->method('findDetail')->with(42)->willReturn([
                'id' => 42,
                'client_id' => 3,
                'service_id' => 7,
                'service_title' => $serviceTitle,
                'approval_status' => 'pending',
                'schedule_date' => '2026-11-20',
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
            ]);
            $bookings->expects(self::never())->method('countPaymentReceipts');
            $bookings->expects(self::never())->method('countPrebookingFilesForBooking');
            $bookings->expects(self::once())->method('lockDate')->with('2026-11-20');
            $bookings->expects(self::once())->method('overlaps')->willReturn(false);
            $bookings->expects(self::once())->method('transition')
                ->with(42, 'approved', '', 1, true)->willReturn(true);
            $notifications = $this->createMock(NotificationRepositoryInterface::class);
            $notifications->expects(self::once())->method('createClient')->with(
                3,
                'booking.approved',
                'Your booking request was approved.',
                42
            );
            $audit = $this->createMock(AuditLogRepositoryInterface::class);
            $audit->expects(self::once())->method('record')->with(1, 'booking.approved', 42, '127.0.0.1');

            $this->service($bookings, $notifications, $audit)->review(42, 'approved', '', 1, '127.0.0.1');
        }
    }

    public function testCareerAndTrainingServicesCannotBePrebooked(): void
    {
        foreach (['Career guidance', 'Skills and training'] as $serviceTitle) {
            $bookings = $this->createMock(BookingRepositoryInterface::class);
            $bookings->method('findDetail')->willReturn([
                'id' => 42,
                'approval_status' => 'pending',
                'service_title' => $serviceTitle,
            ]);
            $bookings->expects(self::never())->method('prebook');

            try {
                $this->service(
                    $bookings,
                    $this->createMock(NotificationRepositoryInterface::class),
                    $this->createMock(AuditLogRepositoryInterface::class)
                )->prebook(42, 1, '127.0.0.1');
                self::fail('Career and training services must not enter pre-booking.');
            } catch (ValidationException $error) {
                self::assertSame('This service does not use pre-booking.', $error->getMessage());
            }
        }
    }

    public function testCareerAndTrainingClientsCannotSubmitPrebookingRequirements(): void
    {
        foreach (['Career guidance', 'Skills and training'] as $serviceTitle) {
            $bookings = $this->createMock(BookingRepositoryInterface::class);
            $bookings->method('findDetail')->willReturn([
                'id' => 42,
                'client_id' => 3,
                'service_title' => 'Local Recruitment Activity',
                'approval_status' => 'prebooked',
                'service_title' => $serviceTitle,
            ]);
            $bookings->expects(self::never())->method('submitPrebooking');

            try {
                $this->service(
                    $bookings,
                    $this->createMock(NotificationRepositoryInterface::class),
                    $this->createMock(AuditLogRepositoryInterface::class)
                )->submitPrebooking(42, 3, [], null, null, '127.0.0.1');
                self::fail('Career and training services must not request pre-booking submissions.');
            } catch (ConflictException $error) {
                self::assertSame('This service does not use pre-booking.', $error->getMessage());
            }
        }
    }

    public function testApprovalRequiresCompletedPrebookingSubmissionAndPaymentReceipt(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'service_title' => 'Local Recruitment Activity',
            'approval_status' => 'prebooked',
            'prebook_submitted_at' => null,
            'prebook_requirements' => ['Photo ID'],
        ]);
        $bookings->expects(self::never())->method('transition');
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);

        $this->expectException(ConflictException::class);
        $this->service($bookings, $notifications, $audit)->review(42, 'approved', '', 1, '127.0.0.1');
    }

    public function testApprovalRequiresAFileForEveryConfiguredDocument(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'service_title' => 'Local Recruitment Activity',
            'approval_status' => 'prebooked',
            'prebook_submitted_at' => '2026-11-20 09:00:00',
            'prebook_requirements' => ['Photo ID', 'Application form'],
            'schedule_date' => '2026-11-20',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ]);
        $bookings->expects(self::once())->method('countPaymentReceipts')->with(42)->willReturn(1);
        $bookings->expects(self::once())->method('countPrebookingFilesForBooking')->with(42)->willReturn(1);
        $bookings->expects(self::never())->method('transition');
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);

        $this->expectException(ConflictException::class);
        $this->service($bookings, $notifications, $audit)->review(42, 'approved', '', 1, '127.0.0.1');
    }

    public function testAdminCanRequestPostNocDocumentsForLraWithoutAdminConfiguration(): void
    {
        $upload = ['name' => 'signed-lra.pdf', 'tmp_name' => 'uploaded-file', 'error' => UPLOAD_ERR_OK, 'size' => 100];
        $storedNoc = [[
            'original_name' => 'signed-lra.pdf',
            'stored_name' => str_repeat('a', 64),
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
            'path' => 'C:\\private\\signed-lra.pdf',
        ]];
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'approval_status' => 'pending',
            'email' => 'client@example.com',
            'full_name' => 'Test Client',
            'service_title' => 'Local Recruitment Activity',
            'schedule_date' => '2026-11-20',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ]);
        $bookings->expects(self::once())->method('addSignedNocFile')->with(42, $storedNoc[0]);
        $bookings->expects(self::once())->method('prebook')->with(
            42,
            ["Mayor's Permit"],
            'After paying through the Accounting Office, upload a clear photo or scan of the official receipt.'
        )->willReturn(true);
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $notifications->expects(self::once())->method('createClient')->with(
            3,
            'booking.prebooked',
            'Your Local Recruitment Activity request is at the post-NOC document stage. Submit the required permit documents and Accounting Office receipt to continue.',
            42
        );
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(1, 'booking.prebooked', 42, '127.0.0.1');
        $mailer = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://schedpro.example.com']),
            function (string $email, string $subject, string $body, array $attachments = []): bool {
                self::assertFalse($this->database->connection()->inTransaction());
                self::assertSame('client@example.com', $email);
                self::assertSame('CPESCDO ORAS: Submit your post-NOC recruitment documents', $subject);
                self::assertStringContainsString("Mayor's Permit", $body);
                self::assertStringContainsString('Accounting Office', $body);
                self::assertStringContainsString('signed No Objection Certificate is attached', $body);
                self::assertSame([['name' => 'signed-lra.pdf', 'path' => 'C:\\private\\signed-lra.pdf']], $attachments);
                return true;
            }
        );
        $storage = $this->createMock(BookingFileStorageInterface::class);
        $storage->expects(self::once())->method('storeReceipt')->with($upload)->willReturn($storedNoc);
        $storage->expects(self::never())->method('deleteStored');

        self::assertTrue($this->service($bookings, $notifications, $audit, $mailer, $storage)->prebook(42, 1, '127.0.0.1', $upload));
        self::assertFalse($this->database->connection()->inTransaction());
    }

    public function testSraPostNocRequirementsIncludeMayorPermitAndDmwDocument(): void
    {
        $upload = ['name' => 'signed-sra.png', 'tmp_name' => 'uploaded-file', 'error' => UPLOAD_ERR_OK, 'size' => 100];
        $storedNoc = [[
            'original_name' => 'signed-sra.png',
            'stored_name' => str_repeat('b', 64),
            'mime_type' => 'image/png',
            'size_bytes' => 100,
            'path' => 'C:\\private\\signed-sra.png',
        ]];
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'approval_status' => 'pending',
            'email' => 'client@example.com',
            'full_name' => 'Test Client',
            'service_title' => 'Special Recruitment Activity',
        ]);
        $bookings->expects(self::once())->method('addSignedNocFile')->with(42, $storedNoc[0]);
        $bookings->expects(self::once())->method('prebook')->with(
            42,
            ["Mayor's Permit", 'Valid DMW permit or applicable DMW recruitment document'],
            'After paying through the Accounting Office, upload a clear photo or scan of the official receipt.'
        )->willReturn(true);
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $notifications->expects(self::once())->method('createClient');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(1, 'booking.prebooked', 42, '127.0.0.1');
        $storage = $this->createMock(BookingFileStorageInterface::class);
        $storage->expects(self::once())->method('storeReceipt')->with($upload)->willReturn($storedNoc);
        $storage->expects(self::never())->method('deleteStored');

        self::assertFalse($this->service($bookings, $notifications, $audit, null, $storage)->prebook(42, 1, '127.0.0.1', $upload));
    }

    public function testRecruitmentCannotBePrebookedWithoutUploadingTheSignedNoc(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->willReturn([
            'id' => 42,
            'approval_status' => 'pending',
            'service_title' => 'Local Recruitment Activity',
        ]);
        $bookings->expects(self::never())->method('addSignedNocFile');
        $bookings->expects(self::never())->method('prebook');

        $this->expectException(ValidationException::class);
        $this->service(
            $bookings,
            $this->createMock(NotificationRepositoryInterface::class),
            $this->createMock(AuditLogRepositoryInterface::class)
        )->prebook(42, 1, '127.0.0.1');
    }

    public function testOtherServicesStillRequireTheirPrebookingStage(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'service_title' => 'Employment assistance',
            'approval_status' => 'pending',
            'schedule_date' => '2026-11-20',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ]);
        $bookings->expects(self::never())->method('transition');
        $bookings->expects(self::never())->method('prebook');

        $this->expectException(ConflictException::class);
        $this->service($bookings, $this->createMock(NotificationRepositoryInterface::class), $this->createMock(AuditLogRepositoryInterface::class))
            ->review(42, 'approved', '', 1, '127.0.0.1');
    }

    public function testClientCannotSubmitPrebookingWithoutConfirmingEachRequirement(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'service_title' => 'Local Recruitment Activity',
            'approval_status' => 'prebooked',
            'prebook_requirements' => ['Photo ID', 'Application form'],
            'prebook_submitted_at' => null,
        ]);
        $bookings->expects(self::never())->method('submitPrebooking');
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);

        $this->expectException(ValidationException::class);
        $this->service($bookings, $notifications, $audit)->submitPrebooking(
            42,
            3,
            ['Photo ID'],
            null,
            null,
            '127.0.0.1'
        );
    }

    public function testReviewSendsDecisionEmailToClientAfterCommit(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'approval_status' => 'prebooked',
            'prebook_submitted_at' => '2026-12-10 09:00:00',
            'prebook_requirements' => [],
            'email' => 'client@example.com',
            'full_name' => 'Test Client',
            'service_title' => 'Career guidance',
            'schedule_date' => '2026-12-10',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ]);
        $bookings->method('countPaymentReceipts')->willReturn(1);
        $bookings->method('overlaps')->willReturn(false);
        $bookings->expects(self::once())->method('transition')->willReturn(true);
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $notifications->expects(self::once())->method('createClient');
        $letterPath = null;
        $mailer = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://schedpro.example.com']),
            function (string $email, string $subject, string $body, array $attachments = []) use (&$letterPath): bool {
                self::assertFalse($this->database->connection()->inTransaction());
                self::assertSame('client@example.com', $email);
                self::assertSame('CPESCDO ORAS: Your booking request was approved', $subject);
                self::assertCount(1, $attachments);
                self::assertSame('CPESCDO-Career-Service-Confirmation-42.docx', $attachments[0]['name']);
                self::assertFileExists($attachments[0]['path']);
                $letterPath = $attachments[0]['path'];
                return true;
            }
        );

        $sent = $this->service(
            $bookings,
            $notifications,
            $this->createMock(AuditLogRepositoryInterface::class),
            $mailer
        )->review(42, 'approved', '', 1, '127.0.0.1');

        self::assertTrue($sent);
        self::assertNotNull($letterPath);
        self::assertFileDoesNotExist($letterPath);
    }

    public function testApprovalRejectsARequestIfItsTimeWasBookedWhilePending(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'service_title' => 'Local Recruitment Activity',
            'approval_status' => 'prebooked',
            'prebook_submitted_at' => '2026-11-20 09:00:00',
            'prebook_requirements' => [],
            'schedule_date' => '2026-11-20',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ]);
        $bookings->expects(self::once())->method('countPaymentReceipts')->with(42)->willReturn(1);
        $bookings->expects(self::once())->method('lockDate')->with('2026-11-20');
        $bookings->expects(self::once())->method('overlaps')->with('2026-11-20', '08:00:00', '17:00:00', 42, null)->willReturn(true);
        $bookings->expects(self::never())->method('transition');
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $notifications->expects(self::never())->method('createClient');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);

        $this->expectException(ConflictException::class);
        $this->service($bookings, $notifications, $audit)->review(42, 'approved', '', 1, '127.0.0.1');
    }

    public function testRejectRequiresRemarkBeforeChangingStatus(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->willReturn(['id' => 42, 'client_id' => 3, 'schedule_date' => '2026-11-20']);
        $bookings->expects(self::never())->method('transition');
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);

        $this->expectException(\App\Exceptions\ValidationException::class);
        $this->service($bookings, $notifications, $audit)->review(42, 'rejected', '  ', 1, '127.0.0.1');
    }

    public function testDeclinedReviewCannotAttachAReceipt(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->willReturn(['id' => 42, 'client_id' => 3, 'schedule_date' => '2026-11-20']);
        $bookings->expects(self::never())->method('transition');
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);

        $this->expectException(\App\Exceptions\ValidationException::class);
        $this->service($bookings, $notifications, $audit)->review(
            42,
            'rejected',
            'Not available.',
            1,
            '127.0.0.1',
            ['name' => 'receipt.pdf']
        );
    }

    public function testApprovalNotificationMentionsTheAttachedReceipt(): void
    {
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $notifications->expects(self::once())->method('createClient')->with(
            3,
            'booking.approved',
            'Your booking request was approved. The admin sent you a schedule receipt. Preview or download it in My bookings. Admin remark: Confirmed',
            42
        );

        (new NotificationService($notifications))->clientReviewed(3, 42, 'approved', 'Confirmed', true);
    }

    public function testRequestingClientDetailsKeepsBookingPendingAndNotifiesClient(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'approval_status' => 'pending',
        ]);
        $bookings->expects(self::once())->method('requestClientDetails')->with(42, 'Please attach your resume.')->willReturn(true);
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $notifications->expects(self::once())->method('createClient')->with(
            3,
            'booking.details_requested',
            'Your booking request is still pending. Please update the requested details: Please attach your resume.',
            42
        );
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(1, 'booking.details_requested', 42, '127.0.0.1');

        $this->service($bookings, $notifications, $audit)->requestClientDetails(42, ' Please attach your resume. ', 1, '127.0.0.1');

        self::assertFalse($this->database->connection()->inTransaction());
    }

    public function testClientCanUpdatePurposeAndNotifyOfficeWhileDetailsAreRequested(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 3,
            'approval_status' => 'pending',
            'admin_remark' => 'Please attach your resume.',
        ]);
        $bookings->expects(self::once())->method('countFilesForBooking')->with(42)->willReturn(2);
        $bookings->expects(self::once())->method('updateClientDetails')->with(42, 3, 'Updated employment history.', 'Northstar Works')->willReturn(true);
        $bookings->expects(self::once())->method('addFiles')->with(42, []);
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $notifications->expects(self::once())->method('notifyAdmins')->with(
            'booking.details_updated',
            'A client updated the requested details for a booking.',
            42
        );
        $notifications->expects(self::once())->method('createClient')->with(
            3,
            'booking.details_updated',
            'Your updated details were sent to the office. Your booking is pending review.',
            42
        );
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(null, 'booking.details_updated', 42, '127.0.0.1', 'client', 3);

        $this->service($bookings, $notifications, $audit)->updateClientDetails(
            42,
            3,
            ' Updated employment history. ',
            null,
            '127.0.0.1',
            ' Northstar Works '
        );

        self::assertFalse($this->database->connection()->inTransaction());
    }

    public function testClientCannotUpdateAnotherClientsBooking(): void
    {
        $bookings = $this->createMock(BookingRepositoryInterface::class);
        $bookings->method('findDetail')->with(42)->willReturn([
            'id' => 42,
            'client_id' => 4,
            'approval_status' => 'pending',
            'admin_remark' => 'Please attach your resume.',
        ]);
        $bookings->expects(self::never())->method('updateClientDetails');
        $notifications = $this->createMock(NotificationRepositoryInterface::class);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);

        $this->expectException(NotFoundException::class);
        $this->service($bookings, $notifications, $audit)->updateClientDetails(
            42,
            3,
            'Updated employment history.',
            null,
            '127.0.0.1'
        );
    }

    public function testFileOwnershipIsScopedToTheBookingClient(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec('CREATE TABLE bookings (id INTEGER PRIMARY KEY, client_id INTEGER NOT NULL)');
        $pdo->exec('CREATE TABLE booking_files (id INTEGER PRIMARY KEY, booking_id INTEGER NOT NULL, is_prebook_submission INTEGER NOT NULL DEFAULT 0)');
        $pdo->exec('CREATE TABLE booking_receipts (id INTEGER PRIMARY KEY, booking_id INTEGER NOT NULL)');
        $pdo->exec('INSERT INTO bookings (id, client_id) VALUES (10, 3)');
        $pdo->exec('INSERT INTO booking_files (id, booking_id) VALUES (55, 10)');
        $pdo->exec('INSERT INTO booking_receipts (id, booking_id) VALUES (75, 10)');
        $repository = new BookingRepository($this->database);

        self::assertTrue($repository->canClientAccessFile(55, 3));
        self::assertFalse($repository->canClientAccessFile(55, 4));
        self::assertFalse($repository->canClientAccessFile(56, 3));
        self::assertTrue($repository->canClientAccessReceipt(75, 3));
        self::assertFalse($repository->canClientAccessReceipt(75, 4));
        self::assertFalse($repository->canClientAccessReceipt(76, 3));
    }

    public function testClientBookingListReturnsReceiptMetadataWithoutStoragePaths(): void
    {
        $pdo = $this->database->connection();
        $pdo->exec('CREATE TABLE bookings (id INTEGER PRIMARY KEY, client_id INTEGER, service_id INTEGER, meeting_type_id INTEGER, schedule_date TEXT, start_time TEXT, end_time TEXT, company_name TEXT, purpose TEXT, approval_status TEXT, admin_remark TEXT, prebook_requirements TEXT, prebook_payment_instructions TEXT, prebook_confirmations TEXT, prebook_submitted_at TEXT, created_at TEXT)');
        $pdo->exec('CREATE TABLE services (id INTEGER PRIMARY KEY, title TEXT)');
        $pdo->exec('CREATE TABLE meeting_types (id INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec('CREATE TABLE booking_files (id INTEGER PRIMARY KEY, booking_id INTEGER, original_name TEXT, mime_type TEXT, size_bytes INTEGER, is_prebook_submission INTEGER NOT NULL DEFAULT 0, is_signed_noc INTEGER NOT NULL DEFAULT 0)');
        $pdo->exec('CREATE TABLE booking_receipts (id INTEGER PRIMARY KEY, booking_id INTEGER, original_name TEXT, mime_type TEXT, size_bytes INTEGER, receipt_type TEXT, created_at TEXT, stored_name TEXT)');
        $pdo->exec("INSERT INTO services (id, title) VALUES (1, 'Career guidance')");
        $pdo->exec("INSERT INTO meeting_types (id, name) VALUES (1, 'In-person')");
        $pdo->exec("INSERT INTO bookings (id, client_id, service_id, meeting_type_id, schedule_date, start_time, end_time, company_name, purpose, approval_status, admin_remark, created_at) VALUES (42, 3, 1, 1, '2026-11-20', '09:00:00', '10:00:00', 'Northstar Works', 'Consultation', 'approved', 'Confirmed', '2026-11-18 10:00:00')");
        $pdo->exec("INSERT INTO booking_files (id, booking_id, original_name, mime_type, size_bytes, is_signed_noc) VALUES (81, 42, 'signed-noc.pdf', 'application/pdf', 2048, 1)");
        $pdo->exec("INSERT INTO booking_receipts VALUES (75, 42, 'schedule-receipt.pdf', 'application/pdf', 2048, 'schedule', '2026-11-18 10:01:00', 'private-storage-name')");

        $bookings = (new BookingRepository($this->database))->findMine(3);

        self::assertCount(1, $bookings);
        self::assertSame('Northstar Works', $bookings[0]['company_name']);
        self::assertSame('signed-noc.pdf', $bookings[0]['files'][0]['original_name']);
        self::assertSame(1, $bookings[0]['files'][0]['is_signed_noc']);
        self::assertSame('schedule-receipt.pdf', $bookings[0]['receipts'][0]['original_name']);
        self::assertSame('schedule', $bookings[0]['receipts'][0]['receipt_type']);
        self::assertArrayNotHasKey('stored_name', $bookings[0]['receipts'][0]);
    }

    private function service(
        BookingRepositoryInterface $bookings,
        NotificationRepositoryInterface $notificationRepository,
        AuditLogRepositoryInterface $audit,
        ?BookingDecisionEmailService $decisionEmails = null,
        ?BookingFileStorageInterface $files = null
    ): BookingService {
        $catalogue = $this->createMock(ServiceRepositoryInterface::class);
        $catalogue->method('isActiveService')->willReturn(true);
        $catalogue->method('isActiveMeetingType')->willReturn(true);

        return new BookingService(
            $this->database,
            $bookings,
            $catalogue,
            $files ?? new FileStorageService(new Config([])),
            new NotificationService($notificationRepository),
            $audit,
            $decisionEmails
        );
    }

    /** @return array<string, int|string> */
    private function booking(): array
    {
        $date = new \DateTimeImmutable('tomorrow', new \DateTimeZone('Asia/Manila'));
        while ((int)$date->format('N') >= 6) {
            $date = $date->modify('+1 day');
        }
        return [
            'service_id' => 5,
            'meeting_type_id' => 2,
            'schedule_date' => $date->format('Y-m-d'),
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'company_name' => 'Northstar Works',
            'purpose' => 'Discuss employment support.',
        ];
    }
}
