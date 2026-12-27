<?php

declare(strict_types=1);

namespace App\Application\Workspace;

use App\Application\Access\IssueToken;
use App\Application\Journal\Journal;
use App\Application\Project\Appointment;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Domain\Access\AccessToken;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Project\ProjectRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Workspace\Invitation;
use App\Domain\Workspace\InvitationRepository;
use App\Domain\Workspace\Workspace;
use App\Domain\Workspace\WorkspaceAction;
use App\Domain\Workspace\WorkspaceMember;
use App\Domain\Workspace\WorkspaceRepository;

/** The newcomer accepts an invitation in person, so nobody else ever sees their token, and nobody is added without agreeing. */
final readonly class Invitations
{
    public function __construct(
        private InvitationRepository $invitations,
        private WorkspaceRepository $workspaces,
        private ActorRepository $actors,
        private ProjectRepository $projects,
        private Appointment $appointment,
        private IssueToken $issueToken,
        private WorkspaceJournal $journal,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    /**
     * @param list<Uuid> $roles in the project, if the invitation leads right into one
     *
     * @return array{Invitation, string} the invitation and its code, which cannot be seen again
     */
    public function invite(Uuid $by, Uuid $workspace, bool $manager, ?string $note, int $days, ?Uuid $project = null, array $roles = []): array
    {
        return $this->transaction->run(function () use ($by, $workspace, $manager, $note, $days, $project, $roles): array {
            $this->workspaces->lock($workspace);
            $this->workspaces->team($workspace)->requireManager($by);
            $now = $this->clock->now();
            $code = Invitation::newCode();
            $invitation = new Invitation(Uuid::generate($now), $workspace, $code, $manager, $note, $by, $days, $now, $project, $roles);
            if (null !== $project) {
                if (!$this->projects->find($project)?->workspaceId()->equals($workspace)) {
                    throw DomainError::notFound('Project');
                }
                $this->appointment->assertPossible($by, $project, $roles);
            }
            $this->invitations->add($invitation);
            $this->journal->record($this->workspace($workspace), $by, WorkspaceAction::InvitationCreated, $invitation->id(), Journal::diff([], [
                'note' => $invitation->note(),
                'manager' => $manager,
                'project_id' => $project?->value,
                'role_ids' => null === $project ? null : array_map(strval(...), $invitation->roleIds()),
            ]));

            return [$invitation, $code];
        });
    }

    /** @return list<Invitation> not used, not revoked and not expired */
    public function open(Uuid $by, Uuid $workspace): array
    {
        $this->workspaces->team($workspace)->requireManager($by);
        $now = $this->clock->now();

        return array_values(array_filter($this->invitations->ofWorkspace($workspace), static fn (Invitation $i): bool => $i->isOpen($now)));
    }

    /**
     * An invitation is the word of whoever wrote it. While they could not say it themselves, it does not work.
     * It is not closed: they may get the permission back, so managers still see it and can revoke it.
     */
    public function holds(Invitation $invitation): bool
    {
        if (!$this->workspaces->team($invitation->workspaceId())->isManager($invitation->invitedBy())) {
            return false;
        }
        if (null !== $invitation->projectId()) {
            try {
                $this->appointment->assertPossible($invitation->invitedBy(), $invitation->projectId(), $invitation->roleIds());
            } catch (DomainError) {
                return false;
            }
        }

        return true;
    }

    public function revoke(Uuid $by, Uuid $workspace, Uuid $id): void
    {
        $this->transaction->run(function () use ($by, $workspace, $id): void {
            $this->workspaces->lock($workspace);
            $this->workspaces->team($workspace)->requireManager($by);
            $invitation = $this->invitations->find($id);
            if (null === $invitation || !$invitation->workspaceId()->equals($workspace)) {
                throw DomainError::notFound('Invitation');
            }
            $invitation->revoke($this->clock->now());
            $this->journal->record($this->workspace($workspace), $by, WorkspaceAction::InvitationRevoked, $id, Journal::diff(['note' => $invitation->note()], []));
        });
    }

    /** For someone who has only the code: who invites them and where. */
    public function look(#[\SensitiveParameter] string $code): InvitationDetails
    {
        $invitation = $this->invitations->findByCodeHash(AccessToken::hash($code)) ?? throw DomainError::notFound('Invitation');
        if (!$invitation->isOpen($this->clock->now())) {
            throw Invitation::closed();
        }
        if (!$this->holds($invitation)) {
            throw Invitation::notNow();
        }
        $roles = [];
        $project = $invitation->projectId();
        if (null !== $project) {
            $team = $this->projects->team($project);
            $roles = array_map(static fn (Uuid $role): string => $team->role($role)->name(), $invitation->roleIds());
        }

        return new InvitationDetails(
            $invitation,
            $this->workspaces->find($invitation->workspaceId()) ?? throw DomainError::notFound('Workspace'),
            $this->actors->findMany([$invitation->invitedBy()])[$invitation->invitedBy()->value],
            null === $project ? null : $this->projects->find($project),
            $roles,
        );
    }

    /**
     * @param Actor|null  $existing whoever is already on this server, null for someone new
     * @param string|null $name     required for someone new
     */
    public function accept(#[\SensitiveParameter] string $code, ?Actor $existing, ?string $name, ?string $label): Joined
    {
        $found = $this->invitations->findByCodeHash(AccessToken::hash($code)) ?? throw DomainError::notFound('Invitation');
        $id = $found->id();
        $workspace = $found->workspaceId();

        return $this->transaction->run(function () use ($id, $workspace, $existing, $name, $label): Joined {
            $this->workspaces->lock($workspace);
            $invitation = $this->invitations->find($id) ?? throw DomainError::notFound('Invitation');
            $team = $this->workspaces->team($workspace);
            if (!$this->holds($invitation)) {
                throw $invitation->isOpen($this->clock->now()) ? Invitation::notNow() : Invitation::closed();
            }
            $now = $this->clock->now();
            $project = $invitation->projectId();
            $actor = $existing;
            if (null === $actor) {
                $actor = new Actor(Uuid::generate($now), $name ?? throw new DomainError('field_required', 'The field "name" is required for someone new.'), $label, $now);
                $this->actors->add($actor);
            } elseif ($team->has($actor->id()) && (null === $project || null !== $this->projects->team($project)->find($actor->id()))) {
                throw DomainError::conflict('already_a_member', 'You are already here.');
            }
            if ($team->has($actor->id())) {
                $team->requireMember($actor->id());
            }
            $invitation->use($actor->id(), $now);
            $joined = $this->workspace($workspace);
            $this->journal->record($joined, $actor->id(), WorkspaceAction::InvitationUsed, $id, Journal::diff(['note' => $invitation->note()], []));
            $token = null === $existing ? ($this->issueToken)($actor->id(), 'First access') : null;
            if ($team->has($actor->id())) {
                $member = $team->find($actor->id());
            } else {
                $member = new WorkspaceMember($workspace, $actor->id(), $invitation->manager(), $now);
                $this->workspaces->addMember($member);
                $this->journal->record($joined, $actor->id(), WorkspaceAction::MemberAdded, $actor->id(), Journal::diff([], ['manager' => $member->isManager()]));
            }
            if (null !== $project) {
                $this->appointment->make($invitation->invitedBy(), $project, $actor->id(), $invitation->roleIds());
            }

            return new Joined($joined, $actor, $member, $token, null === $project ? null : $this->projects->find($project));
        });
    }

    private function workspace(Uuid $id): Workspace
    {
        return $this->workspaces->find($id) ?? throw DomainError::notFound('Workspace');
    }
}
