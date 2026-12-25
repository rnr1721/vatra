<?php

declare(strict_types=1);

namespace App\Application\Setup;

use App\Application\Access\IssueToken;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Application\Workspace\Workspaces;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Shared\Uuid;

/** Creates the first actor with credentials and a workspace. Does nothing if the system is already set up. */
final readonly class SetUpInstance
{
    public function __construct(
        private ActorRepository $actors,
        private IssueToken $issueToken,
        private Workspaces $workspaces,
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
            $actor->allowCreatingWorkspaces();
            $this->actors->add($actor);
            $token = ($this->issueToken)($actor->id(), 'First access');

            return new FirstAccess($actor, $token, $this->workspaces->create($actor, 'Main'));
        });
    }
}
