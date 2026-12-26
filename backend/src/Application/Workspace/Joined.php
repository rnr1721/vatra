<?php

declare(strict_types=1);

namespace App\Application\Workspace;

use App\Domain\Access\AccessToken;
use App\Domain\Actor\Actor;
use App\Domain\Project\Project;
use App\Domain\Workspace\Workspace;
use App\Domain\Workspace\WorkspaceMember;

final readonly class Joined
{
    /**
     * @param AccessToken|null $token   only for an actor who has just appeared
     * @param Project|null     $project where the invitation has led, if anywhere
     */
    public function __construct(public Workspace $workspace, public Actor $actor, public WorkspaceMember $member, public ?AccessToken $token, public ?Project $project)
    {
    }
}
