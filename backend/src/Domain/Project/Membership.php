<?php

declare(strict_types=1);

namespace App\Domain\Project;

use App\Domain\Shared\Uuid;

/** An actor in a project with one or more roles. Permissions work only inside this project. */
class Membership
{
    /** @var list<string> */
    private array $roleIds = [];
    private bool $suspended = false;

    /** @param list<Uuid> $roleIds */
    public function __construct(
        private Uuid $projectId,
        private Uuid $actorId,
        array $roleIds,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->setRoles($roleIds);
    }

    public function projectId(): Uuid
    {
        return $this->projectId;
    }

    public function actorId(): Uuid
    {
        return $this->actorId;
    }

    /** @return list<Uuid> */
    public function roleIds(): array
    {
        return array_map(Uuid::fromString(...), $this->roleIds);
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function hasRole(Uuid $role): bool
    {
        return \in_array($role->value, $this->roleIds, true);
    }

    /** Follows the place in the workspace: whoever is suspended there cannot do or see anything here either. */
    public function isSuspended(): bool
    {
        return $this->suspended;
    }

    public function setSuspended(bool $suspended): void
    {
        $this->suspended = $suspended;
    }

    /** @param list<Uuid> $roleIds */
    public function setRoles(array $roleIds): void
    {
        $this->roleIds = array_values(array_unique(array_map(strval(...), $roleIds)));
    }
}
