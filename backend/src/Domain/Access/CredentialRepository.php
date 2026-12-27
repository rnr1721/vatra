<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Shared\Uuid;

interface CredentialRepository
{
    public function add(Credential $credential): void;

    public function findByTokenHash(string $tokenHash): ?Credential;

    /** Remembers the time of use. A database that is busy now must not stop the request, so this may be skipped. */
    public function markUsed(Credential $credential, \DateTimeImmutable $now): void;

    /** Holds the actor until the transaction ends, so that their tokens cannot change meanwhile. */
    public function lockOwner(Uuid $actor): void;

    /** @return list<Credential> in the order of issue */
    public function ofActor(Uuid $actor): array;
}
