<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Domain\Task\Field;
use App\Domain\Task\Task;

/** A change that is checked and ready, but not made yet. */
final readonly class TaskEdit
{
    /**
     * @param Task                                                          $draft   a copy of the task as it will be
     * @param list<array{Field, string|int|float|list<string>|null}> $values
     * @param array<string, array{from: mixed, to: mixed}>                  $changes for rules and the journal
     */
    public function __construct(public Task $draft, public array $values, public array $changes)
    {
    }
}
