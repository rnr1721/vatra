<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Domain\Actor\Actor;
use App\Domain\Task\Status;
use App\Domain\Task\Task;

/** A task with everything needed to read it without further requests. */
final readonly class TaskDetails
{
    /** @param array<string, string|int|float|list<string>|null> $fields every field of the project by its key, null when it is not set */
    public function __construct(
        public Task $task,
        public string $projectKey,
        public Status $status,
        public ?Actor $assignee,
        public Actor $createdBy,
        public array $fields,
    ) {
    }
}
