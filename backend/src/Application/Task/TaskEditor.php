<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Application\Inbox\Audience;
use App\Application\Journal\Journal;
use App\Application\Rule\OpenRequests;
use App\Application\Shared\Clock;
use App\Domain\Journal\Action;
use App\Domain\Project\Permission;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Status;
use App\Domain\Task\Task;
use App\Domain\Task\TaskRepository;
use App\Domain\Task\Workflow;

/** Prepares and makes changes of tasks. Always called with the project locked. */
final readonly class TaskEditor
{
    public function __construct(
        private TaskRepository $tasks,
        private ProjectRepository $projects,
        private OpenRequests $requests,
        private Audience $audience,
        private Journal $journal,
        private Clock $clock,
    ) {
    }

    /**
     * Checks a change without making it. What is not in $change stays as it is.
     *
     * @param array{title?: string, description?: ?string, status?: string, assignee?: ?string, parent?: ?string, fields?: array<string, mixed>} $change
     */
    public function prepare(ProjectTeam $team, Task $task, array $change): TaskEdit
    {
        $workflow = $this->tasks->workflow($task->projectId());
        $draft = clone $task;
        $draft->describe($change['title'] ?? $task->title(), \array_key_exists('description', $change) ? $change['description'] : $task->description());
        if (isset($change['status'])) {
            $draft->moveTo($workflow->get(Uuid::fromString($change['status'])));
        }
        if (\array_key_exists('assignee', $change)) {
            $assignee = null === $change['assignee'] ? null : Uuid::fromString($change['assignee']);
            if ($assignee?->value !== $task->assigneeId()?->value) {
                $this->assertAssignable($team, $assignee);
            }
            $draft->assignTo($assignee);
        }
        if (\array_key_exists('parent', $change)) {
            $parent = null === $change['parent'] ? null : Uuid::fromString($change['parent']);
            $this->assertParentFits($task->projectId(), $task->id(), $parent);
            $draft->putUnder($parent);
        }
        [$values, $valueChanges] = $this->values($task, $change['fields'] ?? []);

        return new TaskEdit($draft, $values, Journal::diff(self::state($task, $workflow), self::state($draft, $workflow)) + $valueChanges);
    }

    /** @param Uuid|null $approval the request that allowed it, if a rule asked for one */
    public function apply(Task $task, TaskEdit $edit, Uuid $by, ?string $note, ?Uuid $approval = null): void
    {
        $lapsed = $this->requests->fallWith($task);
        $task->takeFrom($edit->draft);
        $task->markChanged($this->clock->now());
        foreach ($edit->values as [$field, $value]) {
            $this->tasks->setValue($task->id(), $field, $value);
        }
        $project = $this->projects->find($task->projectId()) ?? throw DomainError::notFound('Project');
        $this->journal->record($project, $by, Action::TaskChanged, Permission::ChangeTasks, $task->id(), $edit->changes, $task->id(), $note, $approval, $lapsed + $this->audience->ofTask($task, $edit->changes));
    }

    /**
     * Checks field values. Those that are not named stay as they are.
     *
     * @param array<string, mixed> $values field key => value
     *
     * @return array{list<array{\App\Domain\Task\Field, string|int|float|list<string>|null}>, array<string, array{from: mixed, to: mixed}>} what to write and what to record
     */
    public function values(Task $task, array $values): array
    {
        if ([] === $values) {
            return [[], []];
        }
        $fields = $this->tasks->fieldSet($task->projectId());
        $current = $this->tasks->values([$task->id()])[$task->id()->value] ?? [];
        $writes = [];
        $changes = [];
        foreach ($values as $key => $value) {
            $field = $fields->byKey((string) $key);
            $change = ['from' => $current[$field->id()->value] ?? null, 'to' => $field->accept($value)];
            if ($change['from'] !== $change['to']) {
                $writes[] = [$field, $change['to']];
                $changes['fields.'.$field->key()] = $change;
            }
        }

        return [$writes, $changes];
    }

    /**
     * What the journal remembers about a task. The name of the status is kept, because the project may rename or delete it.
     *
     * @return array<string, mixed>
     */
    public static function state(Task $task, Workflow $workflow): array
    {
        return [
            'title' => $task->title(),
            'description' => $task->description(),
            'status' => self::statusState($workflow->get($task->statusId())),
            'assignee_id' => $task->assigneeId()?->value,
            'parent_id' => $task->parentId()?->value,
        ];
    }

    /** @return array{id: string, name: string, class: string} */
    public static function statusState(Status $status): array
    {
        return ['id' => $status->id()->value, 'name' => $status->name(), 'class' => $status->class()->value];
    }

    public function assertAssignable(ProjectTeam $team, ?Uuid $assignee): void
    {
        if (null === $assignee) {
            return;
        }
        $member = $team->find($assignee) ?? throw new DomainError('assignee_not_a_member', 'A task can be assigned only to a member of the project.');
        if ($member->isSuspended()) {
            throw DomainError::conflict('assignee_suspended', 'They are suspended now and would not see the task. Choose someone else.');
        }
    }

    public function assertParentFits(Uuid $project, ?Uuid $task, ?Uuid $parent): void
    {
        if (null === $parent) {
            return;
        }
        if (!$this->tasks->projectOf($parent)?->equals($project)) {
            throw new DomainError('invalid_parent', 'The parent must be a task of the same project.');
        }
        for ($next = $parent; null !== $task && null !== $next; $next = $this->tasks->parentOf($next)) {
            if ($next->equals($task)) {
                throw new DomainError('invalid_parent', 'A task cannot be under itself or under its own subtask.');
            }
        }
    }
}
