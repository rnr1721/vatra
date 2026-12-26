<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/** Free discussion of a task. Only the author edits it, earlier texts stay in the journal. */
class Comment
{
    private string $body;
    private string $searchText;
    private ?\DateTimeImmutable $editedAt = null;

    public function __construct(
        private Uuid $id,
        private Uuid $taskId,
        private Uuid $authorId,
        string $body,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->write($body);
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function taskId(): Uuid
    {
        return $this->taskId;
    }

    public function authorId(): Uuid
    {
        return $this->authorId;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function editedAt(): ?\DateTimeImmutable
    {
        return $this->editedAt;
    }

    public function edit(Uuid $by, string $body, \DateTimeImmutable $now): void
    {
        if (!$by->equals($this->authorId)) {
            throw DomainError::forbidden('not_the_author', 'Only the author can edit a comment.');
        }
        $before = $this->body;
        $this->write($body);
        if ($before !== $this->body) {
            $this->editedAt = $now;
        }
    }

    private function write(string $body): void
    {
        $this->body = Text::required($body, 50000, 'invalid_comment', 'The comment');
        $this->searchText = Text::fold($this->body);
    }
}
