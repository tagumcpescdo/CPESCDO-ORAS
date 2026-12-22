<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\BookingStatus;

final class Booking
{
    public function __construct(
        private readonly int $id,
        private readonly int $clientId,
        private readonly string $scheduleDate,
        private readonly string $startTime,
        private readonly string $endTime,
        private readonly BookingStatus $status
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self((int)$row['id'], (int)$row['client_id'], (string)$row['schedule_date'], (string)$row['start_time'], (string)$row['end_time'], BookingStatus::from((string)$row['approval_status']));
    }

    public function id(): int { return $this->id; }
    public function clientId(): int { return $this->clientId; }
    public function scheduleDate(): string { return $this->scheduleDate; }
    public function startTime(): string { return $this->startTime; }
    public function endTime(): string { return $this->endTime; }
    public function status(): BookingStatus { return $this->status; }
}
