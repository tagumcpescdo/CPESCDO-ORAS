<?php
declare(strict_types=1);

namespace App\Repositories;

interface BookingRepositoryInterface
{
    public function lockDate(string $date): void;
    public function overlaps(string $date, string $start, string $end, ?int $excludeBookingId = null, ?int $serviceId = null, ?int $clientId = null): bool;
    public function create(array $booking): int;
    public function findApprovedForReminder(string $date): array;
    public function markReminderEmailSent(int $id): bool;
    public function addFiles(int $bookingId, array $files): void;
    public function addPrebookingFiles(int $bookingId, array $files): void;
    public function addSignedNocFile(int $bookingId, array $file): void;
    public function addReceipts(int $bookingId, int $adminId, array $receipts): void;
    public function addPaymentReceipts(int $bookingId, int $clientId, array $receipts): void;
    public function findMine(int $clientId): array;
    public function findRequests(string $status, bool $includeReviewer = false): array;
    public function findDetail(int $id, bool $includeReviewer = false): ?array;
    public function findFile(int $id): ?array;
    public function canClientAccessFile(int $fileId, int $clientId): bool;
    public function findReceipt(int $id): ?array;
    public function canClientAccessReceipt(int $receiptId, int $clientId): bool;
    public function cancel(int $id, int $clientId): bool;
    public function transition(int $id, string $status, string $remark, int $adminId, bool $allowDirectApproval = false): bool;
    public function requestClientDetails(int $id, string $remark): bool;
    public function prebook(int $id, array $requirements, string $paymentInstructions): bool;
    public function submitPrebooking(int $id, int $clientId, array $confirmations): bool;
    public function countFilesForBooking(int $bookingId): int;
    public function countPrebookingFilesForBooking(int $bookingId): int;
    public function countPaymentReceipts(int $bookingId): int;
    public function updateClientDetails(int $id, int $clientId, string $purpose, ?string $companyName = null): bool;
    public function countPendingByMonth(string $month): array;
}
