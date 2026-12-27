<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Application\Shared\Clock;
use App\Domain\Journal\EventRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/**
 * Two programs that answer each other would go on forever. Nobody can tell this from a talk by a single step,
 * but in one task it soon shows in the number of steps. Everyone is counted apart, so whoever comes to stop them can speak.
 */
final readonly class Pace
{
    private const int HOUR = 3600;

    /** @param int $perHour how much one participant may do in one task, 0 for no limit */
    public function __construct(private EventRepository $events, private Clock $clock, private int $perHour)
    {
    }

    public function assertCalm(Uuid $by, Uuid $task): void
    {
        if (0 === $this->perHour) {
            return;
        }
        $now = $this->clock->now();
        $last = $this->events->timeOfRecent($task, $by, $this->perHour);
        $wait = null === $last ? 0 : $last->getTimestamp() + self::HOUR - $now->getTimestamp();
        if ($wait > 0) {
            throw DomainError::tooMany('going_in_circles', \sprintf('You have done %d things in this task within an hour, and it looks like going in circles. Nothing was done. If you and someone else keep answering each other, stop and let another participant look.', $this->perHour), $wait);
        }
    }
}
