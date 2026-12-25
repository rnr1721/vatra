<?php

declare(strict_types=1);

namespace App\Application\Journal;

use App\Application\Task\VisibleTask;
use App\Domain\Journal\Event;
use App\Domain\Journal\EventRepository;
use App\Domain\Project\ProjectRepository;
use App\Domain\Shared\Uuid;

final readonly class ReadJournal
{
    public function __construct(
        private EventRepository $events,
        private ProjectRepository $projects,
        private VisibleTask $visibleTask,
    ) {
    }

    /** @return list<Event> events with a number greater than $after, in order */
    public function ofProject(Uuid $by, Uuid $project, int $after, int $limit): array
    {
        $this->projects->team($project)->permissionsOf($by);

        return $this->events->ofProject($project, $after, $limit);
    }

    /** @return list<Event> everything about one task, its comments included */
    public function ofTask(Uuid $by, Uuid $task, int $after, int $limit): array
    {
        $this->visibleTask->team($by, $task);

        return $this->events->ofTask($task, $after, $limit);
    }
}
