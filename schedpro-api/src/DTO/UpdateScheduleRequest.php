<?php
declare(strict_types=1);

namespace App\DTO;

use App\Core\Validator;
use App\Exceptions\ValidationException;
use App\Models\Schedule;

final class UpdateScheduleRequest
{
    private function __construct(
        private readonly int $id,
        private readonly Schedule $schedule
    ) {
    }

    /**
     * Validates untrusted fields and creates an update request DTO.
     * @param array<string, mixed> $input
     */
    public static function fromArray(array $input, Validator $validator): self
    {
        if (!isset($input['id']) || !is_int($input['id']) || $input['id'] < 1) {
            throw new ValidationException('A valid schedule id is required.');
        }
        $data = $input;
        unset($data['id']);
        $request = CreateScheduleRequest::fromArray($data, $validator);
        $schedule = $request->schedule();
        return new self(
            $input['id'],
            new Schedule(
                $input['id'],
                $schedule->title(),
                $schedule->description(),
                $schedule->type(),
                $schedule->scheduleDate(),
                $schedule->startTime(),
                $schedule->endTime(),
                $schedule->status()
            )
        );
    }

    /** Returns the schedule ID to update. */
    public function id(): int
    {
        return $this->id;
    }

    /** Returns the validated schedule value. */
    public function schedule(): Schedule
    {
        return $this->schedule;
    }
}
