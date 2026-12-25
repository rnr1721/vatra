<?php

declare(strict_types=1);

namespace App\Domain\Actor;

enum ActorStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';
}
