<?php

declare(strict_types=1);

namespace App\Domain\Access;

interface CredentialRepository
{
    public function add(Credential $credential): void;

    public function findByTokenHash(string $tokenHash): ?Credential;
}
