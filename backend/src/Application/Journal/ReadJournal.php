<?php

declare(strict_types=1);

namespace App\Application\Journal;

use App\Application\Task\VisibleTask;
use App\Domain\Journal\Event;
use App\Domain\Journal\EventRepository;
use App\Domain\Project\ProjectRepository;
use App\Domain\Shared\Uuid;
use App\Domain\Workspace\WorkspaceEvent;
use App\Domain\Workspace\WorkspaceRepository;

final readonly class ReadJournal
{
    public function __construct(
        private EventRepository $events,
        private ProjectRepository $projects,
        private WorkspaceRepository $workspaces,
        private VisibleTask $visibleTask,
    ) {
    }

    /**
     * @param list<string> $about
     *
     * @return list<Event> those that come after the number $after in the chosen order
     */
    public function ofProject(Uuid $by, Uuid $project, ?int $after, int $limit, bool $newestFirst, array $about): array
    {
        $this->projects->team($project)->permissionsOf($by);

        return $this->events->ofProject($project, $after, $limit, $newestFirst, $about);
    }

    /** @return list<WorkspaceEvent> only for managers: it tells who was invited and what for */
    public function ofWorkspace(Uuid $by, Uuid $workspace, ?int $after, int $limit, bool $newestFirst): array
    {
        $this->workspaces->team($workspace)->requireManager($by);

        return $this->workspaces->events($workspace, $after, $limit, $newestFirst);
    }

    /** @return list<Event> everything about one task, its comments included */
    public function ofTask(Uuid $by, Uuid $task, int $after, int $limit): array
    {
        $this->visibleTask->team($by, $task);

        return $this->events->ofTask($task, $after, $limit);
    }
}
