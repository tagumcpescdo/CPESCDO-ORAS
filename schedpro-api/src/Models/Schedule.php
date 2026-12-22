<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ScheduleStatus;
use App\Enums\ScheduleType;

final class Schedule
{
    /** Creates an immutable schedule value from validated fields. */
    public function __construct(
        private readonly ?int $id,
        private readonly string $title,
        private readonly ?string $description,
        private readonly ScheduleType $type,
        private readonly string $scheduleDate,
        private readonly string $startTime,
        private readonly string $endTime,
        private readonly ScheduleStatus $status,
        private readonly ?string $createdAt = null,
        private readonly ?string $updatedAt = null,
        private readonly string $source = 'schedule',
        private readonly ?string $bookingStatus = null,
        private readonly ?string $clientName = null,
        private readonly ?string $clientEmail = null,
        private readonly ?string $meetingType = null,
        private readonly ?string $clientServiceTitle = null,
        private readonly ?bool $isOwnedByClient = null
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            isset($row['id']) ? (int)$row['id'] : null,
            (string)($row['title'] ?? ''),
            isset($row['description']) ? (string)$row['description'] : null,
            ScheduleType::from((string)($row['type'] ?? 'meeting')),
            (string)$row['schedule_date'],
            (string)$row['start_time'],
            (string)$row['end_time'],
            ScheduleStatus::from((string)$row['status']),
            isset($row['created_at']) ? (string)$row['created_at'] : null,
            isset($row['updated_at']) ? (string)$row['updated_at'] : null,
            isset($row['source']) ? (string)$row['source'] : 'schedule',
            isset($row['booking_status']) ? (string)$row['booking_status'] : null,
            isset($row['client_name']) ? (string)$row['client_name'] : null,
            isset($row['client_email']) ? (string)$row['client_email'] : null,
            isset($row['meeting_type']) ? (string)$row['meeting_type'] : null,
            isset($row['client_service_title']) ? (string)$row['client_service_title'] : null,
            isset($row['is_owned_by_client']) ? (bool)$row['is_owned_by_client'] : null
        );
    }

    /** Returns the database identifier when persisted. */
    public function id(): ?int
    {
        return $this->id;
    }

    /** Returns the visible admin schedule title. */
    public function title(): string
    {
        return $this->title;
    }

    /** Returns the private admin note, if one exists. */
    public function description(): ?string
    {
        return $this->description;
    }

    /** Returns the schedule type. */
    public function type(): ScheduleType
    {
        return $this->type;
    }

    /** Returns the ISO schedule date. */
    public function scheduleDate(): string
    {
        return $this->scheduleDate;
    }

    /** Returns the 24-hour start time. */
    public function startTime(): string
    {
        return $this->startTime;
    }

    /** Returns the 24-hour end time. */
    public function endTime(): string
    {
        return $this->endTime;
    }

    /** Returns the availability status. */
    public function status(): ScheduleStatus
    {
        return $this->status;
    }

    /** @return array<string, int|string|null> Serializes all fields for admin responses. */
    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type->value,
            'schedule_date' => $this->scheduleDate,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'status' => $this->status->value,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'source' => $this->source,
            'booking_status' => $this->bookingStatus,
            'client_name' => $this->clientName,
            'client_email' => $this->clientEmail,
            'meeting_type' => $this->meetingType,
        ];
    }

    /** @return array<string, string|bool> Serializes only fields permitted in public responses. */
    public function toPublicArray(): array
    {
        $record = [
            'schedule_date' => $this->scheduleDate,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'status' => $this->status->value,
            'is_event' => $this->source === 'schedule' && $this->type === ScheduleType::Event,
            'is_client_booking' => $this->source === 'client_booking',
        ];
        if ($this->clientServiceTitle !== null) {
            $record['service_title'] = $this->clientServiceTitle;
            if ($this->bookingStatus !== null) {
                $record['booking_status'] = $this->bookingStatus;
            }
        }
        if ($this->isOwnedByClient !== null) {
            $record['is_owned_by_client'] = $this->isOwnedByClient;
        }
        return $record;
    }
}
