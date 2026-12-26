<?php

declare(strict_types=1);

namespace App\Application\Journal;

use App\Application\Shared\Clock;
use App\Domain\Inbox\InboxRepository;
use App\Domain\Inbox\Notice;
use App\Domain\Inbox\Reason;
use App\Domain\Journal\Action;
use App\Domain\Journal\Event;
use App\Domain\Journal\EventRepository;
use App\Domain\Project\Permission;
use App\Domain\Project\Project;
use App\Domain\Shared\Uuid;

/**
 * Writes what happened. Always called inside the transaction that makes the change and holds the project,
 * so there is no change without a record and no record without a change.
 */
final readonly class Journal
{
    /** The change was allowed by managing the workspace, not by a permission in the project. */
    public const string WORKSPACE_MANAGER = 'workspace.manager';

    /** Being an approver of a rule allowed it, not a permission. */
    public const string APPROVER = 'rule.approver';

    public function __construct(private EventRepository $events, private InboxRepository $inbox, private Clock $clock)
    {
    }

    /**
     * @param array<string, array{from: mixed, to: mixed}> $changes
     * @param array<string, Reason>                        $tell    whom it concerns: actor id => reason
     */
    public function record(
        Project $project,
        Uuid $by,
        Action $action,
        Permission|string|null $permission,
        Uuid $subject,
        array $changes = [],
        ?Uuid $task = null,
        ?string $note = null,
        ?Uuid $approval = null,
        array $tell = [],
    ): void {
        $now = $this->clock->now();
        $event = new Event(
            Uuid::generate($now),
            $project->id(),
            $project->nextEventNumber(),
            $action,
            $by,
            $permission instanceof Permission ? $permission->value : $permission,
            $subject,
            $task,
            $changes,
            $note,
            $now,
            $approval,
        );
        $this->events->add($event);
        unset($tell[$by->value]); // Nobody needs news about what they have done themselves.
        foreach ($tell as $actor => $reason) {
            $this->inbox->add(new Notice(Uuid::generate($now), Uuid::fromString((string) $actor), $project->id(), $event->id(), $subject, $reason, $now));
        }
    }

    /**
     * Only what is really different. An empty result means that nothing happened and there is nothing to record.
     *
     * @param array<string, mixed> $before empty for something new
     * @param array<string, mixed> $after  empty for something deleted
     *
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];
        foreach (array_keys($before + $after) as $field) {
            $change = ['from' => $before[$field] ?? null, 'to' => $after[$field] ?? null];
            if ($change['from'] !== $change['to']) {
                $changes[$field] = $change;
            }
        }

        return $changes;
    }
}
