<?php

declare(strict_types=1);

namespace App\Domain\Journal;

use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/**
 * A record of what happened. It has no methods that change it: the journal only grows.
 *
 * Numbers inside a project go one by one without gaps, in the order the changes became visible.
 * A reader who remembers the last number can never miss an event.
 */
class Event
{
    private ?string $note;

    /**
     * @param string|null                             $permission what allowed it, null when no permission was needed
     * @param Uuid                                    $subjectId  what was changed: a task, a role, a member and so on
     * @param Uuid|null                               $taskId     set for everything that belongs to a task
     * @param array<string, array{from: mixed, to: mixed}> $changes
     */
    public function __construct(
        private Uuid $id,
        private Uuid $projectId,
        private int $number,
        private Action $action,
        private Uuid $actorId,
        private ?string $permission,
        private Uuid $subjectId,
        private ?Uuid $taskId,
        private array $changes,
        ?string $note,
        private \DateTimeImmutable $createdAt,
        private ?Uuid $approvalId = null,
    ) {
        $this->note = Text::optional($note, 5000, 'invalid_note', 'The note');
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function projectId(): Uuid
    {
        return $this->projectId;
    }

    public function number(): int
    {
        return $this->number;
    }

    public function action(): Action
    {
        return $this->action;
    }

    public function actorId(): Uuid
    {
        return $this->actorId;
    }

    public function permission(): ?string
    {
        return $this->permission;
    }

    public function subjectId(): Uuid
    {
        return $this->subjectId;
    }

    public function taskId(): ?Uuid
    {
        return $this->taskId;
    }

    /** @return array<string, array{from: mixed, to: mixed}> */
    public function changes(): array
    {
        return $this->changes;
    }

    /** The approval that allowed it, null when nobody had to be asked. */
    public function approvalId(): ?Uuid
    {
        return $this->approvalId;
    }

    /** Why it was done, in the words of the actor. */
    public function note(): ?string
    {
        return $this->note;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
