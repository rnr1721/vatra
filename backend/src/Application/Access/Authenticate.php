<?php

declare(strict_types=1);

namespace App\Application\Access;

use App\Domain\Access\AccessToken;
use App\Domain\Access\CredentialRepository;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;

final readonly class Authenticate
{
    public function __construct(
        private CredentialRepository $credentials,
        private ActorRepository $actors,
    ) {
    }

    /** Returns the actor, or null if the credentials are not valid. The reason is not disclosed. */
    public function __invoke(#[\SensitiveParameter] string $token): ?Actor
    {
        $credential = $this->credentials->findByTokenHash(AccessToken::hash($token));
        if (null === $credential || $credential->isRevoked()) {
            return null;
        }

        $actor = $this->actors->find($credential->actorId());

        return $actor?->isActive() ? $actor : null;
    }
}
