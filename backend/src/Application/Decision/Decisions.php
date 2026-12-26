<?php

declare(strict_types=1);

namespace App\Application\Decision;

use App\Application\Inbox\Audience;
use App\Application\Journal\Journal;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Domain\Actor\ActorRepository;
use App\Domain\Decision\Decision;
use App\Domain\Decision\DecisionFilter;
use App\Domain\Decision\DecisionRepository;
use App\Domain\Decision\DecisionState;
use App\Domain\Inbox\InboxRepository;
use App\Domain\Inbox\Reason;
use App\Domain\Journal\Action;
use App\Domain\Project\Permission;
use App\Domain\Project\ProjectAccess;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\TaskRepository;

/** Anyone who takes part may propose. Who has the last word is a permission, so the project gives it to the role it wants. */
final readonly class Decisions
{
    public function __construct(
        private DecisionRepository $decisions,
        private ProjectRepository $projects,
        private TaskRepository $tasks,
        private ActorRepository $actors,
        private InboxRepository $inbox,
        private Audience $audience,
        private Journal $journal,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    /**
     * @param list<Uuid> $sources
     * @param bool       $accept  for writing down what is already agreed, needs the permission to accept
     */
    public function propose(Uuid $by, Uuid $project, string $what, string $why, ?Uuid $task, array $sources, ?Uuid $replaces, bool $accept): DecisionDetails
    {
        return $this->transaction->run(function () use ($by, $project, $what, $why, $task, $sources, $replaces, $accept): DecisionDetails {
            $this->projects->lock($project);
            $team = $this->projects->team($project);
            $team->require($by, Permission::ProposeDecisions);
            if ($accept) {
                $team->require($by, Permission::AcceptDecisions);
            }
            $this->assertSameProject($project, $task, $sources);
            $this->previous($project, $replaces)?->assertInForce();

            $owner = $this->projects->find($project) ?? throw DomainError::notFound('Project');
            $now = $this->clock->now();
            $decision = new Decision(Uuid::generate($now), $project, $owner->nextDecisionNumber(), $task, $what, $why, $sources, $replaces, $by, $now);
            $this->decisions->add($decision);
            $this->record($decision, $by, Action::DecisionProposed, Permission::ProposeDecisions, Journal::diff([], [
                'what' => $decision->what(),
                'why' => $decision->why(),
                'sources' => [] === $sources ? null : array_map(strval(...), $decision->sources()),
                'replaces' => $replaces?->value,
            ]), tell: $accept ? [] : $this->audience->deciders($team));
            if ($accept) {
                $this->put($decision, $by, null);
            }

            return $this->details([$decision])[0];
        });
    }

    public function get(Uuid $by, Uuid $id): DecisionDetails
    {
        $this->visibleTeam($by, $this->projectOf($id));

        return $this->details([$this->find($id)])[0];
    }

    /**
     * @param bool $waitingForMe only proposed ones, in projects where $filter->visibleTo has the last word
     *
     * @return list<DecisionDetails>
     */
    public function matching(DecisionFilter $filter, int $limit, ?Uuid $after, bool $waitingForMe): array
    {
        foreach ($filter->projects ?? [] as $project) {
            $this->projects->team($project)->permissionsOf($filter->visibleTo);
        }
        if ($waitingForMe) {
            $mine = array_filter(
                $this->projects->ofActor($filter->visibleTo),
                static fn (ProjectAccess $a): bool => $a->permissions->has(Permission::AcceptDecisions),
            );
            $ids = array_values(array_map(static fn (ProjectAccess $a): Uuid => $a->project->id(), $mine));
            if (null !== $filter->projects) {
                $ids = array_values(array_uintersect($ids, $filter->projects, static fn (Uuid $a, Uuid $b): int => $a->value <=> $b->value));
            }
            $filter = new DecisionFilter($filter->visibleTo, $ids, $filter->task, $filter->withoutTask, DecisionState::Proposed);
        }

        return $this->details($this->decisions->matching($filter, $limit, $after));
    }

    /**
     * For someone who already sees the task.
     *
     * @param list<Uuid> $above
     *
     * @return list<DecisionDetails> the closest to the task first, then the newest
     */
    public function about(Uuid $task, array $above, Uuid $project, DecisionState $state, int $limit): array
    {
        return $this->details($this->decisions->about($task, $above, $project, $state, $limit));
    }

    public function accept(Uuid $by, Uuid $id, ?string $note): DecisionDetails
    {
        return $this->answer($by, $id, Permission::AcceptDecisions, fn (Decision $d) => $this->put($d, $by, $note));
    }

    public function reject(Uuid $by, Uuid $id, string $note): DecisionDetails
    {
        return $this->answer($by, $id, Permission::AcceptDecisions, function (Decision $d) use ($by, $note): void {
            $d->reject($by, $note, $this->clock->now());
            $this->record($d, $by, Action::DecisionRejected, Permission::AcceptDecisions, [], $note, $this->tell($d, false));
        });
    }

    public function withdraw(Uuid $by, Uuid $id): DecisionDetails
    {
        return $this->answer($by, $id, null, function (Decision $d) use ($by): void {
            $d->withdraw($by, $this->clock->now());
            $this->record($d, $by, Action::DecisionWithdrawn, null);
        });
    }

    /** @param callable(Decision): void $answer */
    private function answer(Uuid $by, Uuid $id, ?Permission $permission, callable $answer): DecisionDetails
    {
        $project = $this->projectOf($id);

        return $this->transaction->run(function () use ($by, $id, $permission, $answer, $project): DecisionDetails {
            $this->projects->lock($project);
            $team = $this->visibleTeam($by, $project);
            if (null !== $permission) {
                $team->require($by, $permission);
            }
            $decision = $this->find($id);
            $answer($decision);
            $this->inbox->settle($id, Reason::DecisionNeeded);

            return $this->details([$decision])[0];
        });
    }

    /** Puts a decision in force, and the one it replaces out of force. */
    private function put(Decision $decision, Uuid $by, ?string $note): void
    {
        $previous = $this->previous($decision->projectId(), $decision->replaces());
        $decision->accept($by, $note, $previous, $this->clock->now());
        $this->record($decision, $by, Action::DecisionAccepted, Permission::AcceptDecisions, [], $note, $this->tell($decision, true));
        if (null !== $previous) {
            $this->record($previous, $by, Action::DecisionReplaced, Permission::AcceptDecisions, Journal::diff([], ['replaced_by' => $decision->id()->value]));
        }
    }

    private function previous(Uuid $project, ?Uuid $id): ?Decision
    {
        if (null === $id) {
            return null;
        }
        $previous = $this->decisions->find($id);

        return $previous?->projectId()->equals($project) ? $previous : throw new DomainError('invalid_replaces', 'A decision can replace only a decision of the same project.');
    }

    /** @param list<Uuid> $sources */
    private function assertSameProject(Uuid $project, ?Uuid $task, array $sources): void
    {
        if (null !== $task && !$this->tasks->projectOf($task)?->equals($project)) {
            throw new DomainError('invalid_task', 'A decision can be about a task of the same project only.');
        }
        foreach ($sources as $comment) {
            $of = $this->tasks->taskOf($comment);
            if (null === $of || !$this->tasks->projectOf($of)?->equals($project)) {
                throw new DomainError('invalid_source', 'A source must be a comment in the same project.');
            }
        }
    }

    private function projectOf(Uuid $id): Uuid
    {
        return $this->decisions->projectOf($id) ?? throw DomainError::notFound('Decision');
    }

    private function visibleTeam(Uuid $by, Uuid $project): ProjectTeam
    {
        $team = $this->projects->team($project);

        return null === $team->find($by) ? throw DomainError::notFound('Decision') : $team;
    }

    private function find(Uuid $id): Decision
    {
        return $this->decisions->find($id) ?? throw DomainError::notFound('Decision');
    }

    /** @return array<string, Reason> */
    private function tell(Decision $decision, bool $isAccepted): array
    {
        $task = null === $decision->taskId() ? null : $this->tasks->findMany([$decision->taskId()])[0];

        return $this->audience->ofDecision($decision->projectId(), $decision->proposedBy(), $task, $isAccepted);
    }

    /**
     * @param array<string, array{from: mixed, to: mixed}> $changes
     * @param array<string, Reason>                        $tell
     */
    private function record(Decision $decision, Uuid $by, Action $action, ?Permission $permission, array $changes = [], ?string $note = null, array $tell = []): void
    {
        $project = $this->projects->find($decision->projectId()) ?? throw DomainError::notFound('Project');
        $this->journal->record($project, $by, $action, $permission, $decision->id(), $changes, $decision->taskId(), $note, tell: $tell);
    }

    /**
     * @param list<Decision> $decisions
     *
     * @return list<DecisionDetails>
     */
    private function details(array $decisions): array
    {
        $keys = $this->projects->keys(array_map(static fn (Decision $d): Uuid => $d->projectId(), $decisions));
        $tasks = [];
        foreach ($this->tasks->findMany(array_values(array_filter(array_map(static fn (Decision $d): ?Uuid => $d->taskId(), $decisions)))) as $task) {
            $id = $task->id()->value;
            $tasks[$id] = ['id' => $id, 'key' => $keys[$task->projectId()->value].'-'.$task->number(), 'title' => $task->title()];
        }
        $people = [];
        foreach ($decisions as $decision) {
            array_push($people, $decision->proposedBy(), ...array_filter([$decision->answeredBy()]));
        }
        $actors = $this->actors->findMany($people);

        return array_map(static fn (Decision $d): DecisionDetails => new DecisionDetails(
            $d,
            $keys[$d->projectId()->value],
            null === $d->taskId() ? null : $tasks[$d->taskId()->value],
            $actors[$d->proposedBy()->value],
            null === $d->answeredBy() ? null : $actors[$d->answeredBy()->value],
        ), $decisions);
    }
}
