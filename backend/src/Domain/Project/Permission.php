<?php

declare(strict_types=1);

namespace App\Domain\Project;

/**
 * What the core can check. Which role holds what is decided by the project.
 * Permissions are about changes. Reading needs none: membership itself lets an actor see the project.
 */
enum Permission: string
{
    case ManageProject = 'project.manage';
    case ManageMembers = 'members.manage';
    case ManageRoles = 'roles.manage';

    public function description(): string
    {
        return match ($this) {
            self::ManageProject => 'Change the name, description and responsible party of the project.',
            self::ManageMembers => 'Add and remove members and give them roles.',
            self::ManageRoles => 'Create, change and delete roles.',
        };
    }
}
