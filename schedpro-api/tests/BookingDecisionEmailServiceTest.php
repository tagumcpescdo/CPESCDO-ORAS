<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Config;
use App\Services\BookingDecisionEmailService;
use PHPUnit\Framework\TestCase;

final class BookingDecisionEmailServiceTest extends TestCase
{
    public function testDeclineEmailGoesToTheBookingClientAndIncludesAdminRemark(): void
    {
        $sent = null;
        $service = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://schedpro.example.com']),
            static function (string $email, string $subject, string $body, array $attachments = []) use (&$sent): bool {
                $sent = [$email, $subject, $body, $attachments];
                return true;
            }
        );

        $result = $service->sendDecision([
            'email' => 'client@example.com',
            'full_name' => 'Test Client',
            'service_title' => 'Local Recruitment Activity',
            'schedule_date' => '2026-12-10',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ], 'rejected', 'Please select another date.');

        self::assertTrue($result);
        self::assertSame('client@example.com', $sent[0]);
        self::assertSame('CPESCDO ORAS: Your booking request was declined', $sent[1]);
        self::assertStringContainsString('has been declined.', $sent[2]);
        self::assertStringContainsString('signing in to CPESCDO ORAS', $sent[2]);
        self::assertStringContainsString('Please select another date.', $sent[2]);
        self::assertStringContainsString('https://schedpro.example.com', $sent[2]);
    }

    public function testApprovalEmailUsesRecipientAndDecisionFromBooking(): void
    {
        $sent = null;
        $service = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://schedpro.example.com']),
            static function (string $email, string $subject, string $body, array $attachments = []) use (&$sent): bool {
                $sent = [$email, $subject, $body, $attachments];
                return true;
            }
        );

        self::assertTrue($service->sendDecision([
            'email' => 'different-recipient@example.com',
            'full_name' => 'Another Client',
            'schedule_date' => '2026-12-11',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ], 'approved', 'Confirmed.'));

        self::assertSame('different-recipient@example.com', $sent[0]);
        self::assertSame('CPESCDO ORAS: Your booking request was approved', $sent[1]);
        self::assertStringContainsString('Confirmed.', $sent[2]);
        self::assertStringContainsString('https://schedpro.example.com', $sent[2]);
    }

    public function testApprovalEmailIncludesTheAdminScheduleReceiptAttachment(): void
    {
        $sentAttachments = null;
        $service = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://schedpro.example.com']),
            static function (string $email, string $subject, string $body, array $attachments) use (&$sentAttachments): bool {
                $sentAttachments = $attachments;
                return true;
            }
        );

        self::assertTrue($service->sendDecision([
            'email' => 'client@example.com',
            'schedule_date' => '2026-12-11',
        ], 'approved', '', [[
            'name' => 'schedule-receipt.pdf',
            'path' => 'C:\\private\\schedule-receipt.pdf',
        ]]));

        self::assertSame([[
            'name' => 'schedule-receipt.pdf',
            'path' => 'C:\\private\\schedule-receipt.pdf',
        ]], $sentAttachments);
    }

    public function testCareerApprovalEmailAttachesTheGeneratedConfirmationLetter(): void
    {
        $attachment = null;
        $service = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://schedpro.example.com']),
            static function (string $email, string $subject, string $body, array $attachments) use (&$attachment): bool {
                self::assertSame('client@example.com', $email);
                self::assertStringContainsString('confirmation letter is attached', $body);
                self::assertCount(1, $attachments);
                self::assertSame('CPESCDO-Career-Service-Confirmation-417.docx', $attachments[0]['name']);
                self::assertFileExists($attachments[0]['path']);
                $attachment = $attachments[0]['path'];
                return true;
            }
        );

        self::assertTrue($service->sendDecision([
            'id' => 417,
            'email' => 'client@example.com',
            'full_name' => 'Jamie Dela Cruz',
            'service_title' => 'Career guidance',
            'schedule_date' => '2026-12-28',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'purpose' => 'Career service: Work Immersion Deployment',
        ], 'approved', 'Confirmed.'));
        self::assertNotNull($attachment);
        self::assertFileDoesNotExist($attachment);
    }

    public function testNonCareerApprovalDoesNotAttachCareerConfirmationLetter(): void
    {
        $attachments = null;
        $service = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://schedpro.example.com']),
            static function (string $email, string $subject, string $body, array $sentAttachments) use (&$attachments): bool {
                $attachments = $sentAttachments;
                return true;
            }
        );

        self::assertTrue($service->sendDecision([
            'id' => 418,
            'email' => 'client@example.com',
            'full_name' => 'Jamie Dela Cruz',
            'service_title' => 'Local Recruitment Activity',
            'schedule_date' => '2026-12-28',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ], 'approved', 'Confirmed.'));
        self::assertSame([], $attachments);
    }

    public function testPostNocEmailIncludesRequirementsAndAccountingReceiptInstructions(): void
    {
        $sent = null;
        $service = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://schedpro.example.com']),
            static function (string $email, string $subject, string $body, array $attachments = []) use (&$sent): bool {
                $sent = [$email, $subject, $body, $attachments];
                return true;
            }
        );

        self::assertTrue($service->sendPrebooked([
            'email' => 'client@example.com',
            'full_name' => 'Test Client',
            'service_title' => 'Local Recruitment Activity',
            'schedule_date' => '2026-12-11',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ], ['Photo ID', 'Application form'], 'Pay at the office.', [[
            'name' => 'signed-lra-noc.pdf',
            'path' => 'C:\\private\\signed-lra-noc.pdf',
        ]]));

        self::assertSame('client@example.com', $sent[0]);
        self::assertSame('CPESCDO ORAS: Submit your post-NOC recruitment documents', $sent[1]);
        self::assertStringContainsString('ready for post-NOC document submission.', $sent[2]);
        self::assertStringContainsString('signed No Objection Certificate is attached', $sent[2]);
        self::assertStringContainsString('download it from your booking', $sent[2]);
        self::assertStringContainsString('1. Photo ID', $sent[2]);
        self::assertStringContainsString('2. Application form', $sent[2]);
        self::assertStringContainsString('Pay at the office.', $sent[2]);
        self::assertStringContainsString('not confirmed until', $sent[2]);
        self::assertStringContainsString('https://schedpro.example.com', $sent[2]);
        self::assertSame([[
            'name' => 'signed-lra-noc.pdf',
            'path' => 'C:\\private\\signed-lra-noc.pdf',
        ]], $sent[3]);
    }

    public function testRecruitmentPostNocEmailIsNotSentWithoutTheSignedNocAttachment(): void
    {
        $mailerCalled = false;
        $service = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://schedpro.example.com']),
            static function () use (&$mailerCalled): bool {
                $mailerCalled = true;
                return true;
            }
        );

        self::assertFalse($service->sendPrebooked([
            'email' => 'client@example.com',
            'full_name' => 'Test Client',
            'service_title' => 'Special Recruitment Activity',
            'schedule_date' => '2026-12-11',
        ], ["Mayor's Permit"], 'Pay at the office.'));
        self::assertFalse($mailerCalled);
    }
}
