<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\BookingRepositoryInterface;
use InvalidArgumentException;
use RuntimeException;

final class BookingReminderService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly BookingDecisionEmailService $emails
    ) {
    }

    /** @return array{sent: int, failed: int, failed_booking_ids: list<int>} */
    public function sendForDate(string $date): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))) {
            throw new InvalidArgumentException('A valid reminder date is required.');
        }

        $result = ['sent' => 0, 'failed' => 0, 'failed_booking_ids' => []];
        foreach ($this->bookings->findApprovedForReminder($date) as $booking) {
            $id = filter_var($booking['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new RuntimeException('A reminder booking has an invalid ID.');
            }
            if (!$this->emails->sendReminder($booking)) {
                $result['failed']++;
                $result['failed_booking_ids'][] = $id;
                continue;
            }
            if (!$this->bookings->markReminderEmailSent($id)) {
                throw new RuntimeException('A sent booking reminder could not be recorded.');
            }
            $result['sent']++;
        }

        return $result;
    }
}
