<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\NotificationRepositoryInterface;

final class NotificationService
{
    public function __construct(private readonly NotificationRepositoryInterface $notifications)
    {
    }

    public function newBooking(int $bookingId): void
    {
        $this->notifications->notifyAdmins('booking.created', 'A new booking request is waiting for review.', $bookingId);
    }

    public function clientSubmitted(int $clientId, int $bookingId): void
    {
        $this->notifications->createClient($clientId, 'booking.submitted', 'Your booking request was submitted and is pending review.', $bookingId);
    }

    public function clientNeedsDetails(int $clientId, int $bookingId, string $remark): void
    {
        $this->notifications->createClient(
            $clientId,
            'booking.details_requested',
            'Your booking request is still pending. Please update the requested details: ' . $remark,
            $bookingId
        );
    }

    public function clientPrebooked(int $clientId, int $bookingId, string $serviceTitle): void
    {
        $isRecruitment = in_array(
            mb_strtolower(trim($serviceTitle)),
            ['local recruitment activity', 'special recruitment activity'],
            true
        );
        $this->notifications->createClient(
            $clientId,
            'booking.prebooked',
            $isRecruitment
                ? 'Your ' . $serviceTitle . ' request is at the post-NOC document stage. Submit the required permit documents and Accounting Office receipt to continue.'
                : 'Your ' . $serviceTitle . ' request is pre-booked. Submit the required documents and payment receipt to continue.',
            $bookingId
        );
    }

    public function adminsReceivedPrebooking(int $clientId, int $bookingId): void
    {
        $this->notifications->notifyAdmins(
            'booking.prebook_submitted',
            'A client submitted required documents and payment proof for a pre-booked request.',
            $bookingId
        );
        $this->notifications->createClient(
            $clientId,
            'booking.prebook_submitted',
            'Your documents and payment receipt were sent to the office for review.',
            $bookingId
        );
    }

    public function clientDetailsUpdated(int $clientId, int $bookingId): void
    {
        $this->notifications->notifyAdmins('booking.details_updated', 'A client updated the requested details for a booking.', $bookingId);
        $this->notifications->createClient(
            $clientId,
            'booking.details_updated',
            'Your updated details were sent to the office. Your booking is pending review.',
            $bookingId
        );
    }

    public function clientCancelled(int $clientId, int $bookingId): void
    {
        $this->notifications->notifyAdmins('booking.cancelled', 'A client cancelled a pending booking.', $bookingId);
        $this->notifications->createClient($clientId, 'booking.cancelled', 'Your pending booking was cancelled.', $bookingId);
    }

    public function clientReviewed(int $clientId, int $bookingId, string $status, string $remark, bool $receiptAttached = false): void
    {
        $message = $status === 'approved' ? 'Your booking request was approved.' : 'Your booking request was rejected.';
        if ($receiptAttached) {
            $message .= ' The admin sent you a schedule receipt. Preview or download it in My bookings.';
        }
        if ($remark !== '') {
            $message .= ' Admin remark: ' . $remark;
        }
        $this->notifications->createClient($clientId, 'booking.' . $status, $message, $bookingId);
    }

    public function list(string $type, int $id): array
    {
        return $this->notifications->list($type, $id);
    }

    public function unreadCount(string $type, int $id): int
    {
        return $this->notifications->countUnread($type, $id);
    }

    public function markRead(int $notificationId, string $type, int $id): bool
    {
        return $this->notifications->markRead($notificationId, $type, $id);
    }

    public function markAllRead(string $type, int $id): void
    {
        $this->notifications->markAllRead($type, $id);
    }
}
