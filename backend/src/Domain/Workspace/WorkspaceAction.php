<?php

declare(strict_types=1);

namespace App\Domain\Workspace;

/** What can happen in a workspace itself. Clients and modules rely on these names, so they are never renamed. */
enum WorkspaceAction: string
{
    case WorkspaceCreated = 'workspace.created';
    case WorkspaceChanged = 'workspace.changed';
    case MemberAdded = 'member.added';
    case MemberChanged = 'member.changed';
    case MemberSuspended = 'member.suspended';
    case MemberResumed = 'member.resumed';
    case MemberRemoved = 'member.removed';
    case InvitationCreated = 'invitation.created';
    case InvitationUsed = 'invitation.used';
    case InvitationRevoked = 'invitation.revoked';
}
