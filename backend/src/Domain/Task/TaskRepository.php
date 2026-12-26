<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\Uuid;

interface TaskRepository
{
    public function hasStatus(Uuid $status): bool;

    public function add(Task $task): void;

    public function addStatus(Status $status): void;

    public function removeStatus(Status $status): void;

    public function addComment(Comment $comment): void;

    /** The project of a task never changes, so it can be read before the lock. */
    public function projectOf(Uuid $task): ?Uuid;

    /** Always the current state from the database. */
    public function find(Uuid $id): ?Task;

    /**
     * @param list<Uuid> $ids
     *
     * @return list<Task>
     */
    public function findMany(array $ids): array;

    public function parentOf(Uuid $task): ?Uuid;

    /**
     * @param list<list<FieldCondition>> $conditions all groups must hold, in a group one condition is enough
     *
     * @return list<Task> ordered by id
     */
    public function matching(TaskFilter $filter, array $conditions): array;

    /** @return list<Task> */
    public function withStatus(Uuid $status): array;

    /** @return list<Task> tasks of the project that wait for this actor */
    public function unfinishedOf(Uuid $project, Uuid $assignee): array;

    public function workflow(Uuid $project): Workflow;

    /**
     * @param list<Uuid> $ids
     *
     * @return array<string, Status> by id
     */
    public function statuses(array $ids): array;

    public function addField(Field $field): void;

    /** Deletes the field together with its values. */
    public function removeField(Field $field): void;

    public function fieldSet(Uuid $project): FieldSet;

    /**
     * @param list<Uuid> $projects
     *
     * @return array<string, list<Field>> project id => fields in order
     */
    public function fieldsOf(array $projects): array;

    /** @return list<Field> fields with this key in all projects of the actor */
    public function fieldsNamed(string $key, Uuid $visibleTo): array;

    /**
     * @param list<Uuid> $tasks
     *
     * @return array<string, array<string, string|int|float|list<string>>> task id => field id => value, only what is set
     */
    public function values(array $tasks): array;

    /** @param string|int|float|list<string>|null $value null removes it */
    public function setValue(Uuid $task, Field $field, string|int|float|array|null $value): void;

    /**
     * @param string|null $value null means any value
     *
     * @return list<Task>
     */
    public function withValue(Field $field, ?string $value): array;

    /** The task of a comment never changes. */
    public function taskOf(Uuid $comment): ?Uuid;

    public function findComment(Uuid $id): ?Comment;

    /** @return list<Uuid> everyone who has written at least one comment */
    public function commentersOf(Uuid $task): array;

    /** @return list<Comment> newest first */
    public function lastComments(Uuid $task, int $limit): array;

    /** @return list<Comment> oldest first */
    public function comments(Uuid $task, int $limit, ?Uuid $after): array;
}
