<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Access\Credential;
use App\Domain\Access\CredentialRepository;
use App\Domain\Shared\Uuid;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineCredentialRepository implements CredentialRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function add(Credential $credential): void
    {
        $this->em->persist($credential);
    }

    public function findByTokenHash(string $tokenHash): ?Credential
    {
        return $this->em->getRepository(Credential::class)->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function ofActor(Uuid $actor): array
    {
        return $this->em->getRepository(Credential::class)->findBy(['actorId' => $actor]);
    }
}
