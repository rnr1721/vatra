<?php

declare(strict_types=1);

namespace App\Domain\Workspace;

use App\Domain\Shared\Uuid;

interface WorkspaceRepository
{
    public function add(Workspace $workspace): void;

    public function addMember(WorkspaceMember $member): void;

    public function removeMember(WorkspaceMember $member): void;

    public function find(Uuid $id): ?Workspace;

    /** Holds the workspace until the transaction ends, so its team cannot change meanwhile. */
    public function lock(Uuid $id): void;

    public function team(Uuid $id): WorkspaceTeam;

    /** @return list<Workspace> */
    public function ofActor(Uuid $actor): array;
}
