<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/**
 * Statuses of one project in order and the rules about them:
 *
 * - names do not repeat;
 * - there is always a status to start a task in and one to finish it in.
 */
final class Workflow
{
    /** @var list<Status> */
    private array $statuses;

    /** @param iterable<Status> $statuses in order */
    public function __construct(private readonly Uuid $projectId, iterable $statuses)
    {
        $this->statuses = [...$statuses];
    }

    /** A new project is ready to use. After that the statuses belong to the project. */
    public static function standard(Uuid $projectId, \DateTimeImmutable $now): self
    {
        $status = static fn (string $name, StatusClass $class, int $position): Status => new Status(Uuid::generate($now), $projectId, $name, $class, $position);

        return new self($projectId, [
            $status('To do', StatusClass::NotStarted, 0),
            $status('In progress', StatusClass::InProgress, 1),
            $status('Done', StatusClass::Done, 2),
        ]);
    }

    /** @return list<Status> */
    public function statuses(): array
    {
        return $this->statuses;
    }

    public function get(Uuid $id): Status
    {
        foreach ($this->statuses as $status) {
            if ($status->id()->equals($id)) {
                return $status;
            }
        }

        throw DomainError::notFound('Status');
    }

    /** Where a task starts when nobody says otherwise. */
    public function initial(): Status
    {
        foreach ($this->statuses as $status) {
            if (StatusClass::NotStarted === $status->class()) {
                return $status;
            }
        }

        throw new \LogicException('A workflow always has a status to start in.');
    }

    /** @param int|null $position null puts the status last */
    public function add(Uuid $id, string $name, StatusClass $class, ?int $position): Status
    {
        $status = new Status($id, $this->projectId, $name, $class, \count($this->statuses));
        $this->statuses[] = $status;
        $this->assertNameIsFree($status);
        $this->place($status, $position);

        return $status;
    }

    public function change(Uuid $id, ?string $name, ?StatusClass $class, ?int $position): Status
    {
        $status = $this->get($id);
        $status->change($name ?? $status->name(), $class ?? $status->class());
        $this->assertNameIsFree($status);
        $this->assertComplete();
        $this->place($status, $position);

        return $status;
    }

    public function remove(Uuid $id): Status
    {
        $removed = $this->get($id);
        $this->statuses = array_values(array_filter($this->statuses, static fn (Status $s): bool => $s !== $removed));
        $this->assertComplete();
        $this->renumber();

        return $removed;
    }

    private function place(Status $status, ?int $position): void
    {
        if (null === $position) {
            return;
        }
        if ($position < 0 || $position >= \count($this->statuses)) {
            throw new DomainError('invalid_position', \sprintf('The position must be from 0 to %d.', \count($this->statuses) - 1));
        }
        $others = array_values(array_filter($this->statuses, static fn (Status $s): bool => $s !== $status));
        array_splice($others, $position, 0, [$status]);
        $this->statuses = $others;
        $this->renumber();
    }

    private function renumber(): void
    {
        foreach ($this->statuses as $position => $status) {
            $status->moveTo($position);
        }
    }

    private function assertNameIsFree(Status $status): void
    {
        foreach ($this->statuses as $other) {
            if ($other !== $status && mb_strtolower($other->name()) === mb_strtolower($status->name())) {
                throw DomainError::conflict('status_name_taken', 'The project already has a status with this name.');
            }
        }
    }

    private function assertComplete(): void
    {
        $classes = array_map(static fn (Status $s): StatusClass => $s->class(), $this->statuses);
        foreach ([StatusClass::NotStarted, StatusClass::Done] as $needed) {
            if (!\in_array($needed, $classes, true)) {
                throw DomainError::conflict('last_status_of_class', \sprintf('The project needs at least one status of the class "%s".', $needed->value));
            }
        }
    }
}
