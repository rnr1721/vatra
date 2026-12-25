<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Application\Journal\Journal;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Domain\Journal\Action;
use App\Domain\Project\Permission;
use App\Domain\Project\ProjectRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Comment;
use App\Domain\Task\TaskRepository;

final readonly class Comments
{
    public function __construct(
        private TaskRepository $tasks,
        private ProjectRepository $projects,
        private VisibleTask $visibleTask,
        private Journal $journal,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    /** @return list<Comment> oldest first */
    public function list(Uuid $by, Uuid $task, int $limit, ?Uuid $after): array
    {
        $this->visibleTask->team($by, $task);

        return $this->tasks->comments($task, $limit, $after);
    }

    public function add(Uuid $by, Uuid $task, string $body): Comment
    {
        $project = $this->visibleTask->projectOf($task);

        return $this->transaction->run(function () use ($by, $task, $project, $body): Comment {
            $this->projects->lock($project);
            $this->visibleTask->team($by, $task)->require($by, Permission::CommentTasks);
            $now = $this->clock->now();
            $comment = new Comment(Uuid::generate($now), $task, $by, $body, $now);
            $this->tasks->addComment($comment);
            $this->record($by, $project, Action::CommentCreated, $comment, Journal::diff([], ['body' => $comment->body()]));

            return $comment;
        });
    }

    public function edit(Uuid $by, Uuid $id, string $body): Comment
    {
        $task = $this->tasks->taskOf($id) ?? throw DomainError::notFound('Comment');
        $project = $this->visibleTask->projectOf($task);

        return $this->transaction->run(function () use ($by, $id, $project, $body): Comment {
            $this->projects->lock($project);
            $team = $this->projects->team($project);
            if (null === $team->find($by)) {
                throw DomainError::notFound('Comment');
            }
            $team->require($by, Permission::CommentTasks);
            $comment = $this->tasks->findComment($id) ?? throw DomainError::notFound('Comment');
            $before = $comment->body();
            $comment->edit($by, $body, $this->clock->now());
            $changes = Journal::diff(['body' => $before], ['body' => $comment->body()]);
            if ([] !== $changes) {
                $this->record($by, $project, Action::CommentChanged, $comment, $changes);
            }

            return $comment;
        });
    }

    /** @param array<string, array{from: mixed, to: mixed}> $changes */
    private function record(Uuid $by, Uuid $project, Action $action, Comment $comment, array $changes): void
    {
        $owner = $this->projects->find($project) ?? throw DomainError::notFound('Project');
        $this->journal->record($owner, $by, $action, Permission::CommentTasks, $comment->id(), $changes, $comment->taskId());
    }
}
