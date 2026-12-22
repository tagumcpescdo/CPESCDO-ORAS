<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\DTO\CreateScheduleRequest;
use App\DTO\UpdateScheduleRequest;
use App\Exceptions\ValidationException;
use App\Services\ScheduleService;

final class ScheduleController
{
    /** Receives the service and validator used by schedule actions. */
    public function __construct(
        private readonly ScheduleService $schedules,
        private readonly Validator $validator
    ) {
    }

    /** Returns month records in the authorized public or admin shape. */
    public function list(Request $request, bool $public, ?int $clientId = null): Response
    {
        $allowed = $public ? ['month', 'public', 'serviceId'] : ['month'];
        if (array_diff($request->queryKeys(), $allowed) !== []) {
            throw new ValidationException('Request contains unsupported query fields.');
        }
        $month = $request->query('month');
        if (!is_string($month)) {
            throw new ValidationException('month must use YYYY-MM format.');
        }
        $serviceId = $public ? $this->serviceId($request) : null;
        return Response::success($this->schedules->list($month, $public, $clientId, $serviceId));
    }

    /** Returns day records in the authorized public or admin shape. */
    public function day(Request $request, bool $public, ?int $clientId = null): Response
    {
        $allowed = $public ? ['date', 'public', 'serviceId'] : ['date'];
        if (array_diff($request->queryKeys(), $allowed) !== []) {
            throw new ValidationException('Request contains unsupported query fields.');
        }
        $date = $request->query('date');
        if (!is_string($date)) {
            throw new ValidationException('date must use YYYY-MM-DD format.');
        }
        $serviceId = $public ? $this->serviceId($request) : null;
        return Response::success($this->schedules->day($date, $public, $this->validator, $clientId, $serviceId));
    }

    /** Returns upcoming office-day availability in the requested calendar month. */
    public function suggestions(Request $request): Response
    {
        if (array_diff($request->queryKeys(), ['month', 'serviceId']) !== []) {
            throw new ValidationException('Request contains unsupported query fields.');
        }
        $month = $request->query('month');
        if ($month !== null && !is_string($month)) {
            throw new ValidationException('month must use YYYY-MM format.');
        }
        return Response::success($this->schedules->suggestions($month, $this->serviceId($request)));
    }

    private function serviceId(Request $request): ?int
    {
        $serviceId = $request->query('serviceId');
        if ($serviceId === null) {
            return null;
        }
        if (!is_string($serviceId) || preg_match('/^[1-9][0-9]*$/', $serviceId) !== 1) {
            throw new ValidationException('serviceId must be a positive integer.');
        }
        return (int)$serviceId;
    }

    /** Returns recent, upcoming bookings without private schedule details. */
    public function notifications(Request $request): Response
    {
        if ($request->queryKeys() !== []) {
            throw new ValidationException('Request contains unsupported query fields.');
        }
        return Response::success($this->schedules->notifications());
    }

    /** Validates and creates a schedule for the authenticated admin. */
    public function create(Request $request, int $adminId): Response
    {
        $input = CreateScheduleRequest::fromArray($request->json(), $this->validator);
        $schedule = $this->schedules->create($input->schedule(), $adminId, $request->ip());
        return Response::success($schedule->toAdminArray(), 'Schedule created.', 201);
    }

    /** Validates and updates a schedule for the authenticated admin. */
    public function update(Request $request, int $adminId): Response
    {
        $input = UpdateScheduleRequest::fromArray($request->json(), $this->validator);
        $schedule = $this->schedules->update($input->id(), $input->schedule(), $adminId, $request->ip());
        return Response::success($schedule->toAdminArray(), 'Schedule updated.');
    }

    /** Deletes one schedule for the authenticated admin. */
    public function delete(Request $request, int $adminId): Response
    {
        if (array_diff($request->queryKeys(), ['id']) !== []) {
            throw new ValidationException('Request contains unsupported query fields.');
        }
        $id = $request->query('id');
        if (!is_string($id) || preg_match('/^[1-9][0-9]*$/', $id) !== 1) {
            throw new ValidationException('A valid schedule id is required.');
        }
        $this->schedules->delete((int)$id, $adminId, $request->ip());
        return Response::success(['id' => (int)$id], 'Schedule deleted.');
    }
}
