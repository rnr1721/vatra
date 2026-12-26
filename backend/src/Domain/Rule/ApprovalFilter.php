<?php

declare(strict_types=1);

namespace App\Domain\Rule;

use App\Domain\Shared\Uuid;

/** What to look for. Null means the condition is not set. */
final readonly class ApprovalFilter
{
    public function __construct(
        /** Only projects this actor belongs to. */
        public Uuid $visibleTo,
        public ?Uuid $project = null,
        public ?Uuid $task = null,
        public ?Uuid $requestedBy = null,
        public ?ApprovalState $state = null,
    ) {
    }
}
