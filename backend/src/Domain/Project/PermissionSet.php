<?php

declare(strict_types=1);

namespace App\Domain\Project;

use App\Domain\Shared\DomainError;

/** A set of permissions. "*" means every permission, including those added in later versions. */
final readonly class PermissionSet
{
    public const string ALL = '*';

    /** @param list<string> $values */
    private function __construct(public array $values)
    {
    }

    /** @param list<string> $values */
    public static function of(array $values): self
    {
        foreach ($values as $value) {
            if (self::ALL !== $value && null === Permission::tryFrom($value)) {
                throw new DomainError('unknown_permission', \sprintf('Unknown permission "%s". See GET /api/v1/permissions.', $value));
            }
        }
        if (\in_array(self::ALL, $values, true)) {
            return new self([self::ALL]);
        }
        $values = array_values(array_unique($values));
        sort($values);

        return new self($values);
    }

    public function has(Permission $permission): bool
    {
        return $this->isAll() || \in_array($permission->value, $this->values, true);
    }

    public function isAll(): bool
    {
        return [self::ALL] === $this->values;
    }

    public function covers(self $other): bool
    {
        return $this->isAll() || [] === array_diff($other->values, $this->values);
    }

    public function plus(self $other): self
    {
        return self::of([...$this->values, ...$other->values]);
    }
}
