<?php
declare(strict_types=1);

namespace App\Exceptions;

final class NotFoundException extends AppException
{
    /** Creates a not-found response. */
    public function __construct(string $message = 'Resource not found.')
    {
        parent::__construct($message, 404);
    }
}
