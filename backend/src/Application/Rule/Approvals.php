<?php

declare(strict_types=1);

namespace App\Application\Rule;

use App\Application\Inbox\Audience;
use App\Application\Journal\Journal;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Application\Task\TaskEditor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Inbox\InboxRepository;
use App\Domain\Inbox\Reason;
use App\Domain\Journal\Action;
use App\Domain\Project\Permission;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Rule\Approval;
use App\Domain\Rule\ApprovalFilter;
use App\Domain\Rule\ApprovalState;
use App\Domain\Rule\Rule;
use App\Domain\Rule\RuleRepository;
use App\Domain\Rule\RuleSet;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Task;
use App\Domain\Task\TaskRepository;

final readonly class Approvals
{
    private const int BATCH = 200;

    public function __construct(
        private RuleRepository $rules,
        private TaskRepository $tasks,
        private ProjectRepository $projects,
        private ActorRepository $actors,
        private TaskEditor $editor,
        private InboxRepository $inbox,
        private Audience $audience,
        private Journal $journal,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    /**
     * Runs inside the transaction that wanted to make the change. Asking again for the same returns the same request.
     *
     * @param array<string, mixed>                         $change
     * @param array<string, array{from: mixed, to: mixed}> $changes
     */
    public function request(Task $task, Uuid $by, array $change, array $changes, ?string $note): ApprovalDetails
    {
        $open = new ApprovalFilter($by, task: $task->id(), requestedBy: $by, state: ApprovalState::Pending);
        foreach ($this->rules->approvals($open, self::BATCH, null) as $earlier) {
            // Order of keys does not matter here.
            if ($earlier->changes() == $changes) {
                return $this->details([$earlier])[0];
            }
        }
        $now = $this->clock->now();
        $approval = new Approval(Uuid::generate($now), $task->projectId(), $task->id(), $task->version(), $by, $change, $changes, $note, $now);
        $this->rules->addApproval($approval);
        $team = $this->projects->team($task->projectId());
        $this->record($approval, $by, Action::ApprovalRequested, Permission::ChangeTasks, $changes, $note, $this->audience->approvers($team, $this->waiting($approval, $team)));

        return $this->details([$approval])[0];
    }

    public function get(Uuid $by, Uuid $id): ApprovalDetails
    {
        $this->team($by, $id);

        return $this->details([$this->find($id)])[0];
    }

    /**
     * @param bool $waitingForMe only those where the word of $filter->visibleTo is still needed
     *
     * @return list<ApprovalDetails>
     */
    public function matching(ApprovalFilter $filter, int $limit, ?Uuid $after, bool $waitingForMe): array
    {
        if (null !== $filter->project) {
            $this->projects->team($filter->project)->permissionsOf($filter->visibleTo);
        }
        if (!$waitingForMe) {
            return $this->details($this->rules->approvals($filter, $limit, $after));
        }

        // Whose word is needed follows from the current rules and roles, the database cannot answer this.
        $found = [];
        $teams = [];
        $rules = [];
        do {
            $batch = $this->rules->approvals($filter, self::BATCH, $after);
            foreach ($batch as $approval) {
                $after = $approval->id();
                $project = $approval->projectId();
                $team = $teams[$project->value] ??= $this->projects->team($project);
                $rules[$project->value] ??= $this->rules->ofProject($project);
                if ([] !== self::answerable($this->waiting($approval, $team, $rules[$project->value]), $team, $approval, $filter->visibleTo)) {
                    $found[] = $approval;
                }
                if (\count($found) === $limit) {
                    break 2;
                }
            }
        } while (self::BATCH === \count($batch));

        return $this->details($found);
    }

    /** When the last needed word is given, the change happens at once, exactly as it was asked for. */
    public function approve(Uuid $by, Uuid $id, ?string $note): ApprovalDetails
    {
        $project = $this->projectOf($id);

        return $this->transaction->run(function () use ($by, $id, $project, $note): ApprovalDetails {
            [$approval, $team, $task] = $this->open($by, $id, $project);
            $requester = $approval->requestedBy();
            if ($team->find($requester)?->isSuspended() ?? true || !$team->permissionsOf($requester)->has(Permission::ChangeTasks)) {
                throw DomainError::conflict('requester_may_not', 'Whoever asked for this may not change tasks here now. Reject the request, or leave it until they may again.');
            }
            $edit = $this->editor->prepare($team, $task, $approval->change());
            $this->rules->ofProject($approval->projectId())->assertNotDenied($edit->changes, $team, $requester);

            $answers = $this->mine($approval, $team, $by);
            $now = $this->clock->now();
            $approval->answer($answers, $by, true, $note, $now);
            $this->record($approval, $by, Action::ApprovalApproved, Journal::APPROVER, self::named($answers), $note, [$requester->value => Reason::ApprovalAnswered]);
            $this->inbox->settle($id, Reason::ApprovalNeeded, $by);
            if ([] === $this->waiting($approval, $team)) {
                $approval->close(ApprovalState::Approved, $now);
                $this->inbox->settle($id, Reason::ApprovalNeeded);
                $this->editor->apply($task, $edit, $requester, $approval->note(), $approval->id());
            }

            return $this->details([$approval])[0];
        });
    }

    /** One refusal is enough. The reason is required: without it nobody knows what to do next. */
    public function reject(Uuid $by, Uuid $id, string $note): ApprovalDetails
    {
        $project = $this->projectOf($id);

        return $this->transaction->run(function () use ($by, $id, $project, $note): ApprovalDetails {
            [$approval, $team] = $this->open($by, $id, $project);
            $answers = $this->mine($approval, $team, $by);
            $approval->answer($answers, $by, false, $note, $this->clock->now());
            $approval->close(ApprovalState::Rejected, $this->clock->now());
            $this->record($approval, $by, Action::ApprovalRejected, Journal::APPROVER, self::named($answers), $note, null === $team->find($approval->requestedBy()) ? [] : [$approval->requestedBy()->value => Reason::ApprovalAnswered]);
            $this->inbox->settle($id, Reason::ApprovalNeeded);

            return $this->details([$approval])[0];
        });
    }

    public function cancel(Uuid $by, Uuid $id): ApprovalDetails
    {
        $project = $this->projectOf($id);

        return $this->transaction->run(function () use ($by, $id, $project): ApprovalDetails {
            [$approval] = $this->open($by, $id, $project);
            if (!$approval->requestedBy()->equals($by)) {
                throw DomainError::forbidden('not_the_requester', 'Only whoever asked for this can cancel it.');
            }
            $approval->close(ApprovalState::Cancelled, $this->clock->now());
            $this->record($approval, $by, Action::ApprovalCancelled, null, [], null);
            $this->inbox->settle($id, Reason::ApprovalNeeded);

            return $this->details([$approval])[0];
        });
    }

    /** @return array{Approval, ProjectTeam, Task} */
    private function open(Uuid $by, Uuid $id, Uuid $project): array
    {
        $this->projects->lock($project);
        $team = $this->team($by, $id);
        $approval = $this->find($id);
        $task = $this->tasks->find($approval->taskId()) ?? throw DomainError::notFound('Task');
        $approval->assertOpen($task->version());

        return [$approval, $team, $task];
    }

    private function team(Uuid $by, Uuid $id): ProjectTeam
    {
        $team = $this->projects->team($this->projectOf($id));

        $team->permissionsOf($by, 'Approval');

        return $team;
    }

    private function projectOf(Uuid $id): Uuid
    {
        return $this->rules->projectOf($id) ?? throw DomainError::notFound('Approval');
    }

    private function find(Uuid $id): Approval
    {
        return $this->rules->findApproval($id) ?? throw DomainError::notFound('Approval');
    }

    /** @return list<Rule> */
    private function waiting(Approval $approval, ProjectTeam $team, ?RuleSet $rules = null): array
    {
        return ($rules ?? $this->rules->ofProject($approval->projectId()))->waiting($approval->changes(), $team, $approval->requestedBy(), $approval->answers());
    }

    /** @return non-empty-list<Rule> rules for which this actor may give their word now */
    private function mine(Approval $approval, ProjectTeam $team, Uuid $by): array
    {
        $waiting = $this->waiting($approval, $team);
        if ([] === $waiting) {
            throw DomainError::conflict('approval_not_needed', 'The rules have changed and nobody has to be asked any more. Whoever asked for this can simply make the change.');
        }
        $mine = self::answerable($waiting, $team, $approval, $by);
        if ([] !== $mine) {
            return $mine;
        }

        throw $approval->requestedBy()->equals($by)
            ? DomainError::forbidden('own_request', 'Someone else has to answer your own request.')
            : DomainError::forbidden('not_an_approver', 'You have none of the roles this request waits for.');
    }

    /**
     * @param list<Rule> $waiting
     *
     * @return list<Rule>
     */
    private static function answerable(array $waiting, ProjectTeam $team, Approval $approval, Uuid $by): array
    {
        if ($approval->requestedBy()->equals($by)) {
            return [];
        }

        return array_values(array_filter($waiting, static fn (Rule $r): bool => $team->hasRole($by, $r->approverRoleId())));
    }

    /**
     * @param list<Rule> $rules
     *
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private static function named(array $rules): array
    {
        return Journal::diff([], ['rules' => array_map(static fn (Rule $r): string => $r->name(), $rules)]);
    }

    /**
     * @param array<string, array{from: mixed, to: mixed}> $changes
     * @param array<string, Reason>                        $tell
     */
    private function record(Approval $approval, Uuid $by, Action $action, Permission|string|null $permission, array $changes, ?string $note, array $tell = []): void
    {
        $project = $this->projects->find($approval->projectId()) ?? throw DomainError::notFound('Project');
        $this->journal->record($project, $by, $action, $permission, $approval->id(), $changes, $approval->taskId(), $note, $approval->id(), $tell);
    }

    /**
     * @param list<Approval> $approvals
     *
     * @return list<ApprovalDetails>
     */
    private function details(array $approvals): array
    {
        $tasks = [];
        foreach ($this->tasks->findMany(array_map(static fn (Approval $a): Uuid => $a->taskId(), $approvals)) as $task) {
            $tasks[$task->id()->value] = $task;
        }
        $keys = $this->projects->keys(array_map(static fn (Approval $a): Uuid => $a->projectId(), $approvals));
        $people = [];
        foreach ($approvals as $approval) {
            $people[] = $approval->requestedBy();
            foreach ($approval->answers() as $answer) {
                $people[] = Uuid::fromString($answer['actor_id']);
            }
        }
        $actors = $this->actors->findMany($people);
        $teams = [];
        $rules = [];

        return array_map(function (Approval $a) use ($tasks, $keys, $actors, &$teams, &$rules): ApprovalDetails {
            $task = $tasks[$a->taskId()->value];
            $state = $a->state($task->version());
            $team = $teams[$a->projectId()->value] ??= $this->projects->team($a->projectId());
            $rules[$a->projectId()->value] ??= $this->rules->ofProject($a->projectId());
            $waiting = ApprovalState::Pending === $state ? $this->waiting($a, $team, $rules[$a->projectId()->value]) : [];

            return new ApprovalDetails(
                $a,
                $state,
                $keys[$a->projectId()->value].'-'.$task->number(),
                $task->title(),
                array_map(static fn (Rule $r): array => [
                    'rule_id' => $r->id()->value,
                    'rule' => $r->name(),
                    'role_id' => $r->approverRoleId()->value,
                    'role' => $team->role($r->approverRoleId())->name(),
                    'members' => $team->holders($r->approverRoleId()),
                ], $waiting),
                $actors,
            );
        }, $approvals);
    }
}
