<?php

declare(strict_types=1);

namespace App\Domain\Workspace;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/**
 * An actor's place in a workspace. A manager invites participants and creates projects,
 * but sees only the projects they belong to, like everyone else.
 */
class WorkspaceMember
{
    private ?\DateTimeImmutable $suspendedAt = null;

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

    public function isSuspended(): bool
    {
        return null !== $this->suspendedAt;
    }

    public function suspendedAt(): ?\DateTimeImmutable
    {
        return $this->suspendedAt;
    }

    /** Closes the workspace and all its projects for a while. The place, the roles and the tasks stay. */
    public function suspend(\DateTimeImmutable $now): void
    {
        $this->suspendedAt ??= $now;
    }

    public function resume(): void
    {
        $this->suspendedAt = null;
    }

    public static function closed(): DomainError
    {
        return DomainError::forbidden('suspended', 'A manager of the workspace has suspended you here. Your roles and tasks are kept, and nothing opens until a manager lets you back.');
    }

    public function setManager(bool $manager): void
    {
        $this->manager = $manager;
    }
}
