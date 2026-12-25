<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Shared\Uuid;

/** A way to sign in. An actor may have several, each revoked separately. */
class Credential
{
    private string $tokenHash;
    private ?\DateTimeImmutable $revokedAt = null;

    public function __construct(
        private Uuid $id,
        private Uuid $actorId,
        AccessToken $token,
        private string $title,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->tokenHash = AccessToken::hash($token->plain);
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function actorId(): Uuid
    {
        return $this->actorId;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isRevoked(): bool
    {
        return null !== $this->revokedAt;
    }

    public function revoke(\DateTimeImmutable $now): void
    {
        $this->revokedAt ??= $now;
    }
}
