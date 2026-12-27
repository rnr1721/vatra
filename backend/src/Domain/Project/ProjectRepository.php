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

    /**
     * @param list<Uuid> $ids
     *
     * @return array<string, string> project id => key
     */
    public function keys(array $ids): array;

    /**
     * @param list<string> $actors ids
     *
     * @return list<string> those of them who are members
     */
    public function membersAmong(Uuid $project, array $actors): array;

    public function keyExists(Uuid $workspace, string $key): bool;

    /**
     * Holds the project until the transaction ends. Every change inside a project starts with it,
     * so its team, tasks and journal cannot change meanwhile, and everything read afterwards is current.
     */
    public function lock(Uuid $id): void;

    public function team(Uuid $id): ProjectTeam;

    /**
     * Projects open to the actor, in one workspace or in all of them.
     *
     * @return list<ProjectAccess> ordered by id
     */
    public function ofActor(Uuid $actor, ?Uuid $workspace = null): array;

    /**
     * Where the actor has a place, even if they are suspended.
     *
     * @return list<Project> ordered by id
     */
    public function withMember(Uuid $actor, Uuid $workspace): array;
}
