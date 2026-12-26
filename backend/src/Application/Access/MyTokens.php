<?php

declare(strict_types=1);

namespace App\Application\Access;

use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Domain\Access\AccessToken;
use App\Domain\Access\Credential;
use App\Domain\Access\CredentialRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/** An actor looks after their own tokens: one for each device or program, each can be revoked apart. */
final readonly class MyTokens
{
    private const int MAX = 50;

    public function __construct(
        private CredentialRepository $credentials,
        private IssueToken $issueToken,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    /** @return list<Credential> those that work, in the order of issue */
    public function list(Uuid $actor): array
    {
        return array_values(array_filter($this->credentials->ofActor($actor), static fn (Credential $c): bool => !$c->isRevoked()));
    }

    public function issue(Uuid $actor, string $title): AccessToken
    {
        return $this->transaction->run(function () use ($actor, $title): AccessToken {
            $this->credentials->lockOwner($actor);
            if (\count($this->list($actor)) >= self::MAX) {
                throw DomainError::conflict('too_many_tokens', \sprintf('You already have %d tokens. Revoke those you do not use.', self::MAX));
            }

            return ($this->issueToken)($actor, $title);
        });
    }

    public function revoke(Uuid $actor, Uuid $id): void
    {
        $this->transaction->run(function () use ($actor, $id): void {
            $this->credentials->lockOwner($actor);
            $tokens = $this->list($actor);
            foreach ($tokens as $token) {
                if ($token->id()->equals($id)) {
                    if (1 === \count($tokens)) {
                        throw DomainError::conflict('last_token', 'This is your last token, without it you cannot come back. Issue another one first.');
                    }
                    $token->revoke($this->clock->now());

                    return;
                }
            }

            throw DomainError::notFound('Token');
        });
    }
}
