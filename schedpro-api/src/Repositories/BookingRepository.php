<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class BookingRepository implements BookingRepositoryInterface
{
    public function __construct(private readonly Database $database)
    {
    }

    public function lockDate(string $date): void
    {
        $insert = $this->database->connection()->prepare('INSERT IGNORE INTO schedule_day_locks (schedule_date) VALUES (:date)');
        $insert->execute([':date' => $date]);
        $lock = $this->database->connection()->prepare('SELECT schedule_date FROM schedule_day_locks WHERE schedule_date = :date FOR UPDATE');
        $lock->execute([':date' => $date]);
        $lock->fetchColumn();
    }

    public function overlaps(
        string $date,
        string $start,
        string $end,
        ?int $excludeBookingId = null,
        ?int $serviceId = null,
        ?int $clientId = null
    ): bool
    {
        $lockClause = $this->database->connection()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE'
            : '';
        $schedule = $this->database->connection()->prepare(
            "SELECT id FROM schedules WHERE schedule_date = :date AND status = 'booked'
             AND start_time < :end_time AND end_time > :start_time LIMIT 1$lockClause"
        );
        $schedule->execute([':date' => $date, ':end_time' => $end, ':start_time' => $start]);
        if ($schedule->fetchColumn() !== false) {
            return true;
        }

        if ($serviceId !== null) {
            $bookingStatusFilter = $clientId === null
                ? "b.approval_status = 'approved'"
                : "(b.approval_status = 'approved' OR (b.approval_status = 'pending' AND b.client_id = :pending_client_id))";
            $sql = "SELECT b.id FROM bookings b
                    WHERE b.schedule_date = :date
                      AND $bookingStatusFilter
                      AND b.service_id = :booked_service_id";
            $parameters = [
                ':date' => $date,
                ':booked_service_id' => $serviceId,
            ];
            if ($clientId !== null) {
                $parameters[':pending_client_id'] = $clientId;
            }
        } else {
            $sql = "SELECT b.id FROM bookings b
                    WHERE b.schedule_date = :date AND b.approval_status = 'approved'
                      AND b.start_time < :end_time AND b.end_time > :start_time";
            $parameters = [':date' => $date, ':end_time' => $end, ':start_time' => $start];
        }
        if ($excludeBookingId !== null) {
            $sql .= ' AND b.id <> :exclude_booking_id';
            $parameters[':exclude_booking_id'] = $excludeBookingId;
        }
        $booking = $this->database->connection()->prepare($sql . " LIMIT 1$lockClause");
        $booking->execute($parameters);
        return $booking->fetchColumn() !== false;
    }

    public function create(array $booking): int
    {
        $statement = $this->database->connection()->prepare(
            "INSERT INTO bookings (client_id, service_id, meeting_type_id, schedule_date, start_time, end_time, company_name, purpose, approval_status)
             VALUES (:client_id, :service_id, :meeting_type_id, :schedule_date, :start_time, :end_time, :company_name, :purpose, 'pending')"
        );
        $statement->execute($booking);
        return (int)$this->database->connection()->lastInsertId();
    }

    public function findApprovedForReminder(string $date): array
    {
        $statement = $this->database->connection()->prepare(
            "SELECT b.id, b.schedule_date, b.start_time, b.end_time, c.full_name, c.email,
                    s.title AS service_title, mt.name AS meeting_type
             FROM bookings b
             JOIN clients c ON c.id = b.client_id
             JOIN services s ON s.id = b.service_id
             JOIN meeting_types mt ON mt.id = b.meeting_type_id
             WHERE b.schedule_date = :date
               AND b.approval_status = 'approved'
               AND b.reminder_email_sent_at IS NULL
             ORDER BY b.start_time, b.id"
        );
        $statement->execute([':date' => $date]);
        return $statement->fetchAll();
    }

    public function markReminderEmailSent(int $id): bool
    {
        $statement = $this->database->connection()->prepare(
            "UPDATE bookings SET reminder_email_sent_at = CURRENT_TIMESTAMP
             WHERE id = :id AND approval_status = 'approved' AND reminder_email_sent_at IS NULL"
        );
        $statement->execute([':id' => $id]);
        return $statement->rowCount() === 1;
    }

    public function addFiles(int $bookingId, array $files): void
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO booking_files (booking_id, original_name, stored_name, mime_type, size_bytes)
             VALUES (:booking_id, :original_name, :stored_name, :mime_type, :size_bytes)'
        );
        foreach ($files as $file) {
            $statement->execute([
                ':booking_id' => $bookingId,
                ':original_name' => $file['original_name'],
                ':stored_name' => $file['stored_name'],
                ':mime_type' => $file['mime_type'],
                ':size_bytes' => $file['size_bytes'],
            ]);
        }
    }

    public function addPrebookingFiles(int $bookingId, array $files): void
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO booking_files (booking_id, original_name, stored_name, mime_type, size_bytes, is_prebook_submission)
             VALUES (:booking_id, :original_name, :stored_name, :mime_type, :size_bytes, 1)'
        );
        foreach ($files as $file) {
            $statement->execute([
                ':booking_id' => $bookingId,
                ':original_name' => $file['original_name'],
                ':stored_name' => $file['stored_name'],
                ':mime_type' => $file['mime_type'],
                ':size_bytes' => $file['size_bytes'],
            ]);
        }
    }

    public function addSignedNocFile(int $bookingId, array $file): void
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO booking_files (booking_id, original_name, stored_name, mime_type, size_bytes, is_signed_noc)
             VALUES (:booking_id, :original_name, :stored_name, :mime_type, :size_bytes, 1)'
        );
        $statement->execute([
            ':booking_id' => $bookingId,
            ':original_name' => $file['original_name'],
            ':stored_name' => $file['stored_name'],
            ':mime_type' => $file['mime_type'],
            ':size_bytes' => $file['size_bytes'],
        ]);
    }

    public function addReceipts(int $bookingId, int $adminId, array $receipts): void
    {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO booking_receipts (booking_id, uploaded_by, original_name, stored_name, mime_type, size_bytes)
             VALUES (:booking_id, :uploaded_by, :original_name, :stored_name, :mime_type, :size_bytes)'
        );
        foreach ($receipts as $receipt) {
            $statement->execute([
                ':booking_id' => $bookingId,
                ':uploaded_by' => $adminId,
                ':original_name' => $receipt['original_name'],
                ':stored_name' => $receipt['stored_name'],
                ':mime_type' => $receipt['mime_type'],
                ':size_bytes' => $receipt['size_bytes'],
            ]);
        }
    }

    public function addPaymentReceipts(int $bookingId, int $clientId, array $receipts): void
    {
        $statement = $this->database->connection()->prepare(
            "INSERT INTO booking_receipts (booking_id, uploaded_by_client, receipt_type, original_name, stored_name, mime_type, size_bytes)
             VALUES (:booking_id, :uploaded_by_client, 'payment', :original_name, :stored_name, :mime_type, :size_bytes)"
        );
        foreach ($receipts as $receipt) {
            $statement->execute([
                ':booking_id' => $bookingId,
                ':uploaded_by_client' => $clientId,
                ':original_name' => $receipt['original_name'],
                ':stored_name' => $receipt['stored_name'],
                ':mime_type' => $receipt['mime_type'],
                ':size_bytes' => $receipt['size_bytes'],
            ]);
        }
    }

    public function findMine(int $clientId): array
    {
        $statement = $this->database->connection()->prepare(
            'SELECT b.id, b.schedule_date, b.start_time, b.end_time, b.company_name, b.purpose, b.approval_status, b.admin_remark,
                    b.prebook_requirements, b.prebook_payment_instructions, b.prebook_confirmations, b.prebook_submitted_at,
                    b.created_at, s.title AS service_title, mt.name AS meeting_type
             FROM bookings b JOIN services s ON s.id = b.service_id JOIN meeting_types mt ON mt.id = b.meeting_type_id
             WHERE b.client_id = :client_id ORDER BY b.created_at DESC'
        );
        $statement->execute([':client_id' => $clientId]);
        $rows = $statement->fetchAll();
        $files = $this->database->connection()->prepare(
            'SELECT id, booking_id, original_name, mime_type, size_bytes, is_prebook_submission, is_signed_noc FROM booking_files WHERE booking_id = :booking_id ORDER BY id'
        );
        $receipts = $this->database->connection()->prepare(
            'SELECT id, booking_id, original_name, mime_type, size_bytes, receipt_type, created_at FROM booking_receipts WHERE booking_id = :booking_id ORDER BY id'
        );
        foreach ($rows as &$row) {
            $this->decodePrebookFields($row);
            $files->execute([':booking_id' => $row['id']]);
            $row['files'] = $files->fetchAll();
            $receipts->execute([':booking_id' => $row['id']]);
            $row['receipts'] = $receipts->fetchAll();
        }
        unset($row);
        return $rows;
    }

    public function findRequests(string $status, bool $includeReviewer = false): array
    {
        $where = $status === 'all' ? '' : 'WHERE b.approval_status = :status';
        $reviewerColumns = $includeReviewer
            ? ', reviewer.full_name AS reviewer_full_name, reviewer.username AS reviewer_username'
            : '';
        $reviewerJoin = $includeReviewer ? ' LEFT JOIN admins reviewer ON reviewer.id = b.reviewed_by' : '';
        $statement = $this->database->connection()->prepare(
            "SELECT b.id, b.schedule_date, b.start_time, b.end_time, b.approval_status, b.created_at,
                    b.prebook_submitted_at,
                    b.reviewed_at, c.full_name, c.email, s.title AS service_title, mt.name AS meeting_type
                    $reviewerColumns
             FROM bookings b JOIN clients c ON c.id = b.client_id JOIN services s ON s.id = b.service_id
             JOIN meeting_types mt ON mt.id = b.meeting_type_id
             $reviewerJoin $where ORDER BY b.created_at DESC LIMIT 200"
        );
        if ($status !== 'all') {
            $statement->execute([':status' => $status]);
        } else {
            $statement->execute();
        }
        return $statement->fetchAll();
    }

    public function findDetail(int $id, bool $includeReviewer = false): ?array
    {
        $reviewerColumns = $includeReviewer
            ? ', reviewer.full_name AS reviewer_full_name, reviewer.username AS reviewer_username'
            : '';
        $reviewerJoin = $includeReviewer ? ' LEFT JOIN admins reviewer ON reviewer.id = b.reviewed_by' : '';
        $statement = $this->database->connection()->prepare(
            'SELECT b.id, b.client_id, b.service_id, b.schedule_date, b.start_time, b.end_time, b.company_name, b.purpose, b.approval_status, b.admin_remark,
                    b.prebook_requirements, b.prebook_payment_instructions, b.prebook_confirmations, b.prebook_submitted_at,
                    service_requirements.requirements_json AS service_requirements_json,
                    service_requirements.payment_instructions AS service_payment_instructions,
                    b.created_at, b.reviewed_at'
            . $reviewerColumns . ',
                    c.full_name, c.email, c.phone, s.title AS service_title, mt.name AS meeting_type
             FROM bookings b JOIN clients c ON c.id = b.client_id JOIN services s ON s.id = b.service_id
                    JOIN meeting_types mt ON mt.id = b.meeting_type_id
                    LEFT JOIN service_booking_requirements AS service_requirements ON service_requirements.service_id = b.service_id
             ' . $reviewerJoin . ' WHERE b.id = :id'
        );
        $statement->execute([':id' => $id]);
        $row = $statement->fetch();
        if (!is_array($row)) {
            return null;
        }
        $files = $this->database->connection()->prepare('SELECT id, original_name, mime_type, size_bytes, is_prebook_submission, is_signed_noc FROM booking_files WHERE booking_id = :booking_id');
        $files->execute([':booking_id' => $id]);
        $row['files'] = $files->fetchAll();
        $receipts = $this->database->connection()->prepare(
            'SELECT id, original_name, mime_type, size_bytes, receipt_type, created_at FROM booking_receipts WHERE booking_id = :booking_id ORDER BY id'
        );
        $receipts->execute([':booking_id' => $id]);
        $row['receipts'] = $receipts->fetchAll();
        $this->decodePrebookFields($row);
        $row['service_requirements'] = json_decode((string)($row['service_requirements_json'] ?? '[]'), true) ?: [];
        unset($row['service_requirements_json']);
        return $row;
    }

    public function findFile(int $id): ?array
    {
        $statement = $this->database->connection()->prepare(
            'SELECT f.id, f.booking_id, f.original_name, f.stored_name, f.mime_type, f.size_bytes, b.client_id
             FROM booking_files f JOIN bookings b ON b.id = f.booking_id WHERE f.id = :id'
        );
        $statement->execute([':id' => $id]);
        $row = $statement->fetch();
        return is_array($row) ? $row : null;
    }

    public function canClientAccessFile(int $fileId, int $clientId): bool
    {
        $statement = $this->database->connection()->prepare(
            'SELECT 1 FROM booking_files f JOIN bookings b ON b.id = f.booking_id
             WHERE f.id = :file_id AND b.client_id = :client_id'
        );
        $statement->execute([':file_id' => $fileId, ':client_id' => $clientId]);
        return $statement->fetchColumn() !== false;
    }

    public function findReceipt(int $id): ?array
    {
        $statement = $this->database->connection()->prepare(
            'SELECT r.id, r.booking_id, r.original_name, r.stored_name, r.mime_type, r.size_bytes, r.receipt_type, b.client_id
             FROM booking_receipts r JOIN bookings b ON b.id = r.booking_id WHERE r.id = :id'
        );
        $statement->execute([':id' => $id]);
        $row = $statement->fetch();
        return is_array($row) ? $row : null;
    }

    public function canClientAccessReceipt(int $receiptId, int $clientId): bool
    {
        $statement = $this->database->connection()->prepare(
            'SELECT 1 FROM booking_receipts r JOIN bookings b ON b.id = r.booking_id
             WHERE r.id = :receipt_id AND b.client_id = :client_id'
        );
        $statement->execute([':receipt_id' => $receiptId, ':client_id' => $clientId]);
        return $statement->fetchColumn() !== false;
    }

    public function cancel(int $id, int $clientId): bool
    {
        $statement = $this->database->connection()->prepare(
            "UPDATE bookings SET approval_status = 'cancelled'
             WHERE id = :id AND client_id = :client_id AND approval_status IN ('pending', 'prebooked')"
        );
        $statement->execute([':id' => $id, ':client_id' => $clientId]);
        return $statement->rowCount() === 1;
    }

    public function transition(int $id, string $status, string $remark, int $adminId, bool $allowDirectApproval = false): bool
    {
        $allowedStatuses = $status === 'approved'
            ? ($allowDirectApproval
                ? "approval_status IN ('pending', 'prebooked')"
                : "approval_status = 'prebooked' AND prebook_submitted_at IS NOT NULL")
            : "approval_status IN ('pending', 'prebooked')";
        $statement = $this->database->connection()->prepare(
            "UPDATE bookings SET approval_status = :status, admin_remark = :remark,
                    reviewed_by = :admin_id, reviewed_at = CURRENT_TIMESTAMP
             WHERE id = :id AND $allowedStatuses"
        );
        $statement->execute([':id' => $id, ':status' => $status, ':remark' => $remark, ':admin_id' => $adminId]);
        return $statement->rowCount() === 1;
    }

    public function requestClientDetails(int $id, string $remark): bool
    {
        $statement = $this->database->connection()->prepare(
            "UPDATE bookings SET admin_remark = :remark
             WHERE id = :id AND approval_status = 'pending'"
        );
        $statement->execute([':id' => $id, ':remark' => $remark]);
        return $statement->rowCount() === 1;
    }

    public function prebook(int $id, array $requirements, string $paymentInstructions): bool
    {
        $statement = $this->database->connection()->prepare(
            "UPDATE bookings SET approval_status = 'prebooked',
                    prebook_requirements = :requirements,
                    prebook_payment_instructions = :payment_instructions,
                    prebook_confirmations = NULL,
                    prebook_submitted_at = NULL
             WHERE id = :id AND approval_status = 'pending'"
        );
        $statement->execute([
            ':id' => $id,
            ':requirements' => json_encode($requirements, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ':payment_instructions' => $paymentInstructions,
        ]);
        return $statement->rowCount() === 1;
    }

    public function submitPrebooking(int $id, int $clientId, array $confirmations): bool
    {
        $statement = $this->database->connection()->prepare(
            "UPDATE bookings SET prebook_confirmations = :confirmations, prebook_submitted_at = CURRENT_TIMESTAMP
             WHERE id = :id AND client_id = :client_id AND approval_status = 'prebooked'
               AND prebook_submitted_at IS NULL"
        );
        $statement->execute([
            ':id' => $id,
            ':client_id' => $clientId,
            ':confirmations' => json_encode($confirmations, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
        return $statement->rowCount() === 1;
    }

    public function countFilesForBooking(int $bookingId): int
    {
        $statement = $this->database->connection()->prepare(
            'SELECT COUNT(*) FROM booking_files WHERE booking_id = :booking_id'
        );
        $statement->execute([':booking_id' => $bookingId]);
        return (int)$statement->fetchColumn();
    }

    public function countPrebookingFilesForBooking(int $bookingId): int
    {
        $statement = $this->database->connection()->prepare(
            'SELECT COUNT(*) FROM booking_files WHERE booking_id = :booking_id AND is_prebook_submission = 1'
        );
        $statement->execute([':booking_id' => $bookingId]);
        return (int)$statement->fetchColumn();
    }

    public function countPaymentReceipts(int $bookingId): int
    {
        $statement = $this->database->connection()->prepare(
            "SELECT COUNT(*) FROM booking_receipts WHERE booking_id = :booking_id AND receipt_type = 'payment'"
        );
        $statement->execute([':booking_id' => $bookingId]);
        return (int)$statement->fetchColumn();
    }

    public function updateClientDetails(int $id, int $clientId, string $purpose, ?string $companyName = null): bool
    {
        $companyNameUpdate = $companyName === null ? '' : ", company_name = NULLIF(:company_name, '')";
        $statement = $this->database->connection()->prepare(
            "UPDATE bookings SET purpose = :purpose$companyNameUpdate, admin_remark = NULL
             WHERE id = :id AND client_id = :client_id AND approval_status = 'pending'
               AND admin_remark IS NOT NULL AND admin_remark <> ''"
        );
        $parameters = [
            ':id' => $id,
            ':client_id' => $clientId,
            ':purpose' => $purpose,
        ];
        if ($companyName !== null) {
            $parameters[':company_name'] = $companyName;
        }
        $statement->execute($parameters);
        return $statement->rowCount() === 1;
    }

    public function countPendingByMonth(string $month): array
    {
        $start = $month . '-01';
        $end = (new \DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
        $statement = $this->database->connection()->prepare(
            "SELECT schedule_date, COUNT(*) AS pending_count FROM bookings
             WHERE approval_status IN ('pending', 'prebooked') AND schedule_date >= :start_date AND schedule_date < :end_date
             GROUP BY schedule_date"
        );
        $statement->execute([':start_date' => $start, ':end_date' => $end]);
        return $statement->fetchAll();
    }

    /** @param array<string, mixed> $row */
    private function decodePrebookFields(array &$row): void
    {
        foreach (['prebook_requirements', 'prebook_confirmations'] as $field) {
            $encoded = $row[$field] ?? null;
            if ($encoded === null || $encoded === '') {
                $row[$field] = [];
                continue;
            }
            try {
                $decoded = json_decode((string)$encoded, true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException $error) {
                throw new \RuntimeException('A booking has invalid prebooking data.', 0, $error);
            }
            if (!is_array($decoded) || !array_is_list($decoded)) {
                throw new \RuntimeException('A booking has invalid prebooking data.');
            }
            $row[$field] = $decoded;
        }
    }
}
