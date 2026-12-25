<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Shared\Uuid;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineActorRepository implements ActorRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function add(Actor $actor): void
    {
        $this->em->persist($actor);
    }

    public function find(Uuid $id): ?Actor
    {
        return $this->em->find(Actor::class, $id);
    }

    public function isEmpty(): bool
    {
        return 0 === $this->em->getRepository(Actor::class)->count([]);
    }
}
