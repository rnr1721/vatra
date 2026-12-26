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
    case DecisionNeeded = 'decision_needed';
    case DecisionAnswered = 'decision_answered';
    /** About a task that you do or have created. */
    case DecisionMade = 'decision_made';
    case Assigned = 'assigned';
    case Unassigned = 'unassigned';
    case TaskChanged = 'task_changed';
    case Commented = 'commented';
    /** You were added to a project or your roles have changed. */
    case Membership = 'membership';
}
