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
    private const int MAX_DAYS = 366;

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
        $now = $this->clock->now();

        return array_values(array_filter($this->credentials->ofActor($actor), static fn (Credential $c): bool => $c->works($now)));
    }

    /** @param int|null $days null means until it is revoked */
    public function issue(Uuid $actor, string $title, ?int $days = null): AccessToken
    {
        if (null !== $days && ($days < 1 || $days > self::MAX_DAYS)) {
            throw new DomainError('invalid_expiry', \sprintf('A token may be valid from 1 to %d days, or until it is revoked.', self::MAX_DAYS));
        }

        return $this->transaction->run(function () use ($actor, $title, $days): AccessToken {
            $this->credentials->lockOwner($actor);
            if (\count($this->list($actor)) >= self::MAX) {
                throw DomainError::conflict('too_many_tokens', \sprintf('You already have %d tokens. Revoke those you do not use.', self::MAX));
            }

            return ($this->issueToken)($actor, $title, $days);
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
