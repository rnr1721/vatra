<?php

declare(strict_types=1);

namespace App\Domain\Decision;

enum DecisionState: string
{
    case Proposed = 'proposed';
    /** In force. */
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    /** Taken back by whoever proposed it. */
    case Withdrawn = 'withdrawn';
    /** Was in force until a newer decision took its place. */
    case Replaced = 'replaced';
}
