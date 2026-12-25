<?php

declare(strict_types=1);

namespace App\Domain\Access;

/**
 * A secret that is shown once. Only its hash stays in the database.
 *
 * A slow password hash is not needed here: the token has 256 random bits
 * and cannot be brute-forced.
 */
final readonly class AccessToken
{
    private const string PREFIX = 'vatra_';

    private function __construct(#[\SensitiveParameter] public string $plain)
    {
    }

    public static function generate(): self
    {
        return new self(self::PREFIX.bin2hex(random_bytes(32)));
    }

    public static function hash(#[\SensitiveParameter] string $plain): string
    {
        return hash('sha256', $plain);
    }
}
