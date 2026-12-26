<?php

declare(strict_types=1);

namespace App\Application\Inbox;

use App\Domain\Actor\ActorRepository;
use App\Domain\Inbox\InboxRepository;
use App\Domain\Inbox\Notice;
use App\Domain\Journal\Event;
use App\Domain\Journal\EventRepository;
use App\Domain\Project\ProjectRepository;
use App\Domain\Shared\Uuid;
use App\Domain\Task\TaskRepository;

/** What is new and concerns me. */
final readonly class Inbox
{
    public function __construct(
        private InboxRepository $inbox,
        private EventRepository $events,
        private ActorRepository $actors,
        private ProjectRepository $projects,
        private TaskRepository $tasks,
    ) {
    }

    /** @return list<InboxItem> oldest first */
    public function unread(Uuid $actor, ?Uuid $project, int $limit, ?Uuid $after): array
    {
        if (null !== $project) {
            $this->projects->team($project)->permissionsOf($actor);
        }
        $notices = $this->inbox->unread($actor, $project, $limit, $after);
        $events = $this->events->findMany(array_map(static fn (Notice $n): Uuid => $n->eventId(), $notices));
        $actors = $this->actors->findMany(array_map(static fn (Event $e): Uuid => $e->actorId(), array_values($events)));
        $keys = $this->projects->keys(array_map(static fn (Notice $n): Uuid => $n->projectId(), $notices));
        $tasks = [];
        foreach ($this->tasks->findMany(array_values(array_filter(array_map(static fn (Event $e): ?Uuid => $e->taskId(), array_values($events))))) as $task) {
            $id = $task->id()->value;
            $tasks[$id] = ['id' => $id, 'key' => $keys[$task->projectId()->value].'-'.$task->number(), 'title' => $task->title()];
        }

        return array_map(static function (Notice $n) use ($events, $actors, $keys, $tasks): InboxItem {
            $event = $events[$n->eventId()->value];

            return new InboxItem($n, $event, $actors[$event->actorId()->value], $keys[$n->projectId()->value], null === $event->taskId() ? null : $tasks[$event->taskId()->value]);
        }, $notices);
    }

    public function count(Uuid $actor, ?Uuid $project): int
    {
        return $this->inbox->count($actor, $project);
    }

    /** @param list<Uuid> $ids */
    public function read(Uuid $actor, array $ids): void
    {
        $this->inbox->read($actor, $ids);
    }
}
