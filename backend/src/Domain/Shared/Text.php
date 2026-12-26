<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/** Cleans short texts the same way everywhere. */
final class Text
{
    public static function required(string $value, int $max, string $errorCode, string $what): string
    {
        $value = trim($value);
        if ('' === $value || mb_strlen($value) > $max) {
            throw new DomainError($errorCode, \sprintf('%s must be 1 to %d characters long.', $what, $max));
        }

        return $value;
    }

    /** Empty is not the same as filled: an empty text becomes null. */
    public static function optional(?string $value, int $max, string $errorCode, string $what): ?string
    {
        $value = trim($value ?? '');
        if (mb_strlen($value) > $max) {
            throw new DomainError($errorCode, \sprintf('%s must be at most %d characters long.', $what, $max));
        }

        return '' === $value ? null : $value;
    }

    /**
     * A text as it is searched: without capital letters, and "ё" is "е", as people type it.
     * Done here and not by the database, because SQLite knows only Latin letters.
     */
    public static function fold(string ...$texts): string
    {
        return str_replace('ё', 'е', mb_strtolower((string) preg_replace('/\s+/u', ' ', implode(' ', $texts))));
    }
}
