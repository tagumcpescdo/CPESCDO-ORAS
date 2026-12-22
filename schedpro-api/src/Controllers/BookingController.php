<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Exceptions\ValidationException;
use App\Services\BookingService;

final class BookingController
{
    public function __construct(private readonly BookingService $bookings, private readonly Validator $validator)
    {
    }

    public function create(Request $request, int $clientId): Response
    {
        if (preg_match('/^multipart\/form-data(?:\s*;|$)/i', $request->header('Content-Type') ?? '') !== 1) {
            throw new ValidationException('Booking requests must use multipart form data.');
        }
        $input = $request->form();
        $allowed = ['service_id', 'meeting_type_id', 'schedule_date', 'start_time', 'end_time', 'purpose', 'company_name'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw new ValidationException('Request contains unsupported booking fields.');
        }
        $serviceId = filter_var($input['service_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $meetingId = filter_var($input['meeting_type_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $date = $this->validator->date($input['schedule_date'] ?? null, 'schedule date');
        $start = $this->validator->time($input['start_time'] ?? null, 'start time');
        $end = $this->validator->time($input['end_time'] ?? null, 'end time');
        $purpose = trim(is_string($input['purpose'] ?? null) ? $input['purpose'] : '');
        $companyName = $input['company_name'] ?? '';
        if (!is_string($companyName)) {
            throw new ValidationException('Company or organization name must be text.');
        }
        $companyName = trim($companyName);
        if ($serviceId === false || $meetingId === false || $purpose === '' || mb_strlen($purpose) > 5000
            || mb_strlen($companyName) > 255 || $start >= $end) {
            throw new ValidationException('Check the service, meeting type, time, and purpose fields.');
        }
        $id = $this->bookings->create($clientId, [
            'service_id' => $serviceId,
            'meeting_type_id' => $meetingId,
            'schedule_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'company_name' => $companyName === '' ? null : $companyName,
            'purpose' => $purpose,
        ], isset($request->files()['files']) && is_array($request->files()['files']) ? $request->files()['files'] : null, $request->ip());
        return Response::success(['id' => $id, 'approval_status' => 'pending'], 'Booking request submitted.', 201);
    }

    public function mine(int $clientId): Response { return Response::success($this->bookings->mine($clientId)); }

    public function update(Request $request, int $clientId): Response
    {
        if (preg_match('/^multipart\/form-data(?:\s*;|$)/i', $request->header('Content-Type') ?? '') !== 1) {
            throw new ValidationException('Booking updates must use multipart form data.');
        }
        $input = $request->form();
        if (array_diff(array_keys($input), ['id', 'purpose', 'company_name']) !== []
            || array_diff(array_keys($request->files()), ['files']) !== []) {
            throw new ValidationException('Request contains unsupported booking update fields.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $purpose = trim(is_string($input['purpose'] ?? null) ? $input['purpose'] : '');
        $companyName = null;
        if (array_key_exists('company_name', $input)) {
            if (!is_string($input['company_name'])) {
                throw new ValidationException('Company or organization name must be text.');
            }
            $companyName = trim($input['company_name']);
            if (mb_strlen($companyName) > 255) {
                throw new ValidationException('Company or organization name cannot exceed 255 characters.');
            }
        }
        if ($id === false || $purpose === '' || mb_strlen($purpose) > 5000) {
            throw new ValidationException('Add the updated purpose or notes before sending your changes.');
        }
        $this->bookings->updateClientDetails(
            $id,
            $clientId,
            $purpose,
            isset($request->files()['files']) && is_array($request->files()['files']) ? $request->files()['files'] : null,
            $request->ip(),
            $companyName
        );
        return Response::success([
            'id' => $id,
            'approval_status' => 'pending',
        ], 'Your updated details were sent to the office for review.');
    }

    public function submitPrebooking(Request $request, int $clientId): Response
    {
        if (preg_match('/^multipart\/form-data(?:\s*;|$)/i', $request->header('Content-Type') ?? '') !== 1) {
            throw new ValidationException('Prebooking submissions must use multipart form data.');
        }
        $input = $request->form();
        if (array_diff(array_keys($input), ['id', 'confirmations']) !== []
            || array_diff(array_keys($request->files()), ['files', 'payment_receipt']) !== []) {
            throw new ValidationException('Request contains unsupported prebooking fields.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $confirmationsJson = $input['confirmations'] ?? null;
        if ($id === false || !is_string($confirmationsJson)) {
            throw new ValidationException('A valid booking and requirement confirmations are required.');
        }
        try {
            $confirmations = json_decode($confirmationsJson, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new ValidationException('Requirement confirmations are invalid.');
        }
        if (!is_array($confirmations) || !array_is_list($confirmations)) {
            throw new ValidationException('Requirement confirmations are invalid.');
        }
        $files = $request->files();
        $documentUpload = isset($files['files']) && is_array($files['files']) ? $files['files'] : null;
        $paymentReceipt = $files['payment_receipt'] ?? null;
        if ($paymentReceipt !== null && !is_array($paymentReceipt)) {
            throw new ValidationException('The payment receipt upload is invalid.');
        }
        $this->bookings->submitPrebooking(
            $id,
            $clientId,
            $confirmations,
            $documentUpload,
            $paymentReceipt,
            $request->ip()
        );
        return Response::success([
            'id' => $id,
            'approval_status' => 'prebooked',
        ], 'Your requirements and payment receipt were sent to the office for review.');
    }

    public function cancel(Request $request, int $clientId): Response
    {
        $input = $request->json();
        if (array_diff(array_keys($input), ['id']) !== []) {
            throw new ValidationException('Invalid cancellation request.');
        }
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new ValidationException('A valid booking is required.');
        }
        $this->bookings->cancel($id, $clientId, $request->ip());
        return Response::success(['id' => $id], 'Pending booking cancelled.');
    }
}
