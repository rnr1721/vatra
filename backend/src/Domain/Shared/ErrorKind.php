<?php

declare(strict_types=1);

namespace App\Domain\Shared;

enum ErrorKind
{
    case Invalid;
    case Forbidden;
    case NotFound;
    case Conflict;
    case TooMany;
}
