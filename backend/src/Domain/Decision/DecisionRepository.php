<?php

declare(strict_types=1);

namespace App\Domain\Decision;

use App\Domain\Shared\Uuid;

interface DecisionRepository
{
    public function add(Decision $decision): void;

    /** The project of a decision never changes, so it can be read before the lock. */
    public function projectOf(Uuid $decision): ?Uuid;

    /** Always the current state from the database. */
    public function find(Uuid $id): ?Decision;

    /** @return list<Decision> ordered by id */
    public function matching(DecisionFilter $filter, int $limit, ?Uuid $after): array;

    /**
     * Decisions that matter for a task: about itself, about what is above it and about the whole project.
     *
     * @param list<Uuid> $above
     *
     * @return list<Decision> the closest to the task first, then the newest
     */
    public function about(Uuid $task, array $above, Uuid $project, DecisionState $state, int $limit): array;
}
