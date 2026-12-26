<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Application\Journal\Journal;
use App\Application\Rule\OpenRequests;
use App\Application\Shared\Clock;
use App\Domain\Inbox\InboxRepository;
use App\Domain\Journal\Action;
use App\Domain\Project\Membership;
use App\Domain\Project\Permission;
use App\Domain\Project\Project;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Shared\Uuid;
use App\Domain\Task\TaskRepository;

/** An actor leaves a project. Their unfinished tasks become free, so no work waits for someone who cannot open it. */
final readonly class Departure
{
    public function __construct(
        private ProjectRepository $projects,
        private TaskRepository $tasks,
        private OpenRequests $requests,
        private InboxRepository $inbox,
        private Journal $journal,
        private Clock $clock,
    ) {
    }

    /** Called with the project locked and after the team has agreed to let the member go. */
    public function complete(Project $project, ProjectTeam $team, Membership $member, Uuid $by, Permission|string|null $permission): void
    {
        $actor = $member->actorId();
        $workflow = $this->tasks->workflow($project->id());
        foreach ($this->tasks->unfinishedOf($project->id(), $actor) as $task) {
            $before = TaskEditor::state($task, $workflow);
            $lapsed = $this->requests->fallWith($task);
            $task->assignTo(null);
            $task->markChanged($this->clock->now());
            $changes = Journal::diff($before, TaskEditor::state($task, $workflow));
            $this->journal->record($project, $by, Action::TaskChanged, $permission, $task->id(), $changes, $task->id(), tell: $lapsed);
        }
        $this->projects->removeMember($member);
        $this->inbox->forget($actor, $project->id());
        $changes = Journal::diff(['roles' => $team->roleNames($member)], []);
        $this->journal->record($project, $by, Action::MemberRemoved, $permission, $actor, $changes);
    }
}
