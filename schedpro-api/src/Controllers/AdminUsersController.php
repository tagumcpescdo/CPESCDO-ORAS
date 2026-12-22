<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\ClientRepositoryInterface;

final class AdminUsersController
{
    public function __construct(private readonly ClientRepositoryInterface $clients)
    {
    }

    public function list(Request $request): Response
    {
        if ($request->queryKeys() !== []) {
            throw new ValidationException('This endpoint does not accept query parameters.');
        }

        $users = [];
        foreach ($this->clients->findAllWithBookings() as $row) {
            $clientId = (int)$row['client_id'];
            if (!isset($users[$clientId])) {
                $users[$clientId] = [
                    'id' => $clientId,
                    'full_name' => (string)$row['full_name'],
                    'email' => (string)$row['email'],
                    'phone' => (string)$row['phone'],
                    'created_at' => (string)$row['user_created_at'],
                    'bookings' => [],
                ];
            }

            if ($row['booking_id'] === null) {
                continue;
            }

            $users[$clientId]['bookings'][] = [
                'id' => (int)$row['booking_id'],
                'service_title' => (string)$row['service_title'],
                'meeting_type' => (string)$row['meeting_type'],
                'schedule_date' => (string)$row['schedule_date'],
                'start_time' => (string)$row['start_time'],
                'end_time' => (string)$row['end_time'],
                'company_name' => isset($row['company_name']) ? (string)$row['company_name'] : null,
                'purpose' => (string)$row['purpose'],
                'approval_status' => (string)$row['approval_status'],
                'requested_at' => isset($row['requested_at']) ? (string)$row['requested_at'] : null,
                'reviewed_at' => isset($row['reviewed_at']) ? (string)$row['reviewed_at'] : null,
            ];
        }

        return Response::success(array_values($users));
    }
}
