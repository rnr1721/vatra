<?php

declare(strict_types=1);

namespace App\Domain\Journal;

/** What can happen in a project. Clients and modules rely on these names, so they are never renamed. */
enum Action: string
{
    case ProjectCreated = 'project.created';
    case ProjectChanged = 'project.changed';
    case RoleCreated = 'role.created';
    case RoleChanged = 'role.changed';
    case RoleDeleted = 'role.deleted';
    case MemberAdded = 'member.added';
    case MemberChanged = 'member.changed';
    case MemberSuspended = 'member.suspended';
    case MemberResumed = 'member.resumed';
    case MemberRemoved = 'member.removed';
    case StatusCreated = 'status.created';
    case StatusChanged = 'status.changed';
    case StatusDeleted = 'status.deleted';
    case FieldCreated = 'field.created';
    case FieldChanged = 'field.changed';
    case FieldDeleted = 'field.deleted';
    case RuleCreated = 'rule.created';
    case RuleChanged = 'rule.changed';
    case RuleDeleted = 'rule.deleted';
    case ApprovalRequested = 'approval.requested';
    case ApprovalApproved = 'approval.approved';
    case ApprovalRejected = 'approval.rejected';
    case ApprovalCancelled = 'approval.cancelled';
    case DecisionProposed = 'decision.proposed';
    case DecisionAccepted = 'decision.accepted';
    case DecisionRejected = 'decision.rejected';
    case DecisionWithdrawn = 'decision.withdrawn';
    case DecisionReplaced = 'decision.replaced';
    case TaskCreated = 'task.created';
    case TaskChanged = 'task.changed';
    case CommentCreated = 'comment.created';
    case CommentChanged = 'comment.changed';
    case AttachmentAdded = 'attachment.added';
    case AttachmentRemoved = 'attachment.removed';
}
