<?php

declare(strict_types=1);

namespace App\Application\Shared;

interface Transaction
{
    /**
     * Everything inside is saved as a whole or not at all.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(callable $work): mixed;

    /** Lets what follows in the same transaction read what has been changed so far. */
    public function flush(): void;
}
