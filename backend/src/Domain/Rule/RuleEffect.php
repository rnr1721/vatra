<?php

declare(strict_types=1);

namespace App\Domain\Rule;

enum RuleEffect: string
{
    /** The change waits until someone with the named role approves it. */
    case Approval = 'approval';
    case Deny = 'deny';
}
