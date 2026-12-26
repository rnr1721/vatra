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
use App\Domain\Task\Field;
use App\Domain\Task\FieldType;
use App\Domain\Task\Task;
use App\Domain\Task\TaskRepository;

final readonly class Fields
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

    /** @return list<Field> in order */
    public function list(Uuid $by, Uuid $project): array
    {
        $this->projects->team($project)->permissionsOf($by);

        return $this->tasks->fieldSet($project)->fields();
    }

    /** @param list<string> $options */
    public function add(Uuid $by, Uuid $project, string $key, string $name, FieldType $type, ?string $description, array $options, ?int $position): Field
    {
        return $this->transaction->run(function () use ($by, $project, $key, $name, $type, $description, $options, $position): Field {
            $owner = $this->locked($by, $project);
            $field = $this->tasks->fieldSet($project)->add(Uuid::generate($this->clock->now()), $key, $name, $type, $description, $options, $position);
            $this->tasks->addField($field);
            $this->journal->record($owner, $by, Action::FieldCreated, Permission::ManageWorkflow, $field->id(), Journal::diff([], self::state($field)));

            return $field;
        });
    }

    /**
     * What is not in $change stays as it is.
     *
     * @param array{name?: string, description?: ?string, options?: list<string>, position?: int} $change
     * @param array<string, string>                                                              $replace an option that goes away => the one that tasks get instead
     */
    public function change(Uuid $by, Uuid $project, Uuid $id, array $change, array $replace): Field
    {
        return $this->transaction->run(function () use ($by, $project, $id, $change, $replace): Field {
            $owner = $this->locked($by, $project);
            $set = $this->tasks->fieldSet($project);
            $field = $set->get($id);
            $before = self::state($field);

            $field->change($change['name'] ?? $field->name(), \array_key_exists('description', $change) ? $change['description'] : $field->description());
            if (isset($change['options'])) {
                $field->setOptions($change['options']);
            }
            $gone = array_values(array_diff($before['options'], $field->options()));
            foreach (array_keys($replace) as $option) {
                if (!\in_array((string) $option, $gone, true)) {
                    throw new DomainError('invalid_options', \sprintf('"%s" stays in the list or was never there, so there is nothing to replace.', $option));
                }
            }
            foreach ($gone as $option) {
                $this->rules->ofProject($project)->assertOptionIsFree($field->key(), $option);
                $this->replaceOption($owner, $by, $field, $option, $replace[$option] ?? null);
            }
            $set->place($field, $change['position'] ?? null);

            $changes = Journal::diff($before, self::state($field));
            if ([] !== $changes) {
                $this->journal->record($owner, $by, Action::FieldChanged, Permission::ManageWorkflow, $id, $changes);
            }

            return $field;
        });
    }

    /** Values of a deleted field stay in the journal of every task that had one. */
    public function remove(Uuid $by, Uuid $project, Uuid $id, bool $withValues): void
    {
        $this->transaction->run(function () use ($by, $project, $id, $withValues): void {
            $owner = $this->locked($by, $project);
            $set = $this->tasks->fieldSet($project);
            $field = $set->get($id);
            $this->rules->ofProject($project)->assertFieldIsFree($field->key());
            $tasks = $this->tasks->withValue($field, null);
            if ([] !== $tasks && !$withValues) {
                throw DomainError::conflict('field_in_use', \sprintf('Tasks with a value in this field: %d. To delete it together with its values, send with_values=true.', \count($tasks)));
            }
            $values = $this->tasks->values(array_map(static fn (Task $t): Uuid => $t->id(), $tasks));
            foreach ($tasks as $task) {
                $this->recordValue($owner, $by, $task, $field, $values[$task->id()->value][$id->value], null);
            }
            $before = self::state($field);
            $set->remove($field);
            $this->tasks->removeField($field);
            $this->journal->record($owner, $by, Action::FieldDeleted, Permission::ManageWorkflow, $id, Journal::diff($before, []));
        });
    }

    private function replaceOption(Project $project, Uuid $by, Field $field, string $old, ?string $new): void
    {
        $tasks = $this->tasks->withValue($field, $old);
        if ([] !== $tasks && null === $new) {
            throw DomainError::conflict('option_in_use', \sprintf('Some tasks have the value "%s". Say what they get instead in "replace_options".', $old));
        }
        $new = $field->accept($new);
        if ([] !== $tasks) {
            $this->rules->ofProject($project->id())->guards()->assertOpenTo(['fields.'.$field->key() => ['from' => $old, 'to' => $new]], $this->projects->team($project->id()), $by, 'Choose another option for these tasks, or change the rule first.');
        }
        foreach ($tasks as $task) {
            $this->tasks->setValue($task->id(), $field, $new);
            $this->recordValue($project, $by, $task, $field, $old, $new);
        }
    }

    private function recordValue(Project $project, Uuid $by, Task $task, Field $field, mixed $from, mixed $to): void
    {
        $lapsed = $this->requests->fallWith($task);
        $task->markChanged($this->clock->now());
        $changes = ['fields.'.$field->key() => ['from' => $from, 'to' => $to]];
        $this->journal->record($project, $by, Action::TaskChanged, Permission::ManageWorkflow, $task->id(), $changes, $task->id(), tell: $lapsed + $this->audience->ofTask($task, $changes));
    }

    private function locked(Uuid $by, Uuid $project): Project
    {
        $this->projects->lock($project);
        $this->projects->team($project)->require($by, Permission::ManageWorkflow);

        return $this->projects->find($project) ?? throw DomainError::notFound('Project');
    }

    /** @return array{key: string, name: string, type: string, description: ?string, options: list<string>, position: int} */
    private static function state(Field $field): array
    {
        return [
            'key' => $field->key(),
            'name' => $field->name(),
            'type' => $field->type()->value,
            'description' => $field->description(),
            'options' => $field->options(),
            'position' => $field->position(),
        ];
    }
}
