<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\Uuid;

/** What the value of a field must be. Null means that this side of the condition is not set. */
final readonly class FieldCondition
{
    /** @param non-empty-list<Uuid> $fields the same key in different projects is a different field, any of them fits */
    public function __construct(
        public array $fields,
        public string|int|float|null $equals = null,
        public string|int|float|null $from = null,
        public string|int|float|null $to = null,
        /** False looks for tasks where the value is not set. */
        public bool $isSet = true,
    ) {
    }
}
