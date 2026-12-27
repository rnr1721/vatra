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
    case ManageWorkflow = 'workflow.manage';
    case ManageRules = 'rules.manage';
    case CreateTasks = 'tasks.create';
    case ChangeTasks = 'tasks.change';
    case CommentTasks = 'tasks.comment';
    case ProposeDecisions = 'decisions.propose';
    case AcceptDecisions = 'decisions.accept';

    public function description(): string
    {
        return match ($this) {
            self::ManageProject => 'Change the name, description and responsible party of the project.',
            self::ManageMembers => 'Add and remove members and give them roles.',
            self::ManageRoles => 'Create, change and delete roles.',
            self::ManageWorkflow => 'Create, change, reorder and delete task statuses and fields.',
            self::ManageRules => 'Decide which changes are denied or need approval, and who approves them.',
            self::CreateTasks => 'Create tasks.',
            self::ChangeTasks => 'Change tasks: text, status, assignee, parent and fields.',
            self::CommentTasks => 'Comment on tasks and attach files, edit and remove one\'s own.',
            self::ProposeDecisions => 'Propose decisions.',
            self::AcceptDecisions => 'Have the last word about decisions: accept or reject them.',
        };
    }
}
