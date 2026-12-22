<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Models\Schedule;

final class ScheduleRepository implements ScheduleRepositoryInterface
{
    /** Receives the PDO wrapper used for all schedule SQL. */
    public function __construct(private readonly Database $database)
    {
    }

    /** @return list<Schedule> Loads full schedule records for an admin month view. */
    public function findByMonth(string $month): array
    {
        $statement = $this->database->connection()->prepare(
            "SELECT id, title, description, type, schedule_date, start_time, end_time, status, created_at, updated_at,
                    'schedule' AS source, NULL AS booking_status, NULL AS client_name, NULL AS client_email, NULL AS meeting_type
             FROM schedules WHERE schedule_date >= :start_date AND schedule_date < :end_date
             UNION ALL
             SELECT -CAST(b.id AS SIGNED) AS id, s.title AS title, b.purpose AS description, 'meeting' AS type,
                    b.schedule_date, b.start_time, b.end_time, 'booked' AS status, b.created_at, b.created_at AS updated_at,
                    'client_booking' AS source, b.approval_status AS booking_status, c.full_name AS client_name,
                    c.email AS client_email, mt.name AS meeting_type
             FROM bookings b JOIN services s ON s.id = b.service_id JOIN clients c ON c.id = b.client_id
             JOIN meeting_types mt ON mt.id = b.meeting_type_id
             WHERE b.schedule_date >= :booking_start_date AND b.schedule_date < :booking_end_date
               AND b.approval_status IN ('pending','approved')
             ORDER BY schedule_date, start_time"
        );
        $start = $month . '-01';
        $end = (new \DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
        $statement->execute([':start_date' => $start, ':end_date' => $end, ':booking_start_date' => $start, ':booking_end_date' => $end]);
        return array_map(Schedule::fromRow(...), $statement->fetchAll());
    }

    /** @return list<Schedule> Loads only public-safe fields for a month. */
    public function findPublicByMonth(string $month, ?int $clientId = null, ?int $serviceId = null): array
    {
        $serviceTitle = 'services.title AS client_service_title';
        $bookingStatus = $clientId === null
            ? "CASE WHEN b.approval_status = 'pending' THEN 'pending' ELSE NULL END AS booking_status"
            : "CASE WHEN b.approval_status = 'pending' THEN 'pending'
                    WHEN b.client_id = :booking_status_owner_id THEN b.approval_status ELSE NULL END AS booking_status";
        $isOwnedByClient = $clientId === null
            ? 'NULL AS is_owned_by_client'
            : 'CASE WHEN b.client_id = :service_owner_id THEN 1 ELSE 0 END AS is_owned_by_client';
        $bookingFilter = "b.approval_status IN ('pending', 'approved')";
        if ($serviceId !== null) {
            $bookingFilter .= " AND (
                b.service_id = :service_scope_id
                OR (
                    EXISTS (
                        SELECT 1 FROM services selected_service
                        WHERE selected_service.id = :service_scope_gate_id
                          AND LOWER(TRIM(selected_service.title)) IN ('local recruitment activity', 'special recruitment activity')
                    )
                    AND LOWER(TRIM(services.title)) IN ('local recruitment activity', 'special recruitment activity')
                )
            )";
        }
        $statement = $this->database->connection()->prepare(
            "SELECT schedule_date, start_time, end_time, status, type, 'schedule' AS source,
                    (SELECT catalog_service.title FROM services catalog_service
                     WHERE catalog_service.is_active = 1
                       AND LOWER(TRIM(catalog_service.title)) = LOWER(TRIM(schedules.title))
                     LIMIT 1) AS client_service_title,
                    NULL AS booking_status, NULL AS is_owned_by_client
             FROM schedules
             WHERE schedule_date >= :start_date AND schedule_date < :end_date
               AND NOT (status = 'available' AND EXISTS (
                 SELECT 1 FROM bookings b WHERE b.schedule_date = schedules.schedule_date
                   AND b.approval_status = 'approved'
                   AND b.start_time < schedules.end_time AND b.end_time > schedules.start_time
               ))
             UNION ALL
             SELECT schedule_date, start_time, end_time, 'booked' AS status, 'meeting' AS type,
                    'client_booking' AS source, $serviceTitle, $bookingStatus, $isOwnedByClient
               FROM bookings b JOIN services ON services.id = b.service_id
             WHERE b.schedule_date >= :booking_start_date AND b.schedule_date < :booking_end_date
               AND $bookingFilter
             ORDER BY schedule_date, start_time"
        );
        $start = $month . '-01';
        $end = (new \DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
        $parameters = [
            ':start_date' => $start,
            ':end_date' => $end,
            ':booking_start_date' => $start,
            ':booking_end_date' => $end,
        ];
        if ($clientId !== null) {
            $parameters[':booking_status_owner_id'] = $clientId;
            $parameters[':service_owner_id'] = $clientId;
        }
        if ($serviceId !== null) {
            $parameters[':service_scope_id'] = $serviceId;
            $parameters[':service_scope_gate_id'] = $serviceId;
        }
        $statement->execute($parameters);
        return array_map(Schedule::fromRow(...), $statement->fetchAll());
    }

    /** @return list<Schedule> Loads full schedule records for an admin day view. */
    public function findByDate(string $date): array
    {
        $statement = $this->database->connection()->prepare(
            "SELECT id, title, description, type, schedule_date, start_time, end_time, status, created_at, updated_at,
                    'schedule' AS source, NULL AS booking_status, NULL AS client_name, NULL AS client_email, NULL AS meeting_type
             FROM schedules WHERE schedule_date = :schedule_date
             UNION ALL
             SELECT -CAST(b.id AS SIGNED) AS id, s.title AS title, b.purpose AS description, 'meeting' AS type,
                    b.schedule_date, b.start_time, b.end_time, 'booked' AS status, b.created_at, b.created_at AS updated_at,
                    'client_booking' AS source, b.approval_status AS booking_status, c.full_name AS client_name,
                    c.email AS client_email, mt.name AS meeting_type
             FROM bookings b JOIN services s ON s.id = b.service_id JOIN clients c ON c.id = b.client_id
             JOIN meeting_types mt ON mt.id = b.meeting_type_id
             WHERE b.schedule_date = :booking_date AND b.approval_status IN ('pending','approved')
             ORDER BY start_time"
        );
        $statement->execute([':schedule_date' => $date, ':booking_date' => $date]);
        return array_map(Schedule::fromRow(...), $statement->fetchAll());
    }

    /** @return list<Schedule> Loads only public-safe fields for a day. */
    public function findPublicByDate(string $date, ?int $clientId = null, ?int $serviceId = null): array
    {
        $serviceTitle = 'services.title AS client_service_title';
        $bookingStatus = $clientId === null
            ? "CASE WHEN b.approval_status = 'pending' THEN 'pending' ELSE NULL END AS booking_status"
            : "CASE WHEN b.approval_status = 'pending' THEN 'pending'
                    WHEN b.client_id = :booking_status_owner_id THEN b.approval_status ELSE NULL END AS booking_status";
        $isOwnedByClient = $clientId === null
            ? 'NULL AS is_owned_by_client'
            : 'CASE WHEN b.client_id = :service_owner_id THEN 1 ELSE 0 END AS is_owned_by_client';
        $bookingFilter = "b.approval_status IN ('pending', 'approved')";
        if ($serviceId !== null) {
            $bookingFilter .= " AND (
                b.service_id = :service_scope_id
                OR (
                    EXISTS (
                        SELECT 1 FROM services selected_service
                        WHERE selected_service.id = :service_scope_gate_id
                          AND LOWER(TRIM(selected_service.title)) IN ('local recruitment activity', 'special recruitment activity')
                    )
                    AND LOWER(TRIM(services.title)) IN ('local recruitment activity', 'special recruitment activity')
                )
            )";
        }
        $statement = $this->database->connection()->prepare(
            "SELECT schedule_date, start_time, end_time, status, type, 'schedule' AS source,
                    (SELECT catalog_service.title FROM services catalog_service
                     WHERE catalog_service.is_active = 1
                       AND LOWER(TRIM(catalog_service.title)) = LOWER(TRIM(schedules.title))
                     LIMIT 1) AS client_service_title,
                    NULL AS booking_status, NULL AS is_owned_by_client
             FROM schedules
             WHERE schedule_date = :schedule_date
               AND NOT (status = 'available' AND EXISTS (
                 SELECT 1 FROM bookings b WHERE b.schedule_date = schedules.schedule_date
                   AND b.approval_status = 'approved'
                   AND b.start_time < schedules.end_time AND b.end_time > schedules.start_time
               ))
             UNION ALL
             SELECT schedule_date, start_time, end_time, 'booked' AS status, 'meeting' AS type,
                    'client_booking' AS source, $serviceTitle, $bookingStatus, $isOwnedByClient
               FROM bookings b JOIN services ON services.id = b.service_id
             WHERE schedule_date = :booking_date AND $bookingFilter
             ORDER BY start_time"
        );
        $parameters = [':schedule_date' => $date, ':booking_date' => $date];
        if ($clientId !== null) {
            $parameters[':booking_status_owner_id'] = $clientId;
            $parameters[':service_owner_id'] = $clientId;
        }
        if ($serviceId !== null) {
            $parameters[':service_scope_id'] = $serviceId;
            $parameters[':service_scope_gate_id'] = $serviceId;
        }
        $statement->execute($parameters);
        return array_map(Schedule::fromRow(...), $statement->fetchAll());
    }

    /** @return list<array{schedule_date:string,start_time:string,end_time:string}> */
    public function busyIntervals(string $fromDate, string $throughDate, ?int $serviceId = null): array
    {
        $bookingFilter = "b.approval_status = 'approved'";
        $bookingJoin = '';
        $parameters = [
            ':schedule_start' => $fromDate,
            ':schedule_end' => $throughDate,
            ':booking_start' => $fromDate,
            ':booking_end' => $throughDate,
        ];
        if ($serviceId !== null) {
            $bookingJoin = ' JOIN services ON services.id = b.service_id';
            $bookingFilter .= " AND (
                b.service_id = :service_scope_id
                OR (
                    EXISTS (
                        SELECT 1 FROM services selected_service
                        WHERE selected_service.id = :service_scope_gate_id
                          AND LOWER(TRIM(selected_service.title)) IN ('local recruitment activity', 'special recruitment activity')
                    )
                    AND LOWER(TRIM(services.title)) IN ('local recruitment activity', 'special recruitment activity')
                )
            )";
            $parameters[':service_scope_id'] = $serviceId;
            $parameters[':service_scope_gate_id'] = $serviceId;
        }
        $statement = $this->database->connection()->prepare(
            "SELECT schedule_date, start_time, end_time
             FROM schedules
             WHERE status = 'booked' AND schedule_date >= :schedule_start AND schedule_date <= :schedule_end
             UNION ALL
             SELECT b.schedule_date, b.start_time, b.end_time
             FROM bookings b$bookingJoin
             WHERE $bookingFilter
               AND schedule_date >= :booking_start AND schedule_date <= :booking_end
             ORDER BY schedule_date, start_time"
        );
        $statement->execute($parameters);
        return array_map(static fn(array $row): array => [
            'schedule_date' => (string)$row['schedule_date'],
            'start_time' => (string)$row['start_time'],
            'end_time' => (string)$row['end_time'],
        ], $statement->fetchAll());
    }

    /** @return list<array{notification_key:string,schedule_date:string,start_time:string,end_time:string,status:string}> */
    public function publicNotifications(): array
    {
        $statement = $this->database->connection()->prepare(
            "SELECT SHA2(CONCAT(id, ':', updated_at), 256) AS notification_key,
                    schedule_date, start_time, end_time, status
             FROM schedules
             WHERE status = 'booked'
               AND (schedule_date > CURRENT_DATE OR (schedule_date = CURRENT_DATE AND end_time > CURRENT_TIME))
               AND updated_at >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 7 DAY)
             ORDER BY schedule_date, start_time
             LIMIT 25"
        );
        $statement->execute();
        return array_map(
            static fn(array $row): array => [
                'notification_key' => (string)$row['notification_key'],
                'schedule_date' => (string)$row['schedule_date'],
                'start_time' => (string)$row['start_time'],
                'end_time' => (string)$row['end_time'],
                'status' => (string)$row['status'],
            ],
            $statement->fetchAll()
        );
    }

    /** Checks for same-day time overlap inside the caller's transaction. */
    public function overlaps(Schedule $schedule, ?int $excludeId = null): bool
    {
        $sql = 'SELECT id FROM schedules
                WHERE schedule_date = :schedule_date AND status = \'booked\'
                AND start_time < :end_time AND end_time > :start_time';
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
        }
        $sql .= ' LIMIT 1 FOR UPDATE';
        $statement = $this->database->connection()->prepare($sql);
        $params = [
            ':schedule_date' => $schedule->scheduleDate(),
            ':end_time' => $schedule->endTime(),
            ':start_time' => $schedule->startTime(),
        ];
        if ($excludeId !== null) {
            $params[':exclude_id'] = $excludeId;
        }
        $statement->execute($params);
        if ($statement->fetch() !== false) {
            return true;
        }
        $booking = $this->database->connection()->prepare(
            "SELECT id FROM bookings
             WHERE schedule_date = :schedule_date AND approval_status = 'approved'
               AND start_time < :end_time AND end_time > :start_time LIMIT 1 FOR UPDATE"
        );
        $booking->execute([
            ':schedule_date' => $schedule->scheduleDate(),
            ':end_time' => $schedule->endTime(),
            ':start_time' => $schedule->startTime(),
        ]);
        return $booking->fetch() !== false;
    }

    /** Locks the per-day mutex row for transaction serialization. */
    public function lockDate(string $date): void
    {
        $insert = $this->database->connection()->prepare(
            'INSERT IGNORE INTO schedule_day_locks (schedule_date) VALUES (:schedule_date)'
        );
        $insert->execute([':schedule_date' => $date]);
        $statement = $this->database->connection()->prepare(
            'SELECT schedule_date FROM schedule_day_locks WHERE schedule_date = :schedule_date FOR UPDATE'
        );
        $statement->execute([':schedule_date' => $date]);
        $statement->fetchColumn();
    }

    /** Looks up a schedule's date for safe date-lock acquisition. */
    public function findDateById(int $id): ?string
    {
        $statement = $this->database->connection()->prepare('SELECT schedule_date FROM schedules WHERE id = :id');
        $statement->execute([':id' => $id]);
        $date = $statement->fetchColumn();
        return is_string($date) ? $date : null;
    }

    /** Inserts a schedule using bound values and reloads the inserted row. */
    public function create(Schedule $schedule): Schedule
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO schedules (title, description, type, schedule_date, start_time, end_time, status)
             VALUES (:title, :description, :type, :schedule_date, :start_time, :end_time, :status)'
        );
        $statement->execute($this->parameters($schedule));
        $id = (int)$this->database->connection()->lastInsertId();
        return $this->findOne($id);
    }

    /** Updates a schedule using bound values and reloads its row. */
    public function update(int $id, Schedule $schedule): Schedule
    {
        $statement = $this->database->connection()->prepare(
            'UPDATE schedules SET title = :title, description = :description, type = :type,
             schedule_date = :schedule_date, start_time = :start_time, end_time = :end_time,
             status = :status WHERE id = :id'
        );
        $statement->execute($this->parameters($schedule) + [':id' => $id]);
        return $this->findOne($id);
    }

    /** Deletes a schedule using its bound identifier. */
    public function delete(int $id): bool
    {
        $statement = $this->database->connection()->prepare('DELETE FROM schedules WHERE id = :id');
        $statement->execute([':id' => $id]);
        return $statement->rowCount() > 0;
    }

    /** Checks schedule existence using a bound identifier. */
    public function exists(int $id): bool
    {
        $statement = $this->database->connection()->prepare('SELECT id FROM schedules WHERE id = :id');
        $statement->execute([':id' => $id]);
        return $statement->fetch() !== false;
    }

    private function findOne(int $id): Schedule
    {
        $statement = $this->database->connection()->prepare(
            'SELECT id, title, description, type, schedule_date, start_time, end_time, status, created_at, updated_at
             FROM schedules WHERE id = :id'
        );
        $statement->execute([':id' => $id]);
        return Schedule::fromRow($statement->fetch());
    }

    /** @return array<string, int|string|null> */
    private function parameters(Schedule $schedule): array
    {
        return [
            ':title' => $schedule->title(),
            ':description' => $schedule->description(),
            ':type' => $schedule->type()->value,
            ':schedule_date' => $schedule->scheduleDate(),
            ':start_time' => $schedule->startTime(),
            ':end_time' => $schedule->endTime(),
            ':status' => $schedule->status()->value,
        ];
    }
}
