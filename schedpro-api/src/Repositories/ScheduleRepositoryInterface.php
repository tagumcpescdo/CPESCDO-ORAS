<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\Schedule;

interface ScheduleRepositoryInterface
{
    /** @return list<Schedule> Authenticated schedule records for a month. */
    public function findByMonth(string $month): array;
    /** @return list<Schedule> Public-safe records for a month. */
    public function findPublicByMonth(string $month, ?int $clientId = null, ?int $serviceId = null): array;
    /** @return list<Schedule> Authenticated schedule records for a date. */
    public function findByDate(string $date): array;
    /** @return list<Schedule> Public-safe records for a date. */
    public function findPublicByDate(string $date, ?int $clientId = null, ?int $serviceId = null): array;
    /** @return list<array{schedule_date:string,start_time:string,end_time:string}> Busy intervals for availability calculations. */
    public function busyIntervals(string $fromDate, string $throughDate, ?int $serviceId = null): array;
    /** @return list<array{notification_key:string,schedule_date:string,start_time:string,end_time:string,status:string}> Recently changed upcoming public bookings. */
    public function publicNotifications(): array;
    /** Checks whether a schedule overlaps another record. */
    public function overlaps(Schedule $schedule, ?int $excludeId = null): bool;
    /** Serializes concurrent mutations for the specified schedule date. */
    public function lockDate(string $date): void;
    /** Returns the current date for a schedule ID, or null if absent. */
    public function findDateById(int $id): ?string;
    /** Persists a new schedule and returns its stored representation. */
    public function create(Schedule $schedule): Schedule;
    /** Persists schedule changes and returns the stored representation. */
    public function update(int $id, Schedule $schedule): Schedule;
    /** Deletes a schedule and reports whether a row was removed. */
    public function delete(int $id): bool;
    /** Checks whether the schedule ID exists. */
    public function exists(int $id): bool;
}
