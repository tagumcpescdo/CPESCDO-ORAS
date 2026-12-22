<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Validator;
use App\DTO\CreateScheduleRequest;
use App\Exceptions\ValidationException;
use PHPUnit\Framework\TestCase;

final class CreateScheduleRequestTest extends TestCase
{
    public function testAdminCanCreateAHolidaySchedule(): void
    {
        $request = CreateScheduleRequest::fromArray([
            'title' => 'Office closed',
            'schedule_date' => '2026-12-25',
            'start_time' => '08:00',
            'end_time' => '17:00',
            'type' => 'holiday',
        ], new Validator());

        self::assertSame('holiday', $request->schedule()->type()->value);
    }

    public function testAdminCannotCreateAnAvailableSlot(): void
    {
        $this->expectException(ValidationException::class);
        CreateScheduleRequest::fromArray([
            'title' => 'Open time',
            'schedule_date' => '2026-11-25',
            'start_time' => '09:00',
            'end_time' => '10:00',
            'status' => 'available',
        ], new Validator());
    }
}
