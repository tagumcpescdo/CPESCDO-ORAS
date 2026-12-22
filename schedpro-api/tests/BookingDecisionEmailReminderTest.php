<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Config;
use App\Services\BookingDecisionEmailService;
use PHPUnit\Framework\TestCase;

final class BookingDecisionEmailReminderTest extends TestCase
{
    public function testReminderEmailIncludesClientAndAppointmentDetails(): void
    {
        $sent = null;
        $service = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://oras.example.com']),
            static function (string $email, string $subject, string $body, array $attachments = []) use (&$sent): bool {
                $sent = [$email, $subject, $body, $attachments];
                return true;
            }
        );

        self::assertTrue($service->sendReminder([
            'email' => 'client@example.com',
            'full_name' => 'Test Client',
            'service_title' => 'Career guidance',
            'meeting_type' => 'In-person',
            'schedule_date' => '2026-12-07',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ]));

        self::assertSame('client@example.com', $sent[0]);
        self::assertSame('CPESCDO ORAS: Your appointment is today', $sent[1]);
        self::assertStringContainsString('Hello Test Client', $sent[2]);
        self::assertStringContainsString('Monday, December 7, 2026', $sent[2]);
        self::assertStringContainsString('8:00 AM - 5:00 PM', $sent[2]);
        self::assertStringContainsString('https://oras.example.com', $sent[2]);
    }

    public function testReminderEmailRejectsAnInvalidAppointmentDate(): void
    {
        $service = new BookingDecisionEmailService(
            new Config(['APP_PUBLIC_URL' => 'https://oras.example.com']),
            static fn(): bool => self::fail('Mailer must not be called for invalid booking dates.')
        );

        self::assertFalse($service->sendReminder([
            'email' => 'client@example.com',
            'schedule_date' => '2026-02-30',
        ]));
    }
}
