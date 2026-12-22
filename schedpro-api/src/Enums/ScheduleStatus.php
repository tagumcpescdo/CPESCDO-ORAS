<?php
declare(strict_types=1);

namespace App\Enums;

enum ScheduleStatus: string
{
    case Booked = 'booked';
    case Available = 'available';
}
