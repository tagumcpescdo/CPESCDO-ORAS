<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Config;
use App\Repositories\BookingRepositoryInterface;
use App\Services\BookingDecisionEmailService;
use App\Services\BookingReminderService;
use PHPUnit\Framework\TestCase;

final class BookingReminderServiceTest extends TestCase
{
    public function testSuccessfulReminderIsRecordedOnce(): void
    {
        $booking = [
            'id' => 42,
            'email' => 'client@example.com',
            'full_name' => 'Test Client',
            'service_title' => 'Career guidance',
            'meeting_type' => 'In-person',
            'schedule_date' => '2026-12-07',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ];
        $repository = $this->createMock(BookingRepositoryInterface::class);
        $repository->expects(self::once())->method('findApprovedForReminder')->with('2026-12-07')->willReturn([$booking]);
        $repository->expects(self::once())->method('markReminderEmailSent')->with(42)->willReturn(true);
        $sent = null;
        $emailService = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://oras.example.com']),
            static function (string $email, string $subject, string $body) use (&$sent): bool {
                $sent = [$email, $subject, $body];
                return true;
            }
        );

        $result = (new BookingReminderService($repository, $emailService))->sendForDate('2026-12-07');

        self::assertSame(['sent' => 1, 'failed' => 0, 'failed_booking_ids' => []], $result);
        self::assertSame('client@example.com', $sent[0]);
        self::assertSame('CPESCDO ORAS: Your appointment is today', $sent[1]);
        self::assertStringContainsString('Monday, December 7, 2026', $sent[2]);
        self::assertStringContainsString('8:00 AM - 5:00 PM', $sent[2]);
        self::assertStringContainsString('Career guidance', $sent[2]);
        self::assertStringContainsString('In-person', $sent[2]);
    }

    public function testFailedReminderIsNotMarkedSent(): void
    {
        $repository = $this->createMock(BookingRepositoryInterface::class);
        $repository->expects(self::once())->method('findApprovedForReminder')->with('2026-12-07')->willReturn([[
            'id' => 53,
            'email' => 'client@example.com',
            'schedule_date' => '2026-12-07',
        ]]);
        $repository->expects(self::never())->method('markReminderEmailSent');
        $emailService = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://oras.example.com']),
            static fn(): bool => false
        );

        $result = (new BookingReminderService($repository, $emailService))->sendForDate('2026-12-07');

        self::assertSame(['sent' => 0, 'failed' => 1, 'failed_booking_ids' => [53]], $result);
    }
}
