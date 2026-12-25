<?php

declare(strict_types=1);

namespace App\Domain\Actor;

use App\Domain\Shared\Uuid;

interface ActorRepository
{
    public function add(Actor $actor): void;

    public function find(Uuid $id): ?Actor;

    public function isEmpty(): bool;
}
