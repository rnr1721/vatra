<?php

declare(strict_types=1);

namespace App\Domain\Rule;

use App\Domain\Shared\Uuid;

interface RuleRepository
{
    public function add(Rule $rule): void;

    public function remove(Rule $rule): void;

    public function ofProject(Uuid $project): RuleSet;

    public function addApproval(Approval $approval): void;

    /** The project of a request never changes, so it can be read before the lock. */
    public function projectOf(Uuid $approval): ?Uuid;

    /** Always the current state from the database. */
    public function findApproval(Uuid $id): ?Approval;

    /**
     * Not answered yet and made for the present version of their task.
     *
     * @return list<Approval> ordered by id
     */
    public function pendingOf(Uuid $project, ?Uuid $task = null): array;

    /** @return list<Approval> ordered by id */
    public function approvals(ApprovalFilter $filter, int $limit, ?Uuid $after): array;
}
