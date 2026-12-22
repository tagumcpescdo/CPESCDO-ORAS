<?php
declare(strict_types=1);

namespace App\Exceptions;

final class ForbiddenException extends AppException
{
    /** Creates an authorization or request-verification error. */
    public function __construct(string $message = 'Request could not be verified.')
    {
        parent::__construct($message, 403);
    }
}
