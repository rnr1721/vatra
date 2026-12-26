<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Application\Journal\Journal;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Domain\Actor\ActorRepository;
use App\Domain\Journal\Action;
use App\Domain\Project\Permission;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Field;
use App\Domain\Task\FieldCondition;
use App\Domain\Task\FieldType;
use App\Domain\Task\Task;
use App\Domain\Task\TaskFilter;
use App\Domain\Task\TaskRepository;
use App\Domain\Task\Workflow;

final readonly class Tasks
{
    public function __construct(
        private TaskRepository $tasks,
        private ProjectRepository $projects,
        private ActorRepository $actors,
        private VisibleTask $visibleTask,
        private Journal $journal,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    /**
     * @param Uuid|null            $status null starts the task in the first status of the workflow
     * @param array<string, mixed> $values field key => value
     */
    public function create(Uuid $by, Uuid $project, string $title, ?string $description, ?Uuid $status, ?Uuid $assignee, ?Uuid $parent, array $values = []): TaskDetails
    {
        return $this->transaction->run(function () use ($by, $project, $title, $description, $status, $assignee, $parent, $values): TaskDetails {
            $this->projects->lock($project);
            $team = $this->projects->team($project);
            $team->require($by, Permission::CreateTasks);
            $workflow = $this->tasks->workflow($project);
            $this->assertAssignable($team, $assignee);
            $this->assertParentFits($project, null, $parent);

            $owner = $this->projects->find($project) ?? throw DomainError::notFound('Project');
            $now = $this->clock->now();
            $task = new Task(
                Uuid::generate($now),
                $project,
                $owner->nextTaskNumber(),
                $title,
                $description,
                (null === $status ? $workflow->initial() : $workflow->get($status))->id(),
                $assignee,
                $parent,
                $by,
                $now,
            );
            $this->tasks->add($task);
            $changes = Journal::diff([], self::state($task, $workflow)) + $this->setValues($task, $values);
            $this->journal->record($owner, $by, Action::TaskCreated, Permission::CreateTasks, $task->id(), $changes, $task->id());

            return $this->details([$task])[0];
        });
    }

    public function get(Uuid $by, Uuid $id): TaskDetails
    {
        $this->visibleTask->team($by, $id);

        return $this->details([$this->tasks->find($id) ?? throw DomainError::notFound('Task')])[0];
    }

    /**
     * @param array<string, array{is?: string, from?: string, to?: string, set?: bool}> $wanted field key => what its value must be
     *
     * @return list<TaskDetails>
     */
    public function matching(TaskFilter $filter, array $wanted = []): array
    {
        if (null !== $filter->project) {
            $this->projects->team($filter->project)->permissionsOf($filter->visibleTo);
        }

        return $this->details($this->tasks->matching($filter, $this->conditions($filter, $wanted)));
    }

    /**
     * Fields that are not in $change stay as they are.
     *
     * @param int                                                                                          $version the version the caller has read
     * @param array{title?: string, description?: ?string, status?: Uuid, assignee?: ?Uuid, parent?: ?Uuid, fields?: array<string, mixed>} $change
     * @param string|null                                                                                  $note    why, for the journal
     */
    public function change(Uuid $by, Uuid $id, int $version, array $change, ?string $note): TaskDetails
    {
        $project = $this->visibleTask->projectOf($id);

        return $this->transaction->run(function () use ($by, $id, $project, $version, $change, $note): TaskDetails {
            $this->projects->lock($project);
            $team = $this->visibleTask->team($by, $id);
            $team->require($by, Permission::ChangeTasks);
            $task = $this->tasks->find($id) ?? throw DomainError::notFound('Task');
            if ($task->version() !== $version) {
                throw new VersionConflict($this->details([$task])[0]);
            }

            $workflow = $this->tasks->workflow($project);
            $before = self::state($task, $workflow);
            $task->describe($change['title'] ?? $task->title(), \array_key_exists('description', $change) ? $change['description'] : $task->description());
            if (isset($change['status'])) {
                $task->moveTo($workflow->get($change['status']));
            }
            if (\array_key_exists('assignee', $change)) {
                $this->assertAssignable($team, $change['assignee']);
                $task->assignTo($change['assignee']);
            }
            if (\array_key_exists('parent', $change)) {
                $this->assertParentFits($project, $id, $change['parent']);
                $task->putUnder($change['parent']);
            }

            $changes = Journal::diff($before, self::state($task, $workflow)) + $this->setValues($task, $change['fields'] ?? []);
            if ([] !== $changes) {
                $task->markChanged($this->clock->now());
                $owner = $this->projects->find($project) ?? throw DomainError::notFound('Project');
                $this->journal->record($owner, $by, Action::TaskChanged, Permission::ChangeTasks, $id, $changes, $id, $note);
            } elseif (null !== $note) {
                throw new DomainError('nothing_changed', 'A note explains a change, and nothing changes here. Write a comment instead.');
            }

            return $this->details([$task])[0];
        });
    }

    /**
     * What the journal remembers about a task. The name of the status is kept, because the project may rename or delete it.
     *
     * @return array<string, mixed>
     */
    public static function state(Task $task, Workflow $workflow): array
    {
        $status = $workflow->get($task->statusId());

        return [
            'title' => $task->title(),
            'description' => $task->description(),
            'status' => ['id' => $status->id()->value, 'name' => $status->name(), 'class' => $status->class()->value],
            'assignee_id' => $task->assigneeId()?->value,
            'parent_id' => $task->parentId()?->value,
        ];
    }

    /**
     * Fields that are not named stay as they are.
     *
     * @param array<string, mixed> $values field key => value
     *
     * @return array<string, array{from: mixed, to: mixed}> what has changed, for the journal
     */
    private function setValues(Task $task, array $values): array
    {
        if ([] === $values) {
            return [];
        }
        $fields = $this->tasks->fieldSet($task->projectId());
        $current = $this->tasks->values([$task->id()])[$task->id()->value] ?? [];
        $changes = [];
        foreach ($values as $key => $value) {
            $field = $fields->byKey((string) $key);
            $change = ['from' => $current[$field->id()->value] ?? null, 'to' => $field->accept($value)];
            if ($change['from'] !== $change['to']) {
                $this->tasks->setValue($task->id(), $field, $change['to']);
                $changes['fields.'.$field->key()] = $change;
            }
        }

        return $changes;
    }

    /**
     * @param array<string, array{is?: string, from?: string, to?: string, set?: bool}> $wanted
     *
     * @return list<list<FieldCondition>> all groups must hold, in a group one condition is enough
     */
    private function conditions(TaskFilter $filter, array $wanted): array
    {
        $groups = [];
        foreach ($wanted as $key => $want) {
            $fields = null === $filter->project
                ? $this->tasks->fieldsNamed((string) $key, $filter->visibleTo)
                : [$this->tasks->fieldSet($filter->project)->byKey((string) $key)];
            if ([] === $fields) {
                throw new DomainError('unknown_field', \sprintf('None of your projects has a field "%s".', $key));
            }
            $groups[] = self::group($fields, $want);
        }

        return $groups;
    }

    /**
     * Projects may give the same key to fields of different types. A value that makes no sense for a field cannot match it,
     * and only when it makes sense nowhere it is a mistake.
     *
     * @param non-empty-list<Field>                                       $fields
     * @param array{is?: string, from?: string, to?: string, set?: bool} $want
     *
     * @return non-empty-list<FieldCondition>
     */
    private static function group(array $fields, array $want): array
    {
        $ids = array_map(static fn (Field $f): Uuid => $f->id(), $fields);
        if (false === ($want['set'] ?? true)) {
            return [new FieldCondition($ids, isSet: false)];
        }
        $group = [];
        $error = null;
        foreach ($fields as $field) {
            if ((isset($want['from']) || isset($want['to'])) && !\in_array($field->type(), [FieldType::Number, FieldType::Date], true)) {
                $error = new DomainError('invalid_parameter', \sprintf('Only numbers and dates have "from" and "to", and "%s" is neither.', $field->key()));
                continue;
            }
            try {
                $value = static fn (string $side): string|int|float|null => isset($want[$side]) ? $field->acceptText($want[$side]) : null;
                $group[] = new FieldCondition([$field->id()], $value('is'), $value('from'), $value('to'));
            } catch (DomainError $wrong) {
                $error = $wrong;
            }
        }

        return [] === $group ? throw $error : $group;
    }

    private function assertAssignable(ProjectTeam $team, ?Uuid $assignee): void
    {
        if (null !== $assignee && null === $team->find($assignee)) {
            throw new DomainError('assignee_not_a_member', 'A task can be assigned only to a member of the project.');
        }
    }

    private function assertParentFits(Uuid $project, ?Uuid $task, ?Uuid $parent): void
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

    /**
     * The number of queries does not depend on the number of tasks.
     *
     * @param list<Task> $tasks
     *
     * @return list<TaskDetails>
     */
    private function details(array $tasks): array
    {
        $projects = $this->projects->keys(array_map(static fn (Task $t): Uuid => $t->projectId(), $tasks));
        $statuses = $this->tasks->statuses(array_map(static fn (Task $t): Uuid => $t->statusId(), $tasks));
        $fields = $this->tasks->fieldsOf(array_map(static fn (Task $t): Uuid => $t->projectId(), $tasks));
        $values = $this->tasks->values(array_map(static fn (Task $t): Uuid => $t->id(), $tasks));
        $people = [];
        foreach ($tasks as $task) {
            $people[] = $task->createdBy();
            if (null !== $task->assigneeId()) {
                $people[] = $task->assigneeId();
            }
        }
        $actors = $this->actors->findMany($people);

        return array_map(static fn (Task $t): TaskDetails => new TaskDetails(
            $t,
            $projects[$t->projectId()->value],
            $statuses[$t->statusId()->value],
            null === $t->assigneeId() ? null : $actors[$t->assigneeId()->value],
            $actors[$t->createdBy()->value],
            self::shown($fields[$t->projectId()->value] ?? [], $values[$t->id()->value] ?? []),
        ), $tasks);
    }

    /**
     * @param list<Field>                                  $fields
     * @param array<string, string|int|float|list<string>> $values by field id
     *
     * @return array<string, string|int|float|list<string>|null>
     */
    private static function shown(array $fields, array $values): array
    {
        $shown = [];
        foreach ($fields as $field) {
            $shown[$field->key()] = $values[$field->id()->value] ?? null;
        }

        return $shown;
    }
}
