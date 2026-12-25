<?php

declare(strict_types=1);

namespace App\Application\Setup;

use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Domain\Access\AccessToken;
use App\Domain\Access\Credential;
use App\Domain\Access\CredentialRepository;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Shared\Uuid;

/** Creates the first actor and the first credentials. Does nothing if the system is already set up. */
final readonly class SetUpInstance
{
    public function __construct(
        private ActorRepository $actors,
        private CredentialRepository $credentials,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    public function __invoke(string $name, ?string $label): ?FirstAccess
    {
        return $this->transaction->run(function () use ($name, $label): ?FirstAccess {
            if (!$this->actors->isEmpty()) {
                return null;
            }

            $now = $this->clock->now();
            $actor = new Actor(Uuid::generate($now), $name, $label, $now);
            $token = AccessToken::generate();

            $this->actors->add($actor);
            $this->credentials->add(new Credential(Uuid::generate($now), $actor->id(), $token, 'First access', $now));

            return new FirstAccess($actor, $token);
        });
    }
}
