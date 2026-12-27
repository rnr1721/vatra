<?php

declare(strict_types=1);

namespace App\Application\Workspace;

use App\Application\Shared\Clock;
use App\Domain\Shared\Uuid;
use App\Domain\Workspace\Workspace;
use App\Domain\Workspace\WorkspaceAction;
use App\Domain\Workspace\WorkspaceEvent;
use App\Domain\Workspace\WorkspaceRepository;

/** Always called inside the transaction that makes the change and holds the workspace, like the journal of a project. */
final readonly class WorkspaceJournal
{
    public function __construct(private WorkspaceRepository $workspaces, private Clock $clock)
    {
    }

    /** @param array<string, array{from: mixed, to: mixed}> $changes */
    public function record(Workspace $workspace, Uuid $by, WorkspaceAction $action, Uuid $subject, array $changes = [], ?string $note = null): void
    {
        $now = $this->clock->now();
        $this->workspaces->addEvent(new WorkspaceEvent(Uuid::generate($now), $workspace->id(), $workspace->nextEventNumber(), $action, $by, $subject, $changes, $note, $now));
    }
}
