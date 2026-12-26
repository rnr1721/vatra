<?php

declare(strict_types=1);

namespace App\Application\Rule;

use App\Domain\Actor\Actor;
use App\Domain\Rule\Approval;
use App\Domain\Rule\ApprovalState;

/** A request with everything needed to decide about it without further requests. */
final readonly class ApprovalDetails
{
    /**
     * @param list<array{rule_id: string, rule: string, role_id: string, role: string, members: int}> $waitsFor
     * @param array<string, Actor>                                                     $actors   by id: who asked and who answered
     */
    public function __construct(
        public Approval $approval,
        public ApprovalState $state,
        public string $taskKey,
        public string $taskTitle,
        public array $waitsFor,
        public array $actors,
    ) {
    }
}
