<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/** Puts things in the order the project wants. */
final class Order
{
    /**
     * @template T of object
     *
     * @param list<T>  $items
     * @param T        $item     one of the items
     * @param int|null $position null leaves it where it is
     *
     * @return list<T>
     */
    public static function move(array $items, object $item, ?int $position): array
    {
        if (null === $position) {
            return $items;
        }
        if ($position < 0 || $position >= \count($items)) {
            throw new DomainError('invalid_position', \sprintf('The position must be from 0 to %d.', \count($items) - 1));
        }
        $others = array_values(array_filter($items, static fn (object $i): bool => $i !== $item));
        array_splice($others, $position, 0, [$item]);

        return $others;
    }
}
