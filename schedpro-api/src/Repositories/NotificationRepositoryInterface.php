<?php
declare(strict_types=1);

namespace App\Repositories;

interface NotificationRepositoryInterface
{
    public function notifyAdmins(string $type, string $message, ?int $bookingId): void;
    public function createClient(int $clientId, string $type, string $message, ?int $bookingId): void;
    public function list(string $recipientType, int $recipientId): array;
    public function countUnread(string $recipientType, int $recipientId): int;
    public function markRead(int $id, string $recipientType, int $recipientId): bool;
    public function markAllRead(string $recipientType, int $recipientId): void;
}
