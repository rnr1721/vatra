<?php

declare(strict_types=1);

namespace App\Application\Access;

use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Domain\Access\AccessToken;
use App\Domain\Access\CredentialRepository;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/** For whoever runs the server: a way back in for an actor whose token is lost or stolen. */
final readonly class RecoverAccess
{
    public function __construct(
        private ActorRepository $actors,
        private CredentialRepository $credentials,
        private IssueToken $issueToken,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    /** @return list<Actor> in the order they appeared */
    public function actors(): array
    {
        return $this->actors->all();
    }

    public function newToken(Uuid $id, bool $revokeOthers): AccessToken
    {
        return $this->transaction->run(function () use ($id, $revokeOthers): AccessToken {
            $actor = $this->actors->find($id) ?? throw DomainError::notFound('Actor');
            if (!$actor->isActive()) {
                throw DomainError::conflict('actor_disabled', 'This actor is disabled, a token would not work.');
            }
            if ($revokeOthers) {
                foreach ($this->credentials->ofActor($id) as $credential) {
                    $credential->revoke($this->clock->now());
                }
            }

            return ($this->issueToken)($id, 'Issued on the server');
        });
    }
}
