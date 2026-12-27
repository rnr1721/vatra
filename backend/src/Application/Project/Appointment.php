<?php

declare(strict_types=1);

namespace App\Application\Project;

use App\Application\Journal\Journal;
use App\Application\Shared\Clock;
use App\Domain\Inbox\Reason;
use App\Domain\Journal\Action;
use App\Domain\Project\Membership;
use App\Domain\Project\Permission;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Rule\RuleRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/** Gives an actor roles in a project. Works inside a transaction that has already locked the workspace. */
final readonly class Appointment
{
    public function __construct(
        private ProjectRepository $projects,
        private RuleRepository $rules,
        private Journal $journal,
        private Clock $clock,
    ) {
    }

    /** @param list<Uuid> $roles */
    public function make(Uuid $by, Uuid $id, Uuid $target, array $roles): Membership
    {
        $this->projects->lock($id);
        $team = $this->projects->team($id);
        $current = $team->find($target);
        $before = null === $current ? [] : ['roles' => $team->roleNames($current)];
        $this->assertMayGiveApproval($team, $by, $target, $roles);
        $member = $team->assign($by, $target, $roles, $this->clock->now());
        if (null === $current) {
            $this->projects->addMember($member);
        }
        $changes = Journal::diff($before, ['roles' => $team->roleNames($member)]);
        if ([] !== $changes) {
            $this->journal->record(
                $this->projects->find($id) ?? throw DomainError::notFound('Project'),
                $by,
                null === $current ? Action::MemberAdded : Action::MemberChanged,
                Permission::ManageMembers,
                $target,
                $changes,
                tell: [$target->value => Reason::Membership],
            );
        }

        return $member;
    }

    /**
     * Whether an actor could give these roles to someone new.
     *
     * @param list<Uuid> $roles
     */
    public function assertPossible(Uuid $by, Uuid $id, array $roles): ProjectTeam
    {
        $team = $this->projects->team($id);
        $team->assertMayGive($by, $roles);
        $this->assertMayGiveApproval($team, $by, null, $roles);

        return $team;
    }

    /**
     * A role that approves changes gives power that permissions do not show. So it is given only by those
     * who already have it or who decide about the rules anyway.
     *
     * @param list<Uuid> $roles
     */
    private function assertMayGiveApproval(ProjectTeam $team, Uuid $by, ?Uuid $target, array $roles): void
    {
        if ($team->permissionsOf($by)->has(Permission::ManageRules)) {
            return;
        }
        $rules = $this->rules->ofProject($team->projectId());
        foreach ($roles as $role) {
            if ((null === $target || !$team->find($target)?->hasRole($role)) && !$team->hasRole($by, $role) && $rules->isApprover($role)) {
                throw DomainError::forbidden('approver_role', 'This role approves changes. Only those who have it themselves or manage the rules can give it.');
            }
        }
    }
}
