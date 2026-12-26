<?php

declare(strict_types=1);

namespace App\Application\Workspace;

use App\Application\Access\IssueToken;
use App\Application\Project\Appointment;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Domain\Access\AccessToken;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Project\Membership;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Workspace\Invitation;
use App\Domain\Workspace\InvitationRepository;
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

            return [$invitation, $code];
        });
    }

    /** @return list<Invitation> those that still work */
    public function open(Uuid $by, Uuid $workspace): array
    {
        $this->workspaces->team($workspace)->requireManager($by);
        $now = $this->clock->now();

        return array_values(array_filter($this->invitations->ofWorkspace($workspace), static fn (Invitation $i): bool => $i->isOpen($now)));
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
        });
    }

    /** For someone who has only the code: who invites them and where. */
    public function look(#[\SensitiveParameter] string $code): InvitationDetails
    {
        $invitation = $this->invitations->findByCodeHash(AccessToken::hash($code)) ?? throw DomainError::notFound('Invitation');
        if (!$invitation->isOpen($this->clock->now()) || !$this->workspaces->team($invitation->workspaceId())->isManager($invitation->invitedBy())) {
            throw Invitation::closed();
        }
        $roles = [];
        $project = $invitation->projectId();
        if (null !== $project) {
            $team = $this->orClosed(fn (): ProjectTeam => $this->appointment->assertPossible($invitation->invitedBy(), $project, $invitation->roleIds()));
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
     * The invitation is the word of whoever wrote it. If they could not give these roles today, it does not hold any more.
     *
     * @template T
     *
     * @param callable(): T $act
     *
     * @return T
     */
    private function orClosed(callable $act): mixed
    {
        try {
            return $act();
        } catch (DomainError) {
            throw Invitation::closed();
        }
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
            // An invitation is the word of a manager, so it holds while they are one.
            if (!$team->isManager($invitation->invitedBy())) {
                throw Invitation::closed();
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
            $invitation->use($actor->id(), $now);
            $token = null === $existing ? ($this->issueToken)($actor->id(), 'First access') : null;
            if ($team->has($actor->id())) {
                $member = $team->find($actor->id());
            } else {
                $member = new WorkspaceMember($workspace, $actor->id(), $invitation->manager(), $now);
                $this->workspaces->addMember($member);
            }
            if (null !== $project) {
                $this->orClosed(fn (): Membership => $this->appointment->make($invitation->invitedBy(), $project, $actor->id(), $invitation->roleIds()));
            }

            return new Joined($this->workspaces->find($workspace) ?? throw DomainError::notFound('Workspace'), $actor, $member, $token, null === $project ? null : $this->projects->find($project));
        });
    }
}
