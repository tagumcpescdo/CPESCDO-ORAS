<?php
declare(strict_types=1);

namespace App\Enums;

enum RecipientType: string
{
    case Admin = 'admin';
    case Client = 'client';
}
