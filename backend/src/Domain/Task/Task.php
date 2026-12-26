<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/**
 * A piece of work. Never deleted: history refers to it.
 *
 * The version grows with every change. Whoever changes a task names the version they have read.
 */
class Task
{
    private string $title;
    private ?string $description;
    private string $searchText;
    private int $version = 1;
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        private Uuid $id,
        private Uuid $projectId,
        private int $number,
        string $title,
        ?string $description,
        private Uuid $statusId,
        private ?Uuid $assigneeId,
        private ?Uuid $parentId,
        private Uuid $createdBy,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->describe($title, $description);
        $this->updatedAt = $createdAt;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function projectId(): Uuid
    {
        return $this->projectId;
    }

    /** Unique inside the project and never reused. Together with the project key it reads like WEB-12. */
    public function number(): int
    {
        return $this->number;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function statusId(): Uuid
    {
        return $this->statusId;
    }

    public function assigneeId(): ?Uuid
    {
        return $this->assigneeId;
    }

    public function parentId(): ?Uuid
    {
        return $this->parentId;
    }

    public function createdBy(): Uuid
    {
        return $this->createdBy;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function describe(string $title, ?string $description): void
    {
        $this->title = Text::required($title, 255, 'invalid_task_title', 'The title');
        $this->description = Text::optional($description, 100000, 'invalid_task_description', 'The description');
        $this->searchText = Text::fold($this->title, $this->description ?? '');
    }

    public function moveTo(Status $status): void
    {
        $this->statusId = $status->id();
    }

    public function assignTo(?Uuid $actor): void
    {
        $this->assigneeId = $actor;
    }

    public function putUnder(?Uuid $parent): void
    {
        $this->parentId = $parent;
    }

    /** Becomes like a prepared copy of itself. */
    public function takeFrom(self $draft): void
    {
        $this->describe($draft->title, $draft->description);
        $this->statusId = $draft->statusId;
        $this->assigneeId = $draft->assigneeId;
        $this->parentId = $draft->parentId;
    }

    public function markChanged(\DateTimeImmutable $now): void
    {
        ++$this->version;
        $this->updatedAt = $now;
    }
}
