<?php

declare(strict_types=1);

namespace App\Domain\Task;

enum FieldType: string
{
    case Text = 'text';
    case Number = 'number';
    /** A calendar day without time and time zone. */
    case Date = 'date';
    /** One of the options set by the project. */
    case Choice = 'choice';
    /** Any number of free words. */
    case Tags = 'tags';
}
