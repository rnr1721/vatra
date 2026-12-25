<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\Uuid;

interface TaskRepository
{
    public function add(Task $task): void;

    public function addStatus(Status $status): void;

    public function removeStatus(Status $status): void;

    public function addComment(Comment $comment): void;

    /** The project of a task never changes, so it can be read before the lock. */
    public function projectOf(Uuid $task): ?Uuid;

    /** Always the current state from the database. */
    public function find(Uuid $id): ?Task;

    public function parentOf(Uuid $task): ?Uuid;

    /** @return list<Task> ordered by id */
    public function matching(TaskFilter $filter): array;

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

    /** The task of a comment never changes. */
    public function taskOf(Uuid $comment): ?Uuid;

    public function findComment(Uuid $id): ?Comment;

    /** @return list<Comment> oldest first */
    public function comments(Uuid $task, int $limit, ?Uuid $after): array;
}
