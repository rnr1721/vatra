<?php

declare(strict_types=1);

namespace App\Domain\Project;

/** A project together with what one of its members may change there. */
final readonly class ProjectAccess
{
    public function __construct(public Project $project, public PermissionSet $permissions)
    {
    }
}
