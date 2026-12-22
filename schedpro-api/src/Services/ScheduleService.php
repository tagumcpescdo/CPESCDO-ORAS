<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Models\Schedule;
use App\Repositories\AuditLogRepositoryInterface;
use App\Repositories\ScheduleRepositoryInterface;

final class ScheduleService
{
    private const OFFICE_START_TIME = '08:00:00';
    private const OFFICE_END_TIME = '17:00:00';
    private const OFFICE_TIMEZONE = 'Asia/Manila';

    /** Receives the schedule repository, transaction connection, and audit logger. */
    public function __construct(
        private readonly ScheduleRepositoryInterface $schedules,
        private readonly Database $database,
        private readonly AuditLogRepositoryInterface $auditLog
    ) {
    }

    /** Returns schedules for a month in public or admin shape. @return list<array<string, int|string|null>> */
    public function list(string $month, bool $public, ?int $clientId = null, ?int $serviceId = null): array
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            throw new \App\Exceptions\ValidationException('month must use YYYY-MM format.');
        }
        $rows = $public
            ? $this->schedules->findPublicByMonth($month, $clientId, $serviceId)
            : $this->schedules->findByMonth($month);
        $records = array_map(
            static fn(Schedule $schedule): array => $public ? $schedule->toPublicArray() : $schedule->toAdminArray(),
            $rows
        );
        $records = array_values(array_filter($records, static fn(array $record): bool => $record['status'] !== 'available'));
        if ($public) {
            $records = array_values(array_filter(
                $records,
                fn(array $record): bool => $this->isOfficeDay((string)$record['schedule_date'])
            ));
        }
        $start = new \DateTimeImmutable($month . '-01', new \DateTimeZone(self::OFFICE_TIMEZONE));
        return $this->withAvailability($records, $public, $start, $start->modify('+1 month'));
    }

    /** Returns schedules for one day in public or admin shape. @return list<array<string, int|string|null>> */
    public function day(string $date, bool $public, \App\Core\Validator $validator, ?int $clientId = null, ?int $serviceId = null): array
    {
        $validDate = $validator->date($date, 'date');
        if ($public && !$this->isOfficeDay($validDate)) {
            return [];
        }
        $rows = $public
            ? $this->schedules->findPublicByDate($validDate, $clientId, $serviceId)
            : $this->schedules->findByDate($validDate);
        $records = array_map(
            static fn(Schedule $schedule): array => $public ? $schedule->toPublicArray() : $schedule->toAdminArray(),
            $rows
        );
        $records = array_values(array_filter($records, static fn(array $record): bool => $record['status'] !== 'available'));
        $start = new \DateTimeImmutable($validDate, new \DateTimeZone(self::OFFICE_TIMEZONE));
        return $this->withAvailability($records, $public, $start, $start->modify('+1 day'));
    }

    /** Returns upcoming weekdays with an available full office-day. @return list<array{schedule_date:string,free_slot_count:int}> */
    public function suggestions(?string $month = null, ?int $serviceId = null): array
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone(self::OFFICE_TIMEZONE));
        $today = $now->setTime(0, 0);
        if ($month !== null) {
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
                throw new \App\Exceptions\ValidationException('month must use YYYY-MM format.');
            }
            $monthStart = new \DateTimeImmutable($month . '-01', new \DateTimeZone(self::OFFICE_TIMEZONE));
            $monthEnd = $monthStart->modify('+1 month');
            if ($monthEnd <= $today) {
                return [];
            }
            $from = $monthStart < $today ? $today : $monthStart;
            $through = $monthEnd->modify('-1 day');
        } else {
            $from = $today;
            $through = $today->modify('+365 days');
        }
        $busyByDate = $this->groupIntervals($this->schedules->busyIntervals(
            $from->format('Y-m-d'),
            $through->format('Y-m-d'),
            $serviceId
        ));
        $suggestions = [];
        for ($date = $from; $date <= $through && count($suggestions) < 14; $date = $date->modify('+1 day')) {
            $key = $date->format('Y-m-d');
            if (!$this->isOfficeDay($key)) {
                continue;
            }
            $freeSlots = $this->freeSlots($key, $busyByDate[$key] ?? [], $now);
            if ($freeSlots !== []) {
                $suggestions[] = ['schedule_date' => $key, 'free_slot_count' => count($freeSlots)];
            }
        }
        return $suggestions;
    }

    /** Returns recent public-safe booking notifications. */
    public function notifications(): array
    {
        return $this->schedules->publicNotifications();
    }

    /** Rejects overlaps, creates a schedule, and records the admin action. */
    public function create(Schedule $schedule, int $adminId, string $ip): Schedule
    {
        return $this->transactional(function () use ($schedule, $adminId, $ip): Schedule {
            $this->schedules->lockDate($schedule->scheduleDate());
            if ($this->schedules->overlaps($schedule)) {
                throw new ConflictException('This time overlaps another schedule on the same date.');
            }
            $created = $this->schedules->create($schedule);
            $this->auditLog->record($adminId, 'schedule.create', $created->id(), $ip);
            return $created;
        });
    }

    /** Updates a schedule unless it overlaps another slot, and records the action. */
    public function update(int $id, Schedule $schedule, int $adminId, string $ip): Schedule
    {
        return $this->transactional(function () use ($id, $schedule, $adminId, $ip): Schedule {
            $existingDate = $this->schedules->findDateById($id);
            if ($existingDate === null) {
                throw new NotFoundException('Schedule not found.');
            }
            $dates = array_unique([$existingDate, $schedule->scheduleDate()]);
            sort($dates);
            foreach ($dates as $date) {
                $this->schedules->lockDate($date);
            }
            if ($this->schedules->overlaps($schedule, $id)) {
                throw new ConflictException('This time overlaps another schedule on the same date.');
            }
            $updated = $this->schedules->update($id, $schedule);
            $this->auditLog->record($adminId, 'schedule.update', $id, $ip);
            return $updated;
        });
    }

    /** Deletes a schedule and records the admin action. */
    public function delete(int $id, int $adminId, string $ip): void
    {
        $this->transactional(function () use ($id, $adminId, $ip): void {
            $date = $this->schedules->findDateById($id);
            if ($date === null) {
                throw new NotFoundException('Schedule not found.');
            }
            $this->schedules->lockDate($date);
            if (!$this->schedules->delete($id)) {
                throw new NotFoundException('Schedule not found.');
            }
            $this->auditLog->record($adminId, 'schedule.delete', $id, $ip);
        });
    }

    private function transactional(callable $operation): mixed
    {
        $pdo = $this->database->connection();
        $pdo->beginTransaction();
        try {
            $result = $operation();
            $pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Adds full office-day openings that do not overlap a schedule or approved appointment.
     * @param list<array<string, int|string|null>> $records
     * @return list<array<string, int|string|null>>
     */
    private function withAvailability(array $records, bool $public, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $busyRecords = array_values(array_filter($records, static function (array $record) use ($public): bool {
            if ($record['status'] !== 'booked') {
                return false;
            }
            $isClientBooking = $public
                ? ($record['is_client_booking'] ?? false)
                : $record['source'] === 'client_booking';
            return !$isClientBooking || $record['booking_status'] === 'approved';
        }));
        $busyByDate = $this->groupIntervals($busyRecords);
        $now = new \DateTimeImmutable('now', new \DateTimeZone(self::OFFICE_TIMEZONE));
        $openRecords = [];
        for ($date = $from; $date < $until; $date = $date->modify('+1 day')) {
            $key = $date->format('Y-m-d');
            if (!$this->isOfficeDay($key)) {
                continue;
            }
            foreach ($this->freeSlots($key, $busyByDate[$key] ?? [], $now) as $slot) {
                $openRecords[] = $public ? [
                    'schedule_date' => $key,
                    'start_time' => $slot['start_time'],
                    'end_time' => $slot['end_time'],
                    'status' => 'available',
                    'is_event' => false,
                ] : [
                    'id' => null,
                    'title' => '',
                    'description' => null,
                    'type' => 'other',
                    'schedule_date' => $key,
                    'start_time' => $slot['start_time'],
                    'end_time' => $slot['end_time'],
                    'status' => 'available',
                    'created_at' => null,
                    'updated_at' => null,
                    'source' => 'availability',
                    'booking_status' => null,
                    'client_name' => null,
                    'client_email' => null,
                    'meeting_type' => null,
                ];
            }
        }
        $records = array_merge($records, $openRecords);
        usort($records, static fn(array $left, array $right): int => [$left['schedule_date'], $left['start_time']] <=> [$right['schedule_date'], $right['start_time']]);
        return $records;
    }

    private function isOfficeDay(string $date): bool
    {
        return (int)(new \DateTimeImmutable($date, new \DateTimeZone(self::OFFICE_TIMEZONE)))->format('N') < 6;
    }

    /**
     * @param list<array<string, int|string|null>> $records
     * @return array<string, list<array{start_time:string,end_time:string}>>
     */
    private function groupIntervals(array $records): array
    {
        $grouped = [];
        foreach ($records as $record) {
            if (($record['status'] ?? 'booked') !== 'booked') {
                continue;
            }
            $date = (string)$record['schedule_date'];
            $grouped[$date][] = [
                'start_time' => (string)$record['start_time'],
                'end_time' => (string)$record['end_time'],
            ];
        }
        return $grouped;
    }

    /**
     * @param list<array{start_time:string,end_time:string}> $intervals
     * @return list<array{start_time:string,end_time:string}>
     */
    private function freeSlots(string $date, array $intervals, \DateTimeImmutable $now): array
    {
        if ($date < $now->format('Y-m-d')
            || ($date === $now->format('Y-m-d') && $now->format('H:i:s') >= self::OFFICE_START_TIME)) {
            return [];
        }
        foreach ($intervals as $interval) {
            if (self::OFFICE_START_TIME < $interval['end_time'] && self::OFFICE_END_TIME > $interval['start_time']) {
                return [];
            }
        }
        return [['start_time' => self::OFFICE_START_TIME, 'end_time' => self::OFFICE_END_TIME]];
    }
}
