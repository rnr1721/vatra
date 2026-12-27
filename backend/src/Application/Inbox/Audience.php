<?php

declare(strict_types=1);

namespace App\Application\Inbox;

use App\Domain\Inbox\Reason;
use App\Domain\Project\Permission;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Rule\Rule;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Task;
use App\Domain\Task\TaskRepository;

/**
 * Whom an event concerns and why. One place for these rules, so that everyone can understand why they were told.
 * Only the strongest reason is kept. Whoever did it is left out by the journal.
 */
final readonly class Audience
{
    public function __construct(private ProjectRepository $projects, private TaskRepository $tasks)
    {
    }

    /**
     * The one who does the task hears of every change, the one who created it hears of its status.
     *
     * @param array<string, array{from: mixed, to: mixed}> $changes
     *
     * @return array<string, Reason> actor id => reason
     */
    public function ofTask(Task $task, array $changes): array
    {
        $tell = [];
        if (isset($changes['assignee_id']['to'])) {
            $tell[$changes['assignee_id']['to']] = Reason::Assigned;
        }
        if (isset($changes['assignee_id']['from'])) {
            $tell[$changes['assignee_id']['from']] = Reason::Unassigned;
        }
        if (null !== $task->assigneeId()) {
            $tell[$task->assigneeId()->value] ??= Reason::TaskChanged;
        }
        if (isset($changes['status'])) {
            $tell[$task->createdBy()->value] ??= Reason::TaskChanged;
        }

        return $this->members($task->projectId(), $tell);
    }

    /**
     * @param list<Uuid> $mentioned
     *
     * @return array<string, Reason>
     */
    public function ofComment(Task $task, array $mentioned): array
    {
        $tell = array_fill_keys(array_map(strval(...), $mentioned), Reason::Mentioned);
        foreach (array_filter([$task->assigneeId(), $task->createdBy(), ...$this->tasks->commentersOf($task->id())]) as $actor) {
            $tell[$actor->value] ??= Reason::Commented;
        }

        return $this->members($task->projectId(), $tell);
    }

    /** @return array<string, Reason> */
    public function ofFile(Task $task): array
    {
        return $this->members($task->projectId(), array_fill_keys(array_map(strval(...), array_filter([$task->assigneeId(), $task->createdBy()])), Reason::Attached));
    }

    /**
     * @param list<Rule> $waiting
     *
     * @return array<string, Reason>
     */
    public function approvers(ProjectTeam $team, array $waiting): array
    {
        $tell = [];
        foreach ($team->members() as $member) {
            foreach ($waiting as $rule) {
                if ($team->hasRole($member->actorId(), $rule->approverRoleId())) {
                    $tell[$member->actorId()->value] = Reason::ApprovalNeeded;
                }
            }
        }

        return $tell;
    }

    /** @return array<string, Reason> those who have the last word about decisions */
    public function deciders(ProjectTeam $team): array
    {
        $tell = [];
        foreach ($team->members() as $member) {
            if (!$member->isSuspended() && $team->permissionsOf($member->actorId())->has(Permission::AcceptDecisions)) {
                $tell[$member->actorId()->value] = Reason::DecisionNeeded;
            }
        }

        return $tell;
    }

    /** @return array<string, Reason> */
    public function ofDecision(Uuid $project, Uuid $proposedBy, ?Task $task, bool $isAccepted): array
    {
        $tell = [$proposedBy->value => Reason::DecisionAnswered];
        foreach ($isAccepted && null !== $task ? array_filter([$task->assigneeId(), $task->createdBy()]) : [] as $actor) {
            $tell[$actor->value] ??= Reason::DecisionMade;
        }

        return $this->members($project, $tell);
    }

    /**
     * Whoever has left the project must not hear of it.
     *
     * @param array<string, Reason> $tell
     *
     * @return array<string, Reason>
     */
    private function members(Uuid $project, array $tell): array
    {
        return [] === $tell ? [] : array_intersect_key($tell, array_flip($this->projects->membersAmong($project, array_keys($tell))));
    }
}
