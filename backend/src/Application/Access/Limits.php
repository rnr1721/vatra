<?php

declare(strict_types=1);

namespace App\Application\Access;

use App\Application\Shared\RateLimiter;
use App\Application\Shared\Transaction;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/** How often an actor may ask. A program that has gone in circles must not take the server from the others. */
final readonly class Limits
{
    public function __construct(
        private RateLimiter $limiter,
        private ActorRepository $actors,
        private Transaction $transaction,
        private int $perMinuteByDefault,
    ) {
    }

    public function perMinute(Actor $actor): int
    {
        return $actor->requestsPerMinute() ?? $this->perMinuteByDefault;
    }

    /** @return int seconds to wait, 0 when the request may go on */
    public function take(Actor $actor): int
    {
        return $this->limiter->take($actor->id()->value, $this->perMinute($actor));
    }

    /** @param int|null $perMinute null returns to the default of the server, 0 means no limit */
    public function set(Uuid $id, ?int $perMinute): Actor
    {
        return $this->transaction->run(function () use ($id, $perMinute): Actor {
            $actor = $this->actors->find($id) ?? throw DomainError::notFound('Actor');
            $actor->limitRequests($perMinute);

            return $actor;
        });
    }
}
