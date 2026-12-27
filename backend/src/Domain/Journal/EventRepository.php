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

    /**
     * @param int|null     $after number of the last event already read
     * @param list<string> $about only these kinds: "member" means every action that starts with "member."
     *
     * @return list<Event>
     */
    public function ofProject(Uuid $project, ?int $after, int $limit, bool $newestFirst = false, array $about = []): array;

    /** @return list<Event> newest first, without comments: they are read on their own */
    public function lastOfTask(Uuid $task, int $limit): array;

    /** When this actor did the thing in this task that is $back steps from the end, null if there were fewer. */
    public function timeOfRecent(Uuid $task, Uuid $actor, int $back): ?\DateTimeImmutable;

    /** @return list<Event> in the order they happened */
    public function ofTask(Uuid $task, int $after, int $limit): array;
}
