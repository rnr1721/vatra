<?php

declare(strict_types=1);

namespace App\Application\Decision;

use App\Domain\Actor\Actor;
use App\Domain\Decision\Decision;

final readonly class DecisionDetails
{
    /** @param array{id: string, key: string, title: string}|null $task */
    public function __construct(
        public Decision $decision,
        public string $projectKey,
        public ?array $task,
        public Actor $proposedBy,
        public ?Actor $answeredBy,
    ) {
    }
}
