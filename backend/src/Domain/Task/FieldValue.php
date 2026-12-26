<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\Uuid;

/**
 * How a value is stored: one row for a value, several for tags, none when it is not set.
 * Numbers are kept as numbers and the rest as text, so both databases can filter them with an index.
 */
class FieldValue
{
    public function __construct(
        private Uuid $taskId,
        private Uuid $fieldId,
        private int $position,
        private ?string $text,
        private ?float $number,
    ) {
    }
}
