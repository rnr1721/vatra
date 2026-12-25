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
use App\Domain\Project\ProjectRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Workspace\Workspace;
use App\Domain\Workspace\WorkspaceMember;
use App\Domain\Workspace\WorkspaceRepository;

final readonly class Workspaces
{
    public function __construct(
        private WorkspaceRepository $workspaces,
        private ProjectRepository $projects,
        private ActorRepository $actors,
        private Departure $departure,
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
            $workspace = $this->workspaces->find($id) ?? throw DomainError::notFound('Workspace');
            $workspace->rename($name);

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

            return new NewMember($actor, $member, $token);
        });
    }

    public function setManager(Uuid $by, Uuid $id, Uuid $target, bool $manager): WorkspaceMember
    {
        return $this->transaction->run(function () use ($by, $id, $target, $manager): WorkspaceMember {
            $this->workspaces->lock($id);
            $team = $this->workspaces->team($id);
            $team->setManager($by, $target, $manager);

            return $team->find($target);
        });
    }

    /** Leaving the workspace means leaving all its projects. */
    public function removeMember(Uuid $by, Uuid $id, Uuid $target): void
    {
        $this->transaction->run(function () use ($by, $id, $target): void {
            $this->workspaces->lock($id);
            $member = $this->workspaces->team($id)->remove($by, $target);

            foreach ($this->projects->ofActor($target, $id) as $access) {
                $this->projects->lock($access->project->id());
                $team = $this->projects->team($access->project->id());
                $membership = $team->find($target);
                if (null === $membership) {
                    continue; // Left the project a moment ago.
                }
                try {
                    $team->drop($membership);
                } catch (DomainError $error) {
                    throw DomainError::conflict($error->errorCode, \sprintf('Project %s: %s', $access->project->key(), $error->getMessage()));
                }
                $this->departure->complete($access->project, $team, $membership, $by, $by->equals($target) ? null : Journal::WORKSPACE_MANAGER);
            }

            $this->workspaces->removeMember($member);
        });
    }
}
