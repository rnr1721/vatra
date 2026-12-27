<?php

declare(strict_types=1);

namespace App\Application\Access;

use App\Application\Shared\Clock;
use App\Domain\Access\AccessToken;
use App\Domain\Access\CredentialRepository;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;

final readonly class Authenticate
{
    /** Enough to find a forgotten token, and reading does not turn into writing. */
    private const string USE_IS_NOTED = '-1 hour';

    public function __construct(
        private CredentialRepository $credentials,
        private ActorRepository $actors,
        private Clock $clock,
    ) {
    }

    /** Returns the actor, or null if the credentials are not valid. The reason is not disclosed. */
    public function __invoke(#[\SensitiveParameter] string $token): ?Actor
    {
        $credential = $this->credentials->findByTokenHash(AccessToken::hash($token));
        $now = $this->clock->now();
        if (null === $credential || !$credential->works($now)) {
            return null;
        }
        $actor = $this->actors->find($credential->actorId());
        if (null === $actor || !$actor->isActive()) {
            return null;
        }
        if ($credential->lastUsedAt() <= $now->modify(self::USE_IS_NOTED)) {
            $this->credentials->markUsed($credential, $now);
        }

        return $actor;
    }
}
