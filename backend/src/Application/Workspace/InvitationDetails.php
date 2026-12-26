<?php

declare(strict_types=1);

namespace App\Application\Workspace;

use App\Domain\Actor\Actor;
use App\Domain\Project\Project;
use App\Domain\Workspace\Invitation;
use App\Domain\Workspace\Workspace;

/** What someone invited may know before they come in. */
final readonly class InvitationDetails
{
    /** @param list<string> $roles names */
    public function __construct(public Invitation $invitation, public Workspace $workspace, public Actor $invitedBy, public ?Project $project, public array $roles)
    {
    }
}
