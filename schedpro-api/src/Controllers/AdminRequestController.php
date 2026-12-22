<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\BookingService;
use App\Services\CareerConfirmationLetterService;

final class AdminRequestController
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly CareerConfirmationLetterService $letters
    ) {
    }

    public function list(Request $request, bool $includeReviewer = false): Response
    {
        $status = $request->query('status') ?? 'pending';
        if (!is_string($status) || !in_array($status, ['pending', 'prebooked', 'approved', 'rejected', 'all'], true)
            || array_diff($request->queryKeys(), ['status']) !== []) {
            throw new ValidationException('Choose a valid request filter.');
        }
        return Response::success($this->bookings->requests($status, $includeReviewer));
    }

    public function detail(Request $request, bool $includeReviewer = false): Response
    {
        if (array_diff($request->queryKeys(), ['id']) !== []) {
            throw new ValidationException('Invalid booking identifier.');
        }
        $id = filter_var($request->query('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new ValidationException('A valid booking identifier is required.');
        }
        return Response::success($this->bookings->detail($id, $includeReviewer));
    }

    public function review(Request $request, int $adminId, string $status): Response
    {
        $multipart = preg_match('/^multipart\/form-data(?:\s*;|$)/i', $request->header('Content-Type') ?? '') === 1;
        $receipt = null;
        if ($multipart) {
            if ($status !== 'approved' || array_diff(array_keys($request->files()), ['receipt']) !== []) {
                throw new ValidationException('Receipt files can only be uploaded while approving a booking.');
            }
            $input = $request->form();
            $receipt = $request->files()['receipt'] ?? null;
            if ($receipt !== null && !is_array($receipt)) {
                throw new ValidationException('The receipt upload is invalid.');
            }
        } else {
            if ($request->files() !== []) {
                throw new ValidationException('Uploaded files require multipart form data.');
            }
            $input = $request->json();
        }
        if (array_diff(array_keys($input), ['id', 'remark']) !== []) {
            throw new ValidationException('Invalid booking review request.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $remark = $input['remark'] ?? '';
        if ($id === false || !is_string($remark) || mb_strlen($remark) > 2000) {
            throw new ValidationException('Check the booking and remark.');
        }
        $emailSent = $this->bookings->review($id, $status, trim($remark), $adminId, $request->ip(), $receipt);
        $message = 'Booking ' . $status . '.';
        if (!$emailSent) {
            $message .= ' The in-app notification was saved, but the client email could not be sent.';
        }
        return Response::success([
            'id' => $id,
            'approval_status' => $status,
            'email_sent' => $emailSent,
        ], $message);
    }

    public function requestClientDetails(Request $request, int $adminId): Response
    {
        $input = $request->json();
        if (array_diff(array_keys($input), ['id', 'remark']) !== []) {
            throw new ValidationException('Invalid missing-details request.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $remark = $input['remark'] ?? null;
        if ($id === false || !is_string($remark) || trim($remark) === '' || mb_strlen($remark) > 2000) {
            throw new ValidationException('A helpful note is required to request missing details.');
        }
        $this->bookings->requestClientDetails($id, trim($remark), $adminId, $request->ip());
        return Response::success([
            'id' => $id,
            'approval_status' => 'pending',
        ], 'The client was asked to provide more details.');
    }

    public function prebook(Request $request, int $adminId): Response
    {
        $multipart = preg_match('/^multipart\/form-data(?:\s*;|$)/i', $request->header('Content-Type') ?? '') === 1;
        if ($multipart) {
            $input = $request->form();
            if (array_diff(array_keys($request->files()), ['signed_noc']) !== []) {
                throw new ValidationException('Only a signed NOC upload is allowed with this prebooking request.');
            }
        } else {
            if ($request->files() !== []) {
                throw new ValidationException('Signed NOC files require multipart form data.');
            }
            $input = $request->json();
        }
        if (array_diff(array_keys($input), ['id']) !== []) {
            throw new ValidationException('Invalid prebooking request.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new ValidationException('A valid booking identifier is required.');
        }
        $signedNoc = $request->files()['signed_noc'] ?? null;
        if ($signedNoc !== null && !is_array($signedNoc)) {
            throw new ValidationException('The signed NOC upload is invalid.');
        }
        $emailSent = $this->bookings->prebook($id, $adminId, $request->ip(), $signedNoc);
        $message = 'The client was asked to complete the service requirements and payment.';
        if (!$emailSent) {
            $message .= ' The in-app notification was saved, but the client email could not be sent.';
        }
        return Response::success([
            'id' => $id,
            'approval_status' => 'prebooked',
            'email_sent' => $emailSent,
        ], $message);
    }

    public function recruitmentNoc(Request $request): Response
    {
        $input = $request->json();
        if (array_diff(array_keys($input), ['id', 'employer_name', 'schedule_date', 'requirements_confirmed']) !== []) {
            throw new ValidationException('Invalid NOC generation request.');
        }

        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $employerName = $input['employer_name'] ?? null;
        $scheduleDate = $input['schedule_date'] ?? null;
        if ($id === false
            || !\is_string($employerName)
            || !\is_string($scheduleDate)
            || ($input['requirements_confirmed'] ?? null) !== true) {
            throw new ValidationException('Confirm the required documents and provide a valid employer name and activity date.');
        }

        $booking = $this->bookings->detail($id);
        if (($booking['approval_status'] ?? null) !== 'pending') {
            throw new \App\Exceptions\ConflictException('A recruitment NOC can only be generated for a pending request.');
        }

        $letter = $this->letters->createRecruitmentNoc($booking, $employerName, $scheduleDate);
        try {
            $contents = file_get_contents($letter['path']);
            if (!\is_string($contents)) {
                throw new \RuntimeException('The generated recruitment NOC could not be read.');
            }
            return Response::file(
                $contents,
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                $letter['name']
            );
        } finally {
            @unlink($letter['path']);
        }
    }

    public function pendingCounts(Request $request): Response
    {
        $month = $request->query('month');
        if (!is_string($month) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1
            || array_diff($request->queryKeys(), ['month']) !== []) {
            throw new ValidationException('month must use YYYY-MM format.');
        }
        return Response::success($this->bookings->pendingCounts($month));
    }
}
