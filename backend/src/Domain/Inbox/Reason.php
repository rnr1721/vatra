<?php

declare(strict_types=1);

namespace App\Domain\Inbox;

/** Why something concerns an actor. Clients rely on these names, so they are never renamed. */
enum Reason: string
{
    /** Someone named you on purpose. */
    case Mentioned = 'mentioned';
    case ApprovalNeeded = 'approval_needed';
    case ApprovalAnswered = 'approval_answered';
    /** Nobody will answer your request: the task or the rules have changed. Look again and repeat it if it still makes sense. */
    case ApprovalLapsed = 'approval_lapsed';
    case DecisionNeeded = 'decision_needed';
    case DecisionAnswered = 'decision_answered';
    /** About a task that you do or have created. */
    case DecisionMade = 'decision_made';
    case Assigned = 'assigned';
    case Unassigned = 'unassigned';
    case TaskChanged = 'task_changed';
    case Commented = 'commented';
    /** A file was added to a task that you do or have created. */
    case Attached = 'attached';
    /** You were added to a project or your roles have changed. */
    case Membership = 'membership';
}
