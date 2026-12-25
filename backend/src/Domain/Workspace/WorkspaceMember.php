<?php

declare(strict_types=1);

namespace App\Domain\Workspace;

use App\Domain\Shared\Uuid;

/**
 * An actor's place in a workspace. A manager invites participants and creates projects,
 * but sees only the projects they belong to, like everyone else.
 */
class WorkspaceMember
{
    public function __construct(
        private Uuid $workspaceId,
        private Uuid $actorId,
        private bool $manager,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function workspaceId(): Uuid
    {
        return $this->workspaceId;
    }

    public function actorId(): Uuid
    {
        return $this->actorId;
    }

    public function isManager(): bool
    {
        return $this->manager;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setManager(bool $manager): void
    {
        $this->manager = $manager;
    }
}
