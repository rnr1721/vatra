<?php

declare(strict_types=1);

namespace App\Domain\Decision;

use App\Domain\Shared\Uuid;

/** What to look for. Null means the condition is not set. */
final readonly class DecisionFilter
{
    /** @param list<Uuid>|null $projects */
    public function __construct(
        /** Only projects this actor belongs to. */
        public Uuid $visibleTo,
        public ?array $projects = null,
        public ?Uuid $task = null,
        /** Only decisions about a whole project. */
        public bool $withoutTask = false,
        public ?DecisionState $state = null,
    ) {
    }
}
