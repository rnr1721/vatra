<?php

declare(strict_types=1);

namespace App\Application\Workspace;

use App\Application\Access\IssueToken;
use App\Application\Journal\Journal;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Application\Task\Departure;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Inbox\Reason;
use App\Domain\Journal\Action;
use App\Domain\Project\ProjectRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Workspace\Workspace;
use App\Domain\Workspace\WorkspaceAction;
use App\Domain\Workspace\WorkspaceMember;
use App\Domain\Workspace\WorkspaceRepository;

final readonly class Workspaces
{
    public function __construct(
        private WorkspaceRepository $workspaces,
        private ProjectRepository $projects,
        private ActorRepository $actors,
        private Departure $departure,
        private Journal $journal,
        private WorkspaceJournal $workspaceJournal,
        private IssueToken $issueToken,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    public function create(Actor $by, string $name): Workspace
    {
        if (!$by->canCreateWorkspaces()) {
            throw DomainError::forbidden('workspace_creation_not_allowed', 'You may not create workspaces on this server. Whoever runs it can allow this.');
        }

        return $this->transaction->run(function () use ($by, $name): Workspace {
            $now = $this->clock->now();
            $workspace = new Workspace(Uuid::generate($now), $name, $now);
            $this->workspaces->add($workspace);
            $this->workspaces->addMember(new WorkspaceMember($workspace->id(), $by->id(), true, $now));
            $this->workspaceJournal->record($workspace, $by->id(), WorkspaceAction::WorkspaceCreated, $workspace->id(), Journal::diff([], ['name' => $workspace->name()]));

            return $workspace;
        });
    }

    public function get(Uuid $by, Uuid $id): Workspace
    {
        $this->workspaces->team($id)->requireMember($by);

        return $this->workspaces->find($id) ?? throw DomainError::notFound('Workspace');
    }

    public function rename(Uuid $by, Uuid $id, string $name): Workspace
    {
        return $this->transaction->run(function () use ($by, $id, $name): Workspace {
            $this->workspaces->lock($id);
            $this->workspaces->team($id)->requireManager($by);
            $workspace = $this->workspace($id);
            $before = ['name' => $workspace->name()];
            $workspace->rename($name);
            $changes = Journal::diff($before, ['name' => $workspace->name()]);
            if ([] !== $changes) {
                $this->workspaceJournal->record($workspace, $by, WorkspaceAction::WorkspaceChanged, $id, $changes);
            }

            return $workspace;
        });
    }

    /** @return list<WorkspaceMember> */
    public function members(Uuid $by, Uuid $id): array
    {
        $team = $this->workspaces->team($id);
        $team->requireMember($by);

        return $team->members();
    }

    /** Creates a new actor in the workspace. The token is shown to the caller once. */
    public function addMember(Uuid $by, Uuid $id, string $name, ?string $label, bool $manager): NewMember
    {
        return $this->transaction->run(function () use ($by, $id, $name, $label, $manager): NewMember {
            $this->workspaces->lock($id);
            $this->workspaces->team($id)->requireManager($by);

            $now = $this->clock->now();
            $actor = new Actor(Uuid::generate($now), $name, $label, $now);
            $member = new WorkspaceMember($id, $actor->id(), $manager, $now);
            $this->actors->add($actor);
            $token = ($this->issueToken)($actor->id(), 'First access');
            $this->workspaces->addMember($member);
            $this->workspaceJournal->record($this->workspace($id), $by, WorkspaceAction::MemberAdded, $actor->id(), Journal::diff([], ['manager' => $manager]));

            return new NewMember($actor, $member, $token);
        });
    }

    /**
     * @param bool|null   $manager   null keeps it as it is
     * @param bool|null   $suspended null keeps it as it is
     * @param string|null $note      why, for the journal
     */
    public function changeMember(Uuid $by, Uuid $id, Uuid $target, ?bool $manager, ?bool $suspended, ?string $note): WorkspaceMember
    {
        return $this->transaction->run(function () use ($by, $id, $target, $manager, $suspended, $note): WorkspaceMember {
            $this->workspaces->lock($id);
            $team = $this->workspaces->team($id);
            $team->requireManager($by);
            $member = $team->find($target);
            $before = ['manager' => $member->isManager()];
            $wasSuspended = $member->isSuspended();
            if (null !== $manager) {
                $team->setManager($by, $target, $manager);
                $changes = Journal::diff($before, ['manager' => $manager]);
                if ([] !== $changes) {
                    $this->workspaceJournal->record($this->workspace($id), $by, WorkspaceAction::MemberChanged, $target, $changes, $note);
                }
            }
            if (null !== $suspended && $suspended !== $wasSuspended) {
                $suspended ? $team->suspend($by, $target, $this->clock->now()) : $team->resume($by, $target);
                $this->workspaceJournal->record($this->workspace($id), $by, $suspended ? WorkspaceAction::MemberSuspended : WorkspaceAction::MemberResumed, $target, note: $note);
                $this->closeProjects($by, $id, $target, $suspended, $note);
            }

            return $member;
        });
    }

    /** The project learns of it too: there may be tasks and approvals that wait for this member. */
    private function closeProjects(Uuid $by, Uuid $id, Uuid $target, bool $suspended, ?string $note): void
    {
        foreach ($this->projects->withMember($target, $id) as $project) {
            $this->projects->lock($project->id());
            $membership = $this->projects->team($project->id())->find($target);
            if (null === $membership) {
                continue; // Left the project a moment ago.
            }
            $membership->setSuspended($suspended);
            $this->journal->record(
                $project,
                $by,
                $suspended ? Action::MemberSuspended : Action::MemberResumed,
                Journal::WORKSPACE_MANAGER,
                $target,
                note: $note,
                tell: $suspended ? [] : [$target->value => Reason::Membership],
            );
        }
    }

    /** Leaving the workspace means leaving all its projects. */
    public function removeMember(Uuid $by, Uuid $id, Uuid $target): void
    {
        $this->transaction->run(function () use ($by, $id, $target): void {
            $this->workspaces->lock($id);
            $member = $this->workspaces->team($id)->remove($by, $target);

            foreach ($this->projects->withMember($target, $id) as $project) {
                $this->projects->lock($project->id());
                $team = $this->projects->team($project->id());
                $membership = $team->find($target);
                if (null === $membership) {
                    continue; // Left the project a moment ago.
                }
                try {
                    $team->drop($membership);
                } catch (DomainError $error) {
                    throw DomainError::conflict($error->errorCode, \sprintf('Project %s: %s', $project->key(), $error->getMessage()));
                }
                $this->departure->complete($project, $team, $membership, $by, $by->equals($target) ? null : Journal::WORKSPACE_MANAGER);
            }

            $this->workspaces->removeMember($member);
            $this->workspaceJournal->record($this->workspace($id), $by, WorkspaceAction::MemberRemoved, $target, Journal::diff(['manager' => $member->isManager()], []));
        });
    }

    private function workspace(Uuid $id): Workspace
    {
        return $this->workspaces->find($id) ?? throw DomainError::notFound('Workspace');
    }
}
