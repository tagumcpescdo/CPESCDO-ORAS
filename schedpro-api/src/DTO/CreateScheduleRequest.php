<?php
declare(strict_types=1);

namespace App\DTO;

use App\Core\Validator;
use App\Enums\ScheduleStatus;
use App\Enums\ScheduleType;
use App\Exceptions\ValidationException;
use App\Models\Schedule;

final class CreateScheduleRequest
{
    private function __construct(private readonly Schedule $schedule)
    {
    }

    /**
     * Validates untrusted fields and creates a schedule request DTO.
     * @param array<string, mixed> $input
     */
    public static function fromArray(array $input, Validator $validator): self
    {
        $validator->rejectUnknown(
            $input,
            ['title', 'description', 'type', 'schedule_date', 'start_time', 'end_time', 'status']
        );
        foreach (['title', 'schedule_date', 'start_time', 'end_time'] as $required) {
            if (!array_key_exists($required, $input)) {
                throw new ValidationException('Required schedule fields are missing.');
            }
        }
        if (!is_string($input['title']) || !is_string($input['schedule_date'])
            || !is_string($input['start_time']) || !is_string($input['end_time'])) {
            throw new ValidationException('Schedule fields have invalid types.');
        }
        $title = trim($input['title']);
        $length = preg_match_all('/./us', $title);
        if ($title === '' || $length === false || $length > 150) {
            throw new ValidationException('Title is required and must be 150 characters or fewer.');
        }
        $description = $input['description'] ?? null;
        if ($description !== null && (!is_string($description) || strlen($description) > 10000)) {
            throw new ValidationException('Description must be text no longer than 10000 characters.');
        }
        $typeValue = $input['type'] ?? ScheduleType::Meeting->value;
        $statusValue = $input['status'] ?? ScheduleStatus::Booked->value;
        if (!is_string($typeValue)) {
            throw new ValidationException('Schedule type or status is invalid.');
        }
        $type = ScheduleType::tryFrom($typeValue);
        if ($type === null) {
            throw new ValidationException('Schedule type or status is invalid.');
        }
        if (!is_string($statusValue) || $statusValue !== ScheduleStatus::Booked->value) {
            throw new ValidationException('Schedules must be booked; open times are generated automatically.');
        }
        $start = $validator->time($input['start_time'], 'start time');
        $end = $validator->time($input['end_time'], 'end time');
        if ($start >= $end) {
            throw new ValidationException('End time must be later than start time.');
        }
        return new self(new Schedule(
            null,
            $title,
            $description === null || trim($description) === '' ? null : trim($description),
            $type,
            $validator->date($input['schedule_date'], 'schedule date'),
            $start,
            $end,
            ScheduleStatus::Booked
        ));
    }

    /** Returns the validated schedule value. */
    public function schedule(): Schedule
    {
        return $this->schedule;
    }
}
