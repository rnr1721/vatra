<?php

declare(strict_types=1);

namespace App\Application\Rule;

use App\Domain\Inbox\InboxRepository;
use App\Domain\Inbox\Reason;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Rule\Approval;
use App\Domain\Rule\ApprovalState;
use App\Domain\Rule\RuleRepository;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Task;

/**
 * Requests that nobody will answer any more. Whoever asked has been told to wait for an answer in the inbox,
 * so without a word from here they would wait forever. Always called with the project locked.
 */
final readonly class OpenRequests
{
    public function __construct(private RuleRepository $rules, private ProjectRepository $projects, private InboxRepository $inbox)
    {
    }

    /**
     * The task is about to get its next version, and what was asked for the present one falls with it.
     *
     * @return array<string, Reason> whom to tell together with the change
     */
    public function fallWith(Task $task): array
    {
        return $this->close($task->projectId(), $this->rules->pendingOf($task->projectId(), $task->id()));
    }

    /**
     * Which requests wait for someone's word now. Asked before the rules change, to be compared afterwards.
     *
     * @return list<Approval>
     */
    public function waiting(ProjectTeam $team): array
    {
        $rules = $this->rules->ofProject($team->projectId());

        return array_values(array_filter(
            $this->rules->pendingOf($team->projectId()),
            static fn (Approval $a): bool => [] !== $rules->waiting($a->changes(), $team, $a->requestedBy(), $a->answers()),
        ));
    }

    /**
     * The rules have changed. Requests that no longer need anyone cannot be approved, only made again as an ordinary change.
     *
     * @param list<Approval> $before what waited until now
     *
     * @return array<string, Reason>
     */
    public function freed(ProjectTeam $team, array $before): array
    {
        $still = array_map(static fn (Approval $a): string => $a->id()->value, $this->waiting($team));

        return $this->close($team->projectId(), array_values(array_filter($before, static fn (Approval $a): bool => !\in_array($a->id()->value, $still, true))));
    }

    /**
     * @param list<Approval> $approvals
     *
     * @return array<string, Reason>
     */
    private function close(Uuid $project, array $approvals): array
    {
        $tell = [];
        foreach ($approvals as $approval) {
            // One that is being approved right now is closed already, and its requester gets the answer itself.
            if (ApprovalState::Pending === $approval->state($approval->taskVersion())) {
                $this->inbox->settle($approval->id(), Reason::ApprovalNeeded);
                $tell[$approval->requestedBy()->value] = Reason::ApprovalLapsed;
            }
        }

        return [] === $tell ? [] : array_intersect_key($tell, array_flip($this->projects->membersAmong($project, array_keys($tell))));
    }
}
