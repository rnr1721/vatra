<?php

declare(strict_types=1);

namespace App\Application\Shared;

interface RateLimiter
{
    /**
     * Counts one more request. What is not used adds up, but never to more than one minute is worth.
     *
     * @param int $perMinute 0 means no limit
     *
     * @return int seconds to wait, 0 when the request may go on
     */
    public function take(string $who, int $perMinute): int;
}
