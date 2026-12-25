<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/** UUID version 7: sorts by creation time, which makes it a good database key. */
final readonly class Uuid implements \Stringable
{
    private function __construct(public string $value)
    {
    }

    public static function generate(\DateTimeImmutable $now): self
    {
        $bytes = substr(pack('J', (int) $now->format('Uv')), 2).random_bytes(10);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x70);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);

        return new self(vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4)));
    }

    public static function fromString(string $value): self
    {
        $value = strtolower($value);
        if (1 !== preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $value)) {
            throw new DomainError('invalid_id', 'The identifier must be a UUID.');
        }

        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
