<?php

declare(strict_types=1);

namespace App\Domain\Workspace;

use App\Domain\Shared\Uuid;

interface InvitationRepository
{
    public function add(Invitation $invitation): void;

    /** Always the current state from the database. */
    public function find(Uuid $id): ?Invitation;

    public function findByCodeHash(string $hash): ?Invitation;

    /** @return list<Invitation> ordered by id */
    public function ofWorkspace(Uuid $workspace): array;
}
