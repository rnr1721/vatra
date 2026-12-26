<?php

declare(strict_types=1);

namespace App\Infrastructure\Cli;

/** One line of JSON: equally easy to read for a person and for a program. */
final class Json
{
    /** @param array<string, mixed> $data */
    public static function line(array $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }
}
