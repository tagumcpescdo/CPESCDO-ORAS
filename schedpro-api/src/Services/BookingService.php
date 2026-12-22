<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepositoryInterface;
use App\Repositories\BookingRepositoryInterface;
use App\Repositories\ServiceRepositoryInterface;

final class BookingService
{
    public function __construct(
        private readonly Database $database,
        private readonly BookingRepositoryInterface $bookings,
        private readonly ServiceRepositoryInterface $catalogue,
        private readonly BookingFileStorageInterface $files,
        private readonly NotificationService $notifications,
        private readonly AuditLogRepositoryInterface $audit,
        private readonly ?BookingDecisionEmailService $decisionEmails = null
    ) {
    }

    private function requiresPrebooking(array $detail): bool
    {
        return !in_array(
            mb_strtolower(trim((string)($detail['service_title'] ?? ''))),
            ['career guidance', 'skills and training'],
            true
        );
    }

    /** @return list<string> */
    private function prebookingRequirements(array $detail): array
    {
        return match (mb_strtolower(trim((string)($detail['service_title'] ?? '')))) {
            'local recruitment activity' => ["Mayor's Permit"],
            'special recruitment activity' => [
                "Mayor's Permit",
                'Valid DMW permit or applicable DMW recruitment document',
            ],
            default => array_values(array_filter(
                is_array($detail['service_requirements'] ?? null) ? $detail['service_requirements'] : [],
                static fn($requirement): bool => is_string($requirement) && trim($requirement) !== ''
            )),
        };
    }

    public function create(int $clientId, array $input, ?array $upload, string $ip): int
    {
        if (!$this->catalogue->isActiveService((int)$input['service_id'])
            || !$this->catalogue->isActiveMeetingType((int)$input['meeting_type_id'])) {
            throw new ValidationException('Choose an active service and meeting type.');
        }
        $this->validateAppointmentTime(
            (string)$input['schedule_date'],
            (string)$input['start_time'],
            (string)$input['end_time']
        );
        $stored = $this->files->store($upload);
        $pdo = $this->database->connection();
        $pdo->beginTransaction();
        try {
            $this->bookings->lockDate($input['schedule_date']);
            if ($this->bookings->overlaps(
                $input['schedule_date'],
                $input['start_time'],
                $input['end_time'],
                null,
                (int)$input['service_id'],
                $clientId
            )) {
                throw new ConflictException('This service has already been booked for the selected date.');
            }
            $id = $this->bookings->create([
                'client_id' => $clientId,
                'service_id' => (int)$input['service_id'],
                'meeting_type_id' => (int)$input['meeting_type_id'],
                'schedule_date' => $input['schedule_date'],
                'start_time' => $input['start_time'],
                'end_time' => $input['end_time'],
                'company_name' => $input['company_name'] ?? null,
                'purpose' => $input['purpose'],
            ]);
            $this->bookings->addFiles($id, $stored);
            $this->notifications->newBooking($id);
            $this->notifications->clientSubmitted($clientId, $id);
            $this->audit->record(null, 'booking.create', $id, $ip, 'client', $clientId);
            $pdo->commit();
            return $id;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->files->deleteStored($stored);
            throw $error;
        }
    }

    private function validateAppointmentTime(string $date, string $start, string $end): void
    {
        if ($start !== '08:00:00' || $end !== '17:00:00') {
            throw new ValidationException('Appointments cover the full office day from 8:00 AM to 5:00 PM.');
        }
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Manila'));
        if ($date < $now->format('Y-m-d')) {
            throw new ValidationException('Choose a future appointment date.');
        }
        $appointmentDate = new \DateTimeImmutable($date, new \DateTimeZone('Asia/Manila'));
        if ((int)$appointmentDate->format('N') >= 6) {
            throw new ValidationException('Appointments are only available Monday through Friday.');
        }
        if ($date === $now->format('Y-m-d') && $now->format('H:i:s') >= '08:00:00') {
            throw new ValidationException('Full office-day appointments must be requested before 8:00 AM or on a future date.');
        }
    }

    public function cancel(int $bookingId, int $clientId, string $ip): void
    {
        $detail = $this->bookings->findDetail($bookingId);
        if ($detail === null || (int)$detail['client_id'] !== $clientId) {
            throw new NotFoundException('Booking not found.');
        }
        $pdo = $this->database->connection();
        $pdo->beginTransaction();
        try {
            $this->bookings->lockDate((string)$detail['schedule_date']);
            if (!$this->bookings->cancel($bookingId, $clientId)) {
                throw new ConflictException('Only a pending booking can be cancelled.');
            }
            $this->notifications->clientCancelled($clientId, $bookingId);
            $this->audit->record(null, 'booking.cancel', $bookingId, $ip, 'client', $clientId);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function review(int $bookingId, string $status, string $remark, int $adminId, string $ip, ?array $receiptUpload = null): bool
    {
        $detail = $this->bookings->findDetail($bookingId);
        if ($detail === null) {
            throw new NotFoundException('Booking not found.');
        }
        if ($status === 'rejected' && trim($remark) === '') {
            throw new ValidationException('A remark is required when rejecting a booking.');
        }
        if (!in_array($status, ['approved', 'rejected'], true)) {
            throw new ValidationException('Invalid booking review status.');
        }
        if ($status === 'rejected' && $receiptUpload !== null) {
            throw new ValidationException('A receipt can only be attached to an approved booking.');
        }
        $requiresPrebooking = $this->requiresPrebooking($detail);
        if ($status === 'approved') {
            if ($requiresPrebooking) {
                if (($detail['approval_status'] ?? null) !== 'prebooked'
                    || empty($detail['prebook_submitted_at'])) {
                    throw new ConflictException('The client must submit prebooking requirements and payment proof before approval.');
                }
                if ($this->bookings->countPaymentReceipts($bookingId) < 1) {
                    throw new ConflictException('The client payment receipt must be submitted before approval.');
                }
                $requiredDocumentCount = count($detail['prebook_requirements'] ?? []);
                if ($this->bookings->countPrebookingFilesForBooking($bookingId) < $requiredDocumentCount) {
                    throw new ConflictException('Submit a document for each service requirement before approval.');
                }
            } elseif (!in_array($detail['approval_status'] ?? null, ['pending', 'prebooked'], true)) {
                throw new ConflictException('Only a pending request can be approved.');
            }
        }
        $receipts = $status === 'approved' ? $this->files->storeReceipt($receiptUpload) : [];
        $pdo = $this->database->connection();
        try {
            $pdo->beginTransaction();
            $this->bookings->lockDate((string)$detail['schedule_date']);
            if ($status === 'approved' && $this->bookings->overlaps(
                (string)$detail['schedule_date'],
                (string)$detail['start_time'],
                (string)$detail['end_time'],
                $bookingId,
                isset($detail['service_id']) ? (int)$detail['service_id'] : null,
                (int)$detail['client_id']
            )) {
                throw new ConflictException('This service has already been booked for the selected date.');
            }
            $transitioned = $status === 'approved' && !$requiresPrebooking
                ? $this->bookings->transition($bookingId, $status, trim($remark), $adminId, true)
                : $this->bookings->transition($bookingId, $status, trim($remark), $adminId);
            if (!$transitioned) {
                throw new ConflictException('This booking has already been reviewed.');
            }
            if ($receipts !== []) {
                $this->bookings->addReceipts($bookingId, $adminId, $receipts);
            }
            $this->notifications->clientReviewed((int)$detail['client_id'], $bookingId, $status, trim($remark), $receipts !== []);
            $this->audit->record($adminId, 'booking.' . $status, $bookingId, $ip);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->files->deleteStored($receipts);
            throw $error;
        }
        $emailAttachments = array_map(
            static fn(array $receipt): array => [
                'name' => (string)$receipt['original_name'],
                'path' => (string)$receipt['path'],
            ],
            $receipts
        );
        return $this->decisionEmails?->sendDecision($detail, $status, trim($remark), $emailAttachments) ?? false;
    }

    public function prebook(int $bookingId, int $adminId, string $ip, ?array $signedNocUpload = null): bool
    {
        $detail = $this->bookings->findDetail($bookingId);
        if ($detail === null) {
            throw new NotFoundException('Booking not found.');
        }
        $serviceTitle = mb_strtolower(trim((string)($detail['service_title'] ?? '')));
        $isRecruitment = in_array($serviceTitle, ['local recruitment activity', 'special recruitment activity'], true);
        if (!$this->requiresPrebooking($detail)) {
            throw new ValidationException('This service does not use pre-booking.');
        }
        if (($detail['approval_status'] ?? null) !== 'pending') {
            throw new ConflictException('Only a pending request can be pre-booked.');
        }
        if ($isRecruitment && ($signedNocUpload === null || !isset($signedNocUpload['name']))) {
            throw new ValidationException('Upload the signed NOC as a PDF or image before issuing it to the client.');
        }
        if (!$isRecruitment && $signedNocUpload !== null) {
            throw new ValidationException('Signed NOC uploads are only available for LRA and SRA requests.');
        }
        $requirements = $this->prebookingRequirements($detail);
        $paymentInstructions = match ($serviceTitle) {
            'local recruitment activity', 'special recruitment activity' =>
                'After paying through the Accounting Office, upload a clear photo or scan of the official receipt.',
            default => trim((string)($detail['service_payment_instructions'] ?? '')),
        };
        if ($requirements === [] || $paymentInstructions === '') {
            throw new ValidationException('This service is not configured for pre-booking.');
        }

        $signedNoc = $isRecruitment ? $this->files->storeReceipt($signedNocUpload) : [];
        if ($isRecruitment && count($signedNoc) !== 1) {
            $this->files->deleteStored($signedNoc);
            throw new ValidationException('Upload exactly one signed NOC PDF or image.');
        }

        $signedNocPersisted = false;
        try {
            $pdo = $this->database->connection();
            $pdo->beginTransaction();
            try {
                if ($isRecruitment) {
                    $this->bookings->addSignedNocFile($bookingId, $signedNoc[0]);
                }
                if (!$this->bookings->prebook($bookingId, $requirements, $paymentInstructions)) {
                    throw new ConflictException('This booking is no longer pending.');
                }
                $this->notifications->clientPrebooked((int)$detail['client_id'], $bookingId, (string)$detail['service_title']);
                $this->audit->record($adminId, 'booking.prebooked', $bookingId, $ip);
                $pdo->commit();
                $signedNocPersisted = $isRecruitment;
            } catch (\Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $error;
            }

            $emailAttachments = array_map(
                static fn(array $file): array => [
                    'name' => (string)$file['original_name'],
                    'path' => (string)$file['path'],
                ],
                $signedNoc
            );
            return $this->decisionEmails?->sendPrebooked($detail, $requirements, $paymentInstructions, $emailAttachments) ?? false;
        } finally {
            if ($signedNoc !== [] && !$signedNocPersisted) {
                $this->files->deleteStored($signedNoc);
            }
        }
    }

    public function submitPrebooking(
        int $bookingId,
        int $clientId,
        array $confirmations,
        ?array $documentUpload,
        ?array $paymentReceiptUpload,
        string $ip
    ): void {
        $detail = $this->bookings->findDetail($bookingId);
        if ($detail === null || (int)$detail['client_id'] !== $clientId) {
            throw new NotFoundException('Booking not found.');
        }
        if (!$this->requiresPrebooking($detail)) {
            throw new ConflictException('This service does not use pre-booking.');
        }
        if (($detail['approval_status'] ?? null) !== 'prebooked' || !empty($detail['prebook_submitted_at'])) {
            throw new ConflictException('This pre-booked request is not waiting for client submission.');
        }
        $requirements = $detail['prebook_requirements'] ?? [];
        $confirmed = array_values(array_unique(array_filter(
            array_map(static fn($item): string => is_string($item) ? trim($item) : '', $confirmations),
            static fn(string $item): bool => $item !== ''
        )));
        $expected = array_values(array_map('strval', $requirements));
        sort($confirmed);
        sort($expected);
        if ($confirmed !== $expected) {
            throw new ValidationException('Confirm that you have met every service requirement before submitting.');
        }
        if ($paymentReceiptUpload === null) {
            throw new ValidationException('Upload your Accounting Office payment receipt before submitting.');
        }
        if ($this->bookings->countPaymentReceipts($bookingId) > 0) {
            throw new ConflictException('A payment receipt has already been submitted for this request.');
        }

        $storedDocuments = $this->files->store($documentUpload);
        $storedReceipt = [];
        try {
            $storedReceipt = $this->files->storeReceipt($paymentReceiptUpload);
            if (count($storedReceipt) !== 1) {
                throw new ValidationException('Upload one payment receipt to continue.');
            }
            if ($this->bookings->countPrebookingFilesForBooking($bookingId) + count($storedDocuments) < count($requirements)) {
                throw new ValidationException('Attach at least one document for each service requirement before submitting.');
            }
            if ($this->bookings->countPrebookingFilesForBooking($bookingId) + count($storedDocuments) > 5) {
                throw new ValidationException('A booking can have up to five service documents in total.');
            }

            $pdo = $this->database->connection();
            $pdo->beginTransaction();
            try {
                if (!$this->bookings->submitPrebooking($bookingId, $clientId, $confirmed)) {
                    throw new ConflictException('This request has already received a client submission.');
                }
                $this->bookings->addPrebookingFiles($bookingId, $storedDocuments);
                $this->bookings->addPaymentReceipts($bookingId, $clientId, $storedReceipt);
                $this->notifications->adminsReceivedPrebooking($clientId, $bookingId);
                $this->audit->record(null, 'booking.prebook_submitted', $bookingId, $ip, 'client', $clientId);
                $pdo->commit();
            } catch (\Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $error;
            }
        } catch (\Throwable $error) {
            $this->files->deleteStored($storedDocuments);
            $this->files->deleteStored($storedReceipt);
            throw $error;
        }
    }

    public function requestClientDetails(int $bookingId, string $remark, int $adminId, string $ip): void
    {
        $detail = $this->bookings->findDetail($bookingId);
        if ($detail === null) {
            throw new NotFoundException('Booking not found.');
        }
        if (($detail['approval_status'] ?? null) !== 'pending') {
            throw new ConflictException('Only a pending booking can be returned for more details.');
        }
        $remark = trim($remark);
        if ($remark === '') {
            throw new ValidationException('A helpful note is required to request missing details.');
        }

        $pdo = $this->database->connection();
        $pdo->beginTransaction();
        try {
            if (!$this->bookings->requestClientDetails($bookingId, $remark)) {
                throw new ConflictException('This booking has already been reviewed.');
            }
            $this->notifications->clientNeedsDetails((int)$detail['client_id'], $bookingId, $remark);
            $this->audit->record($adminId, 'booking.details_requested', $bookingId, $ip);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function updateClientDetails(
        int $bookingId,
        int $clientId,
        string $purpose,
        ?array $upload,
        string $ip,
        ?string $companyName = null
    ): void
    {
        $detail = $this->bookings->findDetail($bookingId);
        if ($detail === null || (int)$detail['client_id'] !== $clientId) {
            throw new NotFoundException('Booking not found.');
        }
        if (($detail['approval_status'] ?? null) !== 'pending' || trim((string)($detail['admin_remark'] ?? '')) === '') {
            throw new ConflictException('This booking is not waiting for additional details.');
        }
        $purpose = trim($purpose);
        if ($purpose === '' || mb_strlen($purpose) > 5000) {
            throw new ValidationException('Add the updated purpose or notes before sending your changes.');
        }
        if ($companyName !== null) {
            $companyName = trim($companyName);
            if (mb_strlen($companyName) > 255) {
                throw new ValidationException('Company or organization name cannot exceed 255 characters.');
            }
        }

        $stored = $this->files->store($upload);
        $pdo = $this->database->connection();
        try {
            if ($this->bookings->countFilesForBooking($bookingId) + count($stored) > 5) {
                throw new ValidationException('A booking can have up to five documents in total.');
            }
            $pdo->beginTransaction();
            if (!$this->bookings->updateClientDetails($bookingId, $clientId, $purpose, $companyName)) {
                throw new ConflictException('This booking is no longer waiting for your updates.');
            }
            $this->bookings->addFiles($bookingId, $stored);
            $this->notifications->clientDetailsUpdated($clientId, $bookingId);
            $this->audit->record(null, 'booking.details_updated', $bookingId, $ip, 'client', $clientId);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->files->deleteStored($stored);
            throw $error;
        }
    }

    public function mine(int $clientId): array { return $this->bookings->findMine($clientId); }
    public function requests(string $status, bool $includeReviewer = false): array
    {
        return $includeReviewer
            ? $this->bookings->findRequests($status, true)
            : $this->bookings->findRequests($status);
    }

    public function detail(int $id, bool $includeReviewer = false): array
    {
        $detail = $includeReviewer
            ? $this->bookings->findDetail($id, true)
            : $this->bookings->findDetail($id);
        return $detail ?? throw new NotFoundException('Booking not found.');
    }
    public function file(int $id): array { return $this->bookings->findFile($id) ?? throw new NotFoundException('File not found.'); }
    public function canClientAccessFile(int $fileId, int $clientId): bool { return $this->bookings->canClientAccessFile($fileId, $clientId); }
    public function receipt(int $id): array { return $this->bookings->findReceipt($id) ?? throw new NotFoundException('Receipt not found.'); }
    public function canClientAccessReceipt(int $receiptId, int $clientId): bool { return $this->bookings->canClientAccessReceipt($receiptId, $clientId); }
    public function pendingCounts(string $month): array { return $this->bookings->countPendingByMonth($month); }
}
