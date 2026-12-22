<?php
declare(strict_types=1);

namespace App\Models;

final class Notification
{
    public static function fromRow(array $row): array
    {
        return [
            'id' => (int)$row['id'],
            'type' => (string)$row['type'],
            'message' => (string)$row['message'],
            'booking_id' => isset($row['booking_id']) ? (int)$row['booking_id'] : null,
            'is_read' => (bool)$row['is_read'],
            'created_at' => (string)$row['created_at'],
        ];
    }
}
