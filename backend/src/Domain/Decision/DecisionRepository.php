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
     * What one has to know about a task: decisions in force and proposed ones about these tasks and about the whole project.
     *
     * @param list<Uuid> $tasks
     *
     * @return list<Decision> those in force first, newest first
     */
    public function about(Uuid $project, array $tasks, int $limit): array;
}
