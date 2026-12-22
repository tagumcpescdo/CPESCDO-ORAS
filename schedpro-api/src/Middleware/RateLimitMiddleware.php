<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Exceptions\AppException;
use App\Repositories\RateLimitRepository;

final class RateLimitMiddleware
{
    /** Receives the persistence layer for per-IP request counters. */
    public function __construct(private readonly RateLimitRepository $limits)
    {
    }

    /** Enforces a fixed-window IP request limit. */
    public function enforce(string $bucket, string $ip, int $limit = 60, int $windowSeconds = 60): void
    {
        if (!$this->limits->hit($bucket, $ip, $limit, $windowSeconds)) {
            throw new AppException('Too many requests. Please try again later.', 429);
        }
    }
}
