<?php

declare(strict_types=1);

namespace App\Application\Shared;

interface Clock
{
    /** Current time, always in UTC. */
    public function now(): \DateTimeImmutable;
}
