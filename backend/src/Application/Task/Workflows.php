<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Application\Inbox\Audience;
use App\Application\Journal\Journal;
use App\Application\Rule\OpenRequests;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Domain\Journal\Action;
use App\Domain\Project\Permission;
use App\Domain\Project\Project;
use App\Domain\Project\ProjectRepository;
use App\Domain\Rule\RuleRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Status;
use App\Domain\Task\StatusClass;
use App\Domain\Task\TaskRepository;

final readonly class Workflows
{
    public function __construct(
        private TaskRepository $tasks,
        private ProjectRepository $projects,
        private RuleRepository $rules,
        private OpenRequests $requests,
        private Audience $audience,
        private Journal $journal,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    /** @return list<Status> in the order of the workflow */
    public function statuses(Uuid $by, Uuid $project): array
    {
        $this->projects->team($project)->permissionsOf($by);

        return $this->tasks->workflow($project)->statuses();
    }

    public function add(Uuid $by, Uuid $project, string $name, StatusClass $class, ?int $position): Status
    {
        return $this->transaction->run(function () use ($by, $project, $name, $class, $position): Status {
            $owner = $this->locked($by, $project);
            $status = $this->tasks->workflow($project)->add(Uuid::generate($this->clock->now()), $name, $class, $position);
            $this->tasks->addStatus($status);
            $this->journal->record($owner, $by, Action::StatusCreated, Permission::ManageWorkflow, $status->id(), Journal::diff([], self::state($status)));

            return $status;
        });
    }

    /** Null keeps the current value. */
    public function change(Uuid $by, Uuid $project, Uuid $id, ?string $name, ?StatusClass $class, ?int $position): Status
    {
        return $this->transaction->run(function () use ($by, $project, $id, $name, $class, $position): Status {
            $owner = $this->locked($by, $project);
            $workflow = $this->tasks->workflow($project);
            $before = self::state($workflow->get($id));
            $from = TaskEditor::statusState($workflow->get($id));
            $status = $workflow->change($id, $name, $class, $position);
            if ($from['class'] !== $status->class()->value && $this->tasks->hasStatus($id)) {
                $this->assertNoBackDoor($by, $project, $from, $status);
            }
            $changes = Journal::diff($before, self::state($status));
            if ([] !== $changes) {
                $this->journal->record($owner, $by, Action::StatusChanged, Permission::ManageWorkflow, $id, $changes);
            }

            return $status;
        });
    }

    /** Tasks in the deleted status move to the replacement. History keeps the old name. */
    public function remove(Uuid $by, Uuid $project, Uuid $id, ?Uuid $replacement): void
    {
        $this->transaction->run(function () use ($by, $project, $id, $replacement): void {
            $owner = $this->locked($by, $project);
            $workflow = $this->tasks->workflow($project);
            $removed = $workflow->get($id);
            $this->rules->ofProject($project)->assertStatusIsFree($id);
            $tasks = $this->tasks->withStatus($id);
            $states = array_map(static fn ($task): array => TaskEditor::state($task, $workflow), $tasks);
            $workflow->remove($id);

            if ([] !== $tasks && null === $replacement) {
                throw DomainError::conflict('status_in_use', 'Some tasks have this status. Name another one for them in "replace_with".');
            }
            $target = null === $replacement ? null : $workflow->get($replacement);
            if ([] !== $tasks) {
                $this->assertNoBackDoor($by, $project, TaskEditor::statusState($removed), $target);
            }
            foreach ($tasks as $i => $task) {
                $lapsed = $this->requests->fallWith($task);
                $task->moveTo($target);
                $task->markChanged($this->clock->now());
                $changes = Journal::diff($states[$i], TaskEditor::state($task, $workflow));
                $this->journal->record($owner, $by, Action::TaskChanged, Permission::ManageWorkflow, $task->id(), $changes, $task->id(), tell: $lapsed + $this->audience->ofTask($task, $changes));
            }
            $this->tasks->removeStatus($removed);
            $this->journal->record($owner, $by, Action::StatusDeleted, Permission::ManageWorkflow, $id, Journal::diff(self::state($removed), []));
        });
    }

    /**
     * Tasks must not get past a rule together where they could not get past it one by one.
     *
     * @param array{id: string, name: string, class: string} $from
     */
    private function assertNoBackDoor(Uuid $by, Uuid $project, array $from, Status $to): void
    {
        $this->rules->ofProject($project)->guards()->assertOpenTo(
            ['status' => ['from' => $from, 'to' => TaskEditor::statusState($to)]],
            $this->projects->team($project),
            $by,
            'Move the tasks of this status somewhere else first, or change the rule.',
        );
    }

    private function locked(Uuid $by, Uuid $project): Project
    {
        $this->projects->lock($project);
        $this->projects->team($project)->require($by, Permission::ManageWorkflow);

        return $this->projects->find($project) ?? throw DomainError::notFound('Project');
    }

    /** @return array<string, mixed> */
    private static function state(Status $status): array
    {
        return ['name' => $status->name(), 'class' => $status->class()->value, 'position' => $status->position()];
    }
}
