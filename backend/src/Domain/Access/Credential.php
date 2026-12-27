<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/** A way to sign in. An actor may have several, each revoked separately. */
class Credential
{
    private string $tokenHash;
    private string $title;
    private ?\DateTimeImmutable $revokedAt = null;
    private ?\DateTimeImmutable $lastUsedAt = null;

    public function __construct(
        private Uuid $id,
        private Uuid $actorId,
        AccessToken $token,
        string $title,
        private \DateTimeImmutable $createdAt,
        private ?\DateTimeImmutable $expiresAt = null,
    ) {
        $this->tokenHash = AccessToken::hash($token->plain);
        $this->title = Text::required($title, 120, 'invalid_token_title', 'The title');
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

    public function has(string $tokenHash): bool
    {
        return hash_equals($this->tokenHash, $tokenHash);
    }

    /** Null means until it is revoked. */
    public function expiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /** Not to the second: see Authenticate. */
    public function lastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function works(\DateTimeImmutable $now): bool
    {
        return !$this->isRevoked() && (null === $this->expiresAt || $now < $this->expiresAt);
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
