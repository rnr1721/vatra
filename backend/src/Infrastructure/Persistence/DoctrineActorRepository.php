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

    public function findMany(array $ids): array
    {
        $actors = [];
        foreach ($this->em->getRepository(Actor::class)->findBy(['id' => $ids]) as $actor) {
            $actors[$actor->id()->value] = $actor;
        }

        return $actors;
    }

    public function all(): array
    {
        return $this->em->getRepository(Actor::class)->findBy([], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    public function isEmpty(): bool
    {
        return 0 === $this->em->getRepository(Actor::class)->count([]);
    }
}
