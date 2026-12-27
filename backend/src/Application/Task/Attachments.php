<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Application\Inbox\Audience;
use App\Application\Journal\Journal;
use App\Application\Shared\Clock;
use App\Application\Shared\FileStorage;
use App\Application\Shared\Transaction;
use App\Domain\Journal\Action;
use App\Domain\Project\Permission;
use App\Domain\Project\ProjectRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Attachment;
use App\Domain\Task\AttachmentRepository;
use App\Domain\Task\TaskRepository;

final readonly class Attachments
{
    private const int MAX_IN_TASK = 200;

    public function __construct(
        private AttachmentRepository $attachments,
        private FileStorage $files,
        private TaskRepository $tasks,
        private ProjectRepository $projects,
        private VisibleTask $visibleTask,
        private Pace $pace,
        private Audience $audience,
        private Journal $journal,
        private Transaction $transaction,
        private Clock $clock,
        private int $maxMegabytes,
    ) {
    }

    public function maxBytes(): int
    {
        return $this->maxMegabytes * 1024 * 1024;
    }

    /** @return list<Attachment> in the order they were added */
    public function list(Uuid $by, Uuid $task): array
    {
        $this->visibleTask->team($by, $task);

        return $this->attachments->ofTask($task);
    }

    /** @param resource $content */
    public function add(Uuid $by, Uuid $task, string $name, ?string $mediaType, $content): Attachment
    {
        // Before anything is written: a stranger must not fill the disk.
        $this->visibleTask->team($by, $task)->require($by, Permission::CommentTasks);
        $name = Attachment::cleanName($name);
        $id = Uuid::generate($this->clock->now());
        [$size, $sha256] = $this->files->save($id, $content, $this->maxBytes());
        try {
            $project = $this->visibleTask->projectOf($task);

            return $this->transaction->run(function () use ($by, $task, $project, $name, $mediaType, $id, $size, $sha256): Attachment {
                $this->projects->lock($project);
                $this->visibleTask->team($by, $task)->require($by, Permission::CommentTasks);
                $this->pace->assertCalm($by, $task);
                if (\count($this->attachments->ofTask($task)) >= self::MAX_IN_TASK) {
                    throw DomainError::conflict('too_many_files', \sprintf('A task can have at most %d files.', self::MAX_IN_TASK));
                }
                $attachment = new Attachment($id, $task, $by, $name, $mediaType, $size, $sha256, $this->clock->now());
                $this->attachments->add($attachment);
                $about = $this->tasks->find($task) ?? throw DomainError::notFound('Task');
                $this->journal->record(
                    $this->projects->find($project) ?? throw DomainError::notFound('Project'),
                    $by,
                    Action::AttachmentAdded,
                    Permission::CommentTasks,
                    $id,
                    Journal::diff([], self::state($attachment)),
                    $task,
                    tell: $this->audience->ofFile($about),
                );

                return $attachment;
            });
        } catch (\Throwable $error) {
            $this->files->delete($id);

            throw $error;
        }
    }

    /**
     * @return array{Attachment, resource}
     */
    public function open(Uuid $by, Uuid $id): array
    {
        $attachment = $this->visible($by, $id);

        return [$attachment, $this->files->open($id) ?? throw DomainError::conflict('file_lost', 'Vatra knows this file but cannot find it on the server. Whoever runs the server may have it in a backup.')];
    }

    public function get(Uuid $by, Uuid $id): Attachment
    {
        return $this->visible($by, $id);
    }

    /** One's own, or any for those who manage the project. The journal keeps the name, and the content is gone for good. */
    public function remove(Uuid $by, Uuid $id): void
    {
        $project = $this->visibleTask->projectOf($this->visible($by, $id)->taskId());
        $this->transaction->run(function () use ($by, $id, $project): void {
            $this->projects->lock($project);
            $attachment = $this->visible($by, $id);
            $permission = $by->equals($attachment->addedBy()) ? Permission::CommentTasks : Permission::ManageProject;
            $this->visibleTask->team($by, $attachment->taskId())->require($by, $permission);
            $this->attachments->remove($attachment);
            $this->journal->record(
                $this->projects->find($project) ?? throw DomainError::notFound('Project'),
                $by,
                Action::AttachmentRemoved,
                $permission,
                $id,
                Journal::diff(self::state($attachment), []),
                $attachment->taskId(),
            );
        });
        // Only when it is certain that nobody refers to it.
        $this->files->delete($id);
    }

    private function visible(Uuid $by, Uuid $id): Attachment
    {
        $attachment = $this->attachments->find($id) ?? throw DomainError::notFound('Attachment');
        $this->projects->team($this->visibleTask->projectOf($attachment->taskId()))->permissionsOf($by, 'Attachment');

        return $attachment;
    }

    /** @return array<string, mixed> */
    private static function state(Attachment $attachment): array
    {
        return ['name' => $attachment->name(), 'size' => $attachment->size(), 'media_type' => $attachment->mediaType(), 'sha256' => $attachment->sha256()];
    }
}
