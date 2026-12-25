<?php

declare(strict_types=1);

namespace App\Application\Task;

/** Someone has changed the task since the caller read it. Carries the current state, so there is no need to ask for it. */
final class VersionConflict extends \RuntimeException
{
    public function __construct(public readonly TaskDetails $current)
    {
        parent::__construct(\sprintf('The task has changed since you read it. Its version is now %d.', $current->task->version()));
    }
}
