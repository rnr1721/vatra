<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\TaskRepository;

/** A task that is missing and a task of a foreign project give the same answer. */
final readonly class VisibleTask
{
    public function __construct(private TaskRepository $tasks, private ProjectRepository $projects)
    {
    }

    public function projectOf(Uuid $task): Uuid
    {
        return $this->tasks->projectOf($task) ?? throw DomainError::notFound('Task');
    }

    public function team(Uuid $by, Uuid $task): ProjectTeam
    {
        $team = $this->projects->team($this->projectOf($task));

        return null === $team->find($by) ? throw DomainError::notFound('Task') : $team;
    }
}
