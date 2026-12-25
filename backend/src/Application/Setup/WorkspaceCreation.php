<?php

declare(strict_types=1);

namespace App\Application\Setup;

use App\Application\Shared\Transaction;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/** Whoever runs the server decides who may create workspaces on it. */
final readonly class WorkspaceCreation
{
    public function __construct(private ActorRepository $actors, private Transaction $transaction)
    {
    }

    public function set(Uuid $id, bool $allowed): Actor
    {
        return $this->transaction->run(function () use ($id, $allowed): Actor {
            $actor = $this->actors->find($id) ?? throw DomainError::notFound('Actor');
            $allowed ? $actor->allowCreatingWorkspaces() : $actor->denyCreatingWorkspaces();

            return $actor;
        });
    }
}
