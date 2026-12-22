<?php
declare(strict_types=1);

namespace App\Exceptions;

final class ConflictException extends AppException
{
    /** Creates a conflict response. */
    public function __construct(string $message = 'The request conflicts with existing data.')
    {
        parent::__construct($message, 409);
    }
}
