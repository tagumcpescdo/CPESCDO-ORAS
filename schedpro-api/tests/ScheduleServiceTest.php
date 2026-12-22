<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Database;
use App\Core\Validator;
use App\Enums\ScheduleStatus;
use App\Enums\ScheduleType;
use App\Exceptions\ConflictException;
use App\Models\Schedule;
use App\Repositories\AuditLogRepositoryInterface;
use App\Repositories\ScheduleRepositoryInterface;
use App\Services\ScheduleService;
use PDO;
use PHPUnit\Framework\TestCase;

final class ScheduleServiceTest extends TestCase
{
    private Database $database;

    protected function setUp(): void
    {
        $this->database = new Database(new PDO('sqlite::memory:'));
    }

    public function testCreateRejectsOverlappingSchedule(): void
    {
        $schedule = $this->schedule();
        $repository = $this->createMock(ScheduleRepositoryInterface::class);
        $repository->expects(self::once())->method('lockDate')->with('2026-11-18');
        $repository->expects(self::once())->method('overlaps')->with($schedule)->willReturn(true);
        $repository->expects(self::never())->method('create');
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $service = new ScheduleService($repository, $this->database, $audit);

        $this->expectException(ConflictException::class);
        $service->create($schedule, 1, '127.0.0.1');
    }

    public function testCreateAcceptsNonOverlappingScheduleAndAuditsIt(): void
    {
        $schedule = $this->schedule();
        $created = new Schedule(
            12,
            $schedule->title(),
            $schedule->description(),
            $schedule->type(),
            $schedule->scheduleDate(),
            $schedule->startTime(),
            $schedule->endTime(),
            $schedule->status()
        );
        $repository = $this->createMock(ScheduleRepositoryInterface::class);
        $repository->expects(self::once())->method('lockDate')->with('2026-11-18');
        $repository->expects(self::once())->method('overlaps')->with($schedule)->willReturn(false);
        $repository->expects(self::once())->method('create')->with($schedule)->willReturn($created);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(1, 'schedule.create', 12, '127.0.0.1');
        $service = new ScheduleService($repository, $this->database, $audit);

        self::assertSame($created, $service->create($schedule, 1, '127.0.0.1'));
    }

    public function testListGeneratesOneFullOfficeDayForAvailableWeekdays(): void
    {
        $nextWeekday = $this->nextWeekday();
        $repository = $this->createMock(ScheduleRepositoryInterface::class);
        $repository->method('findPublicByMonth')->willReturn([]);
        $service = new ScheduleService(
            $repository,
            $this->database,
            $this->createMock(AuditLogRepositoryInterface::class)
        );

        $rows = $service->list($nextWeekday->format('Y-m'), true);
        $weekdaySlots = array_values(array_filter(
            $rows,
            static fn(array $row): bool => $row['schedule_date'] === $nextWeekday->format('Y-m-d')
        ));

        self::assertCount(1, $weekdaySlots);
        self::assertSame('08:00:00', $weekdaySlots[0]['start_time']);
        self::assertSame('17:00:00', $weekdaySlots[0]['end_time']);
        self::assertSame(['schedule_date', 'start_time', 'end_time', 'status', 'is_event'], array_keys($weekdaySlots[0]));
        self::assertFalse($weekdaySlots[0]['is_event']);
        self::assertSame([], array_values(array_filter($rows, static fn(array $row): bool =>
            $row['status'] === 'available'
            && (int)(new \DateTimeImmutable($row['schedule_date']))->format('N') >= 6
        )));
    }

    public function testPublicWeekendDayIsBlank(): void
    {
        $weekend = (new \DateTimeImmutable('next saturday', new \DateTimeZone('Asia/Manila')))->format('Y-m-d');
        $repository = $this->createMock(ScheduleRepositoryInterface::class);
        $repository->expects(self::never())->method('findPublicByDate');
        $service = new ScheduleService(
            $repository,
            $this->database,
            $this->createMock(AuditLogRepositoryInterface::class)
        );

        self::assertSame([], $service->day($weekend, true, new Validator()));
    }

    public function testPendingRequestRemainsVisibleToAdminWithoutClosingItsTime(): void
    {
        $date = $this->nextWeekday()->format('Y-m-d');
        $pending = Schedule::fromRow([
            'id' => -42,
            'title' => 'Client request',
            'description' => 'Pending details',
            'type' => 'meeting',
            'schedule_date' => $date,
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'status' => 'booked',
            'source' => 'client_booking',
            'booking_status' => 'pending',
        ]);
        $repository = $this->createMock(ScheduleRepositoryInterface::class);
        $repository->expects(self::once())->method('findByDate')->with($date)->willReturn([$pending]);
        $service = new ScheduleService(
            $repository,
            $this->database,
            $this->createMock(AuditLogRepositoryInterface::class)
        );

        $rows = $service->day($date, false, new Validator());
        $pendingRows = array_values(array_filter($rows, static fn(array $row): bool => ($row['booking_status'] ?? null) === 'pending'));
        $openOfficeDay = array_values(array_filter(
            $rows,
            static fn(array $row): bool => $row['status'] === 'available'
                && $row['start_time'] === '08:00:00' && $row['end_time'] === '17:00:00'
        ));

        self::assertCount(1, $pendingRows);
        self::assertCount(1, $openOfficeDay);
    }

    public function testPublicPendingRequestIsVisibleAndItsTimeRemainsOpen(): void
    {
        $date = $this->nextWeekday()->format('Y-m-d');
        $pending = Schedule::fromRow([
            'id' => -42,
            'title' => 'Private booking title',
            'description' => 'Private booking notes',
            'type' => 'meeting',
            'schedule_date' => $date,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'status' => 'booked',
            'source' => 'client_booking',
            'booking_status' => 'pending',
            'client_service_title' => 'Career guidance',
        ]);
        $repository = $this->createMock(ScheduleRepositoryInterface::class);
        $repository->expects(self::once())->method('findPublicByDate')->with($date, null, null)->willReturn([$pending]);
        $service = new ScheduleService(
            $repository,
            $this->database,
            $this->createMock(AuditLogRepositoryInterface::class)
        );

        $rows = $service->day($date, true, new Validator());
        $pendingRows = array_values(array_filter($rows, static fn(array $row): bool => ($row['booking_status'] ?? null) === 'pending'));
        $openRows = array_values(array_filter($rows, static fn(array $row): bool => $row['status'] === 'available'));

        self::assertCount(1, $pendingRows);
        self::assertCount(1, $openRows);
        self::assertSame('08:00:00', $openRows[0]['start_time']);
        self::assertSame('17:00:00', $openRows[0]['end_time']);
        self::assertArrayNotHasKey('client_name', $pendingRows[0]);
        self::assertArrayNotHasKey('description', $pendingRows[0]);
        self::assertArrayNotHasKey('title', $pendingRows[0]);
    }

    public function testServiceScopedAvailabilityOpensWhenOnlyAnotherServiceIsBooked(): void
    {
        $date = $this->nextWeekday()->format('Y-m-d');
        $repository = $this->createMock(ScheduleRepositoryInterface::class);
        $repository->expects(self::once())->method('findPublicByDate')->with($date, null, 1)->willReturn([]);
        $service = new ScheduleService(
            $repository,
            $this->database,
            $this->createMock(AuditLogRepositoryInterface::class)
        );

        $rows = $service->day($date, true, new Validator(), null, 1);
        $openRows = array_values(array_filter($rows, static fn(array $row): bool => $row['status'] === 'available'));

        self::assertCount(1, $openRows);
        self::assertSame('08:00:00', $openRows[0]['start_time']);
        self::assertSame('17:00:00', $openRows[0]['end_time']);
    }

    public function testServiceScopedAvailabilityClosesForAnApprovedBookingInThatService(): void
    {
        $date = $this->nextWeekday()->format('Y-m-d');
        $booking = Schedule::fromRow([
            'id' => -42,
            'title' => 'Career guidance booking',
            'description' => null,
            'type' => 'meeting',
            'schedule_date' => $date,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'status' => 'booked',
            'source' => 'client_booking',
            'booking_status' => 'approved',
            'client_service_title' => 'Career guidance',
        ]);
        $repository = $this->createMock(ScheduleRepositoryInterface::class);
        $repository->expects(self::once())->method('findPublicByDate')->with($date, null, 1)->willReturn([$booking]);
        $service = new ScheduleService(
            $repository,
            $this->database,
            $this->createMock(AuditLogRepositoryInterface::class)
        );

        $rows = $service->day($date, true, new Validator(), null, 1);

        self::assertSame('Career guidance', $rows[0]['service_title']);
        self::assertCount(0, array_filter($rows, static fn(array $row): bool => $row['status'] === 'available'));
    }

    public function testSuggestionsOnlyIncludeDatesWithoutOfficeDayConflicts(): void
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Asia/Manila'));
        $nextWeekday = $this->nextWeekday();
        $firstFreeWeekday = $this->nextWeekdayAfter($nextWeekday);
        $busy = [];
        foreach ([
            [$today->format('Y-m-d'), '08:00:00', '17:00:00'],
            [$nextWeekday->format('Y-m-d'), '08:00:00', '09:00:00'],
        ] as [$date, $start, $end]) {
            $busy[] = ['schedule_date' => $date, 'start_time' => $start, 'end_time' => $end];
        }
        $repository = $this->createMock(ScheduleRepositoryInterface::class);
        $repository->expects(self::once())->method('busyIntervals')->willReturn($busy);
        $service = new ScheduleService(
            $repository,
            $this->database,
            $this->createMock(AuditLogRepositoryInterface::class)
        );

        self::assertSame([
            ['schedule_date' => $firstFreeWeekday->format('Y-m-d'), 'free_slot_count' => 1],
        ], array_slice($service->suggestions(), 0, 1));
    }

    public function testMonthSuggestionsStayWithinTheRequestedMonth(): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Manila'));
        $monthStart = $now->modify('first day of next month')->setTime(0, 0);
        $monthEnd = $monthStart->modify('+1 month')->modify('-1 day');
        $repository = $this->createMock(ScheduleRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('busyIntervals')
            ->with($monthStart->format('Y-m-d'), $monthEnd->format('Y-m-d'))
            ->willReturn([]);
        $service = new ScheduleService(
            $repository,
            $this->database,
            $this->createMock(AuditLogRepositoryInterface::class)
        );

        $suggestions = $service->suggestions($monthStart->format('Y-m'));

        self::assertNotEmpty($suggestions);
        foreach ($suggestions as $suggestion) {
            self::assertStringStartsWith($monthStart->format('Y-m') . '-', $suggestion['schedule_date']);
            self::assertSame(1, $suggestion['free_slot_count']);
            self::assertLessThan(6, (int)(new \DateTimeImmutable($suggestion['schedule_date']))->format('N'));
        }
    }

    public function testUpdateExcludesItsOwnScheduleFromOverlapCheck(): void
    {
        $schedule = $this->schedule(6);
        $repository = $this->createMock(ScheduleRepositoryInterface::class);
        $repository->method('findDateById')->with(6)->willReturn('2026-11-18');
        $repository->expects(self::once())->method('lockDate')->with('2026-11-18');
        $repository->expects(self::once())->method('overlaps')->with($schedule, 6)->willReturn(false);
        $repository->method('update')->with(6, $schedule)->willReturn($schedule);
        $audit = $this->createMock(AuditLogRepositoryInterface::class);
        $audit->expects(self::once())->method('record')->with(1, 'schedule.update', 6, '127.0.0.1');
        $service = new ScheduleService($repository, $this->database, $audit);

        self::assertSame($schedule, $service->update(6, $schedule, 1, '127.0.0.1'));
    }

    private function schedule(?int $id = null): Schedule
    {
        return new Schedule(
            $id,
            'Consultation',
            null,
            ScheduleType::Meeting,
            '2026-11-18',
            '09:00:00',
            '10:00:00',
            ScheduleStatus::Booked
        );
    }

    private function nextWeekday(): \DateTimeImmutable
    {
        $date = new \DateTimeImmutable('tomorrow', new \DateTimeZone('Asia/Manila'));
        while ((int)$date->format('N') >= 6) {
            $date = $date->modify('+1 day');
        }
        return $date;
    }

    private function nextWeekdayAfter(\DateTimeImmutable $date): \DateTimeImmutable
    {
        $next = $date->modify('+1 day');
        while ((int)$next->format('N') >= 6) {
            $next = $next->modify('+1 day');
        }
        return $next;
    }
}
