<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\NotificationService;

final class NotificationController
{
    public function __construct(private readonly NotificationService $notifications)
    {
    }

    public function list(string $type, int $id): Response
    {
        $items = $this->notifications->list($type, $id);
        return Response::success(['items' => $items, 'unread_count' => $this->notifications->unreadCount($type, $id)]);
    }

    public function read(Request $request, string $type, int $id): Response
    {
        $input = $request->json();
        if (array_diff(array_keys($input), ['id', 'all']) !== []) {
            throw new ValidationException('Invalid notification update.');
        }
        if (($input['all'] ?? false) === true) {
            $this->notifications->markAllRead($type, $id);
            return Response::success(['all_read' => true], 'Notifications marked as read.');
        }
        $notificationId = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($notificationId === false || !$this->notifications->markRead($notificationId, $type, $id)) {
            throw new ValidationException('Notification was not found.');
        }
        return Response::success(['id' => $notificationId], 'Notification marked as read.');
    }
}
