<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\Uuid;

/** What to look for. Null means the condition is not set. */
final readonly class TaskFilter
{
    public function __construct(
        /** Only projects this actor belongs to. */
        public Uuid $visibleTo,
        public int $limit,
        public ?Uuid $project = null,
        public ?int $number = null,
        public ?Uuid $status = null,
        public ?StatusClass $statusClass = null,
        public ?Uuid $assignee = null,
        public bool $withoutAssignee = false,
        public ?Uuid $parent = null,
        public bool $withoutParent = false,
        public bool $newestFirst = false,
        /** @var list<string> every word must be in the title, the description or a comment, or be the key of the task */
        public array $words = [],
        /** Continue after this task, in the chosen order. */
        public ?Uuid $after = null,
    ) {
    }
}
