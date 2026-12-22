<?php
declare(strict_types=1);

namespace App\Enums;

enum ScheduleType: string
{
    case Important = 'important';
    case Meeting = 'meeting';
    case Event = 'event';
    case Holiday = 'holiday';
    case Other = 'other';
}
