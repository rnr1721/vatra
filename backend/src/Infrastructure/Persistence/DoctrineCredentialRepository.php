<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Access\Credential;
use App\Domain\Access\CredentialRepository;
use App\Domain\Shared\Uuid;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineCredentialRepository implements CredentialRepository
{
    public function __construct(private EntityManagerInterface $em, private RowLock $rowLock)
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

    public function markUsed(Credential $credential, \DateTimeImmutable $now): void
    {
        try {
            $this->em->createQueryBuilder()->update(Credential::class, 'c')
                ->set('c.lastUsedAt', ':now')->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
                ->where('c.id = :id')->setParameter('id', $credential->id(), UuidType::NAME)
                ->getQuery()->execute();
            $this->em->refresh($credential);
        } catch (LockWaitTimeoutException) {
            // Someone writes for a long time. The next request will note it.
        }
    }

    public function lockOwner(Uuid $actor): void
    {
        $this->rowLock->take('actor', $actor);
        // Tokens read before the lock may be out of date.
        foreach ($this->ofActor($actor) as $credential) {
            $this->em->refresh($credential);
        }
    }

    public function ofActor(Uuid $actor): array
    {
        return $this->em->getRepository(Credential::class)->findBy(['actorId' => $actor], ['id' => 'ASC']);
    }
}
