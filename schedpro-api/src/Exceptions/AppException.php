<?php
declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class AppException extends RuntimeException
{
    /** Creates an exception safe to serialize as a client error. */
    public function __construct(
        string $message,
        private readonly int $httpStatus,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    /** Returns the intended HTTP response status. */
    public function httpStatus(): int
    {
        return $this->httpStatus;
    }
}
