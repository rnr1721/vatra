<?php

declare(strict_types=1);

namespace App\Domain\Workspace;

use App\Domain\Shared\Uuid;

interface WorkspaceRepository
{
    public function add(Workspace $workspace): void;

    public function addMember(WorkspaceMember $member): void;

    public function removeMember(WorkspaceMember $member): void;

    public function addEvent(WorkspaceEvent $event): void;

    /**
     * @param int|null $after number of the last event already read
     *
     * @return list<WorkspaceEvent>
     */
    public function events(Uuid $workspace, ?int $after, int $limit, bool $newestFirst): array;

    public function find(Uuid $id): ?Workspace;

    /** Holds the workspace until the transaction ends, so its team and journal cannot change meanwhile. */
    public function lock(Uuid $id): void;

    public function team(Uuid $id): WorkspaceTeam;

    /** @return list<Workspace> */
    public function ofActor(Uuid $actor): array;
}
