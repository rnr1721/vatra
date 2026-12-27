<?php

declare(strict_types=1);

namespace App\Domain\Workspace;

use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/**
 * Who has let whom in, given power or taken it away. Like the journal of a project it only grows,
 * and its numbers go one by one without gaps.
 */
class WorkspaceEvent
{
    private ?string $note;

    /**
     * @param Uuid                                        $subjectId the member, the invitation or the workspace itself
     * @param array<string, array{from: mixed, to: mixed}> $changes
     */
    public function __construct(
        private Uuid $id,
        private Uuid $workspaceId,
        private int $number,
        private WorkspaceAction $action,
        private Uuid $actorId,
        private Uuid $subjectId,
        private array $changes,
        ?string $note,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->note = Text::optional($note, 5000, 'invalid_note', 'The note');
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function workspaceId(): Uuid
    {
        return $this->workspaceId;
    }

    public function number(): int
    {
        return $this->number;
    }

    public function action(): WorkspaceAction
    {
        return $this->action;
    }

    public function actorId(): Uuid
    {
        return $this->actorId;
    }

    public function subjectId(): Uuid
    {
        return $this->subjectId;
    }

    /** @return array<string, array{from: mixed, to: mixed}> */
    public function changes(): array
    {
        return $this->changes;
    }

    public function note(): ?string
    {
        return $this->note;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
