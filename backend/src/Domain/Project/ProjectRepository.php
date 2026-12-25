<?php

declare(strict_types=1);

namespace App\Domain\Project;

use App\Domain\Shared\Uuid;

interface ProjectRepository
{
    public function add(Project $project): void;

    public function addRole(Role $role): void;

    public function removeRole(Role $role): void;

    public function addMember(Membership $member): void;

    public function removeMember(Membership $member): void;

    public function find(Uuid $id): ?Project;

    public function keyExists(Uuid $workspace, string $key): bool;

    /** Holds the project until the transaction ends, so its team cannot change meanwhile. */
    public function lock(Uuid $id): void;

    public function team(Uuid $id): ProjectTeam;

    /**
     * Projects the actor belongs to, in one workspace or in all of them.
     *
     * @return list<ProjectAccess> ordered by id
     */
    public function ofActor(Uuid $actor, ?Uuid $workspace = null): array;
}
