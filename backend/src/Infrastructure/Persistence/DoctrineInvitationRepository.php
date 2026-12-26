<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Shared\Uuid;
use App\Domain\Workspace\Invitation;
use App\Domain\Workspace\InvitationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

final readonly class DoctrineInvitationRepository implements InvitationRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function add(Invitation $invitation): void
    {
        $this->em->persist($invitation);
    }

    public function find(Uuid $id): ?Invitation
    {
        return $this->em->createQueryBuilder()->select('i')->from(Invitation::class, 'i')
            ->where('i.id = :id')->setParameter('id', $id, UuidType::NAME)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    public function findByCodeHash(string $hash): ?Invitation
    {
        return $this->em->getRepository(Invitation::class)->findOneBy(['codeHash' => $hash]);
    }

    public function ofWorkspace(Uuid $workspace): array
    {
        return $this->em->getRepository(Invitation::class)->findBy(['workspaceId' => $workspace], ['id' => 'ASC']);
    }
}
