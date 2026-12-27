<?php

declare(strict_types=1);

namespace App\Domain\Workspace;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/** All members of one workspace and the rules about them. */
final class WorkspaceTeam
{
    /** @var array<string, WorkspaceMember> */
    private array $members = [];

    /** @param iterable<WorkspaceMember> $members */
    public function __construct(iterable $members)
    {
        foreach ($members as $member) {
            $this->members[$member->actorId()->value] = $member;
        }
    }

    /** @return list<WorkspaceMember> */
    public function members(): array
    {
        return array_values($this->members);
    }

    /** To outsiders the workspace does not exist. Whoever is suspended knows that it does and is told what has happened. */
    public function requireMember(Uuid $actor): WorkspaceMember
    {
        $member = $this->members[$actor->value] ?? throw DomainError::notFound('Workspace');

        return $member->isSuspended() ? throw WorkspaceMember::closed() : $member;
    }

    public function has(Uuid $actor): bool
    {
        return isset($this->members[$actor->value]);
    }

    /** Whether they can act as a manager now. */
    public function isManager(Uuid $actor): bool
    {
        return $this->has($actor) && self::manages($this->members[$actor->value]);
    }

    public function requireManager(Uuid $actor): void
    {
        if (!$this->requireMember($actor)->isManager()) {
            throw DomainError::forbidden('not_a_manager', 'Only a manager of the workspace can do this.');
        }
    }

    public function find(Uuid $actor): WorkspaceMember
    {
        return $this->members[$actor->value] ?? throw DomainError::notFound('Workspace member');
    }

    public function setManager(Uuid $by, Uuid $target, bool $manager): void
    {
        $this->requireManager($by);
        $this->find($target)->setManager($manager);
        $this->assertManaged();
    }

    public function suspend(Uuid $by, Uuid $target, \DateTimeImmutable $now): void
    {
        $this->requireManager($by);
        $this->find($target)->suspend($now);
        $this->assertManaged();
    }

    public function resume(Uuid $by, Uuid $target): void
    {
        $this->requireManager($by);
        $this->find($target)->resume();
    }

    /** Anyone may leave. Removing others takes a manager. */
    public function remove(Uuid $by, Uuid $target): WorkspaceMember
    {
        $this->requireMember($by);
        if (!$by->equals($target)) {
            $this->requireManager($by);
        }
        $member = $this->find($target);
        unset($this->members[$target->value]);
        $this->assertManaged();

        return $member;
    }

    private function assertManaged(): void
    {
        foreach ($this->members as $member) {
            if (self::manages($member)) {
                return;
            }
        }

        throw DomainError::conflict('last_manager', 'A workspace needs at least one manager. Make someone else a manager first.');
    }

    private static function manages(WorkspaceMember $member): bool
    {
        return $member->isManager() && !$member->isSuspended();
    }
}
