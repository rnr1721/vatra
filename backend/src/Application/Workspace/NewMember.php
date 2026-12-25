<?php

declare(strict_types=1);

namespace App\Application\Workspace;

use App\Domain\Access\AccessToken;
use App\Domain\Actor\Actor;
use App\Domain\Workspace\WorkspaceMember;

final readonly class NewMember
{
    public function __construct(public Actor $actor, public WorkspaceMember $member, public AccessToken $token)
    {
    }
}
