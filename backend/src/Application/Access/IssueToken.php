<?php

declare(strict_types=1);

namespace App\Application\Access;

use App\Application\Shared\Clock;
use App\Domain\Access\AccessToken;
use App\Domain\Access\Credential;
use App\Domain\Access\CredentialRepository;
use App\Domain\Shared\Uuid;

/** Runs inside the transaction of the caller. */
final readonly class IssueToken
{
    public function __construct(private CredentialRepository $credentials, private Clock $clock)
    {
    }

    public function __invoke(Uuid $actorId, string $title, ?int $days = null): AccessToken
    {
        $now = $this->clock->now();
        $token = AccessToken::generate();
        $this->credentials->add(new Credential(Uuid::generate($now), $actorId, $token, $title, $now, null === $days ? null : $now->modify(\sprintf('+%d days', $days))));

        return $token;
    }
}
