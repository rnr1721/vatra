<?php

declare(strict_types=1);

namespace App\Domain\Task;

/** What a status means to reports and modules, whatever the project calls it. */
enum StatusClass: string
{
    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Done = 'done';
}
