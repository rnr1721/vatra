<?php

declare(strict_types=1);

namespace App\Application\Setup;

use App\Domain\Access\AccessToken;
use App\Domain\Actor\Actor;
use App\Domain\Workspace\Workspace;

final readonly class FirstAccess
{
    public function __construct(public Actor $actor, public AccessToken $token, public Workspace $workspace)
    {
    }
}
