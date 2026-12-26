<?php

declare(strict_types=1);

namespace App\Domain\Rule;

enum ApprovalState: string
{
    case Pending = 'pending';
    /** Approved and done: the change is already in the task. */
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    /** Nobody answered before the task changed. Never stored: it follows from the version of the task. */
    case Outdated = 'outdated';
}
