<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

use App\Domain\Shared\Uuid;

/**
 * An event that concerns one actor and has not been read by them yet. Once read it is gone:
 * the history is in the journal, and this is only a pointer to it.
 */
class Notice
{
    public function __construct(
        private Uuid $id,
        private Uuid $actorId,
        private Uuid $projectId,
        private Uuid $eventId,
        private Uuid $subjectId,
        private Reason $reason,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function actorId(): Uuid
    {
        return $this->actorId;
    }

    public function projectId(): Uuid
    {
        return $this->projectId;
    }

    public function eventId(): Uuid
    {
        return $this->eventId;
    }

    /** What the event is about: a task, a request, a decision. */
    public function subjectId(): Uuid
    {
        return $this->subjectId;
    }

    public function reason(): Reason
    {
        return $this->reason;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
