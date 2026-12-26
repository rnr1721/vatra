<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Application\Inbox\Audience;
use App\Application\Journal\Journal;
use App\Application\Rule\ApprovalDetails;
use App\Application\Rule\Approvals;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Domain\Actor\ActorRepository;
use App\Domain\Journal\Action;
use App\Domain\Project\Permission;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Rule\Rule;
use App\Domain\Rule\RuleRepository;
use App\Domain\Rule\RuleSet;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Field;
use App\Domain\Task\FieldCondition;
use App\Domain\Task\FieldType;
use App\Domain\Task\Task;
use App\Domain\Task\TaskFilter;
use App\Domain\Task\TaskRepository;

final readonly class Tasks
{
    public function __construct(
        private TaskRepository $tasks,
        private ProjectRepository $projects,
        private ActorRepository $actors,
        private RuleRepository $rules,
        private VisibleTask $visibleTask,
        private TaskEditor $editor,
        private Approvals $approvals,
        private Audience $audience,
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
            $this->editor->assertAssignable($team, $assignee);
            $this->editor->assertParentFits($project, null, $parent);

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
            [$writes, $changes] = $this->editor->values($task, $values);
            foreach ($writes as [$field, $value]) {
                $this->tasks->setValue($task->id(), $field, $value);
            }
            $changes = Journal::diff([], TaskEditor::state($task, $workflow)) + $changes;
            $this->assertCreationNeedsNobody($team, $by, $changes);
            $this->journal->record($owner, $by, Action::TaskCreated, Permission::CreateTasks, $task->id(), $changes, $task->id(), tell: $this->audience->ofTask($task, array_intersect_key($changes, ['assignee_id' => true])));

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
     * @param array{title?: string, description?: ?string, status?: string, assignee?: ?string, parent?: ?string, fields?: array<string, mixed>} $change
     * @param string|null                                                                                  $note    why, for the journal
     *
     * @return TaskDetails|ApprovalDetails the changed task, or a request if a rule wants someone's word first
     */
    public function change(Uuid $by, Uuid $id, int $version, array $change, ?string $note): TaskDetails|ApprovalDetails
    {
        $project = $this->visibleTask->projectOf($id);

        return $this->transaction->run(function () use ($by, $id, $project, $version, $change, $note): TaskDetails|ApprovalDetails {
            $this->projects->lock($project);
            $team = $this->visibleTask->team($by, $id);
            $team->require($by, Permission::ChangeTasks);
            $task = $this->tasks->find($id) ?? throw DomainError::notFound('Task');
            if ($task->version() !== $version) {
                throw new VersionConflict($this->details([$task])[0]);
            }

            $edit = $this->editor->prepare($team, $task, $change);
            if ([] !== $edit->changes) {
                $rules = $this->rules->ofProject($project);
                $rules->assertNotDenied($edit->changes, $team, $by);
                if ([] !== $rules->waiting($edit->changes, $team, $by)) {
                    return $this->approvals->request($task, $by, $change, $edit->changes, $note);
                }
                $this->editor->apply($task, $edit, $by, $note);
            } elseif (null !== $note) {
                throw new DomainError('nothing_changed', 'A note explains a change, and nothing changes here. Write a comment instead.');
            }

            return $this->details([$task])[0];
        });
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

    /**
     * A new task has nothing to compare and nobody to wait for, so it cannot be born in a state that needs approval.
     *
     * @param array<string, array{from: mixed, to: mixed}> $changes
     */
    private function assertCreationNeedsNobody(ProjectTeam $team, Uuid $by, array $changes): void
    {
        $rules = new RuleSet(array_values(array_filter(
            $this->rules->ofProject($team->projectId())->rules(),
            static fn (Rule $r): bool => [] !== $r->becomes(),
        )));
        $rules->assertNotDenied($changes, $team, $by);
        foreach ($rules->waiting($changes, $team, $by) as $rule) {
            throw DomainError::forbidden('approval_needed', \sprintf('The rule "%s" asks for approval. Create the task without this value and then change it.', $rule->name()));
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
