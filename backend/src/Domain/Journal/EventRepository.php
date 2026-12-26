<?php

declare(strict_types=1);

namespace App\Domain\Journal;

use App\Domain\Shared\Uuid;

/** Records are added and read, never changed or deleted. */
interface EventRepository
{
    public function add(Event $event): void;

    /**
     * @param list<Uuid> $ids
     *
     * @return array<string, Event> by id
     */
    public function findMany(array $ids): array;

    /** @return list<Event> in the order they happened */
    public function ofProject(Uuid $project, int $after, int $limit): array;

    /** @return list<Event> newest first, without comments: they are read on their own */
    public function lastOfTask(Uuid $task, int $limit): array;

    /** @return list<Event> in the order they happened */
    public function ofTask(Uuid $task, int $after, int $limit): array;
}
