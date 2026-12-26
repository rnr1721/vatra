<?php

declare(strict_types=1);

namespace App\Domain\Workspace;

use App\Domain\Access\AccessToken;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/** A way into a workspace, and maybe right into a project with roles, for one actor. Whoever has the code comes in once, so only its hash is kept. */
class Invitation
{
    public const int MAX_DAYS = 30;
    private const string PREFIX = 'vatra_invite_';

    private string $codeHash;
    private ?string $note;

    /** @var list<string> */
    private array $roleIds;
    private \DateTimeImmutable $expiresAt;
    private ?\DateTimeImmutable $closedAt = null;
    private ?Uuid $usedBy = null;

    /** @param list<Uuid> $roleIds roles in the project, if there is one */
    public function __construct(
        private Uuid $id,
        private Uuid $workspaceId,
        #[\SensitiveParameter] string $code,
        private bool $manager,
        ?string $note,
        private Uuid $invitedBy,
        int $days,
        private \DateTimeImmutable $createdAt,
        private ?Uuid $projectId = null,
        array $roleIds = [],
    ) {
        if ((null === $projectId) !== ([] === $roleIds)) {
            throw new DomainError('invalid_invitation', 'To invite right into a project, send both "project_id" and at least one role in "role_ids".');
        }
        $this->roleIds = array_values(array_unique(array_map(strval(...), $roleIds)));
        if ($days < 1 || $days > self::MAX_DAYS) {
            throw new DomainError('invalid_expiry', \sprintf('An invitation is valid from 1 to %d days.', self::MAX_DAYS));
        }
        $this->codeHash = AccessToken::hash($code);
        $this->note = Text::optional($note, 200, 'invalid_note', 'The note');
        $this->expiresAt = $createdAt->modify(\sprintf('+%d days', $days));
    }

    public static function newCode(): string
    {
        return self::PREFIX.bin2hex(random_bytes(32));
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function workspaceId(): Uuid
    {
        return $this->workspaceId;
    }

    /** Whether the newcomer becomes a manager. */
    public function manager(): bool
    {
        return $this->manager;
    }

    public function projectId(): ?Uuid
    {
        return $this->projectId;
    }

    /** @return list<Uuid> */
    public function roleIds(): array
    {
        return array_map(Uuid::fromString(...), $this->roleIds);
    }

    /** For whom it is, in the words of whoever invites. */
    public function note(): ?string
    {
        return $this->note;
    }

    public function invitedBy(): Uuid
    {
        return $this->invitedBy;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function isOpen(\DateTimeImmutable $now): bool
    {
        return null === $this->closedAt && $now < $this->expiresAt;
    }

    public function use(Uuid $actor, \DateTimeImmutable $now): void
    {
        $this->revoke($now);
        $this->usedBy = $actor;
    }

    public function revoke(\DateTimeImmutable $now): void
    {
        if (!$this->isOpen($now)) {
            throw self::closed();
        }
        $this->closedAt = $now;
    }

    public static function notNow(): DomainError
    {
        return DomainError::conflict('invitation_not_valid', 'Whoever invited you may not do this any more. Ask for a new invitation from someone who may.');
    }

    public static function closed(): DomainError
    {
        return DomainError::conflict('invitation_closed', 'This invitation has been used, revoked or has expired. Ask for a new one.');
    }
}
