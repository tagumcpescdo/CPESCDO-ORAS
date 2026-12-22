<?php
declare(strict_types=1);

namespace App\Core;

use App\Exceptions\AppException;
use Throwable;

final class ErrorHandler
{
    /** Receives configuration for private diagnostic logging. */
    public function __construct(private readonly ?Config $config = null)
    {
    }

    /** Converts an exception into a safe JSON response and logs unexpected failures. */
    public function handle(Throwable $error): void
    {
        if ($error instanceof AppException) {
            Response::failure($error->getMessage(), $error->httpStatus())->send();
            return;
        }

        $path = $this->config?->getOr('APP_LOG_FILE', 'C:/xampp/schedpro.log');
        error_log('[CPESCDO ORAS] ' . $error . PHP_EOL, 3, $path);
        Response::failure('An unexpected error occurred.', 500)->send();
    }
}
