<?php
declare(strict_types=1);

namespace App\Exceptions;

final class ValidationException extends AppException
{
    /** Creates a safe validation error. */
    public function __construct(string $message = 'Invalid request.')
    {
        parent::__construct($message, 422);
    }
}
