<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Shared\Uuid;

interface CredentialRepository
{
    public function add(Credential $credential): void;

    public function findByTokenHash(string $tokenHash): ?Credential;

    /** @return list<Credential> */
    public function ofActor(Uuid $actor): array;
}
