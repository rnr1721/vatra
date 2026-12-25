<?php

declare(strict_types=1);

namespace App\Domain\Actor;

use App\Domain\Shared\Uuid;

interface ActorRepository
{
    public function add(Actor $actor): void;

    public function find(Uuid $id): ?Actor;

    /**
     * @param list<Uuid> $ids
     *
     * @return array<string, Actor> by id
     */
    public function findMany(array $ids): array;

    public function isEmpty(): bool;
}
