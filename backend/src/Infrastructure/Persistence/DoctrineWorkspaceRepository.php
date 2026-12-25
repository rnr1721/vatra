<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Shared\Uuid;
use App\Domain\Workspace\Workspace;
use App\Domain\Workspace\WorkspaceMember;
use App\Domain\Workspace\WorkspaceRepository;
use App\Domain\Workspace\WorkspaceTeam;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

final readonly class DoctrineWorkspaceRepository implements WorkspaceRepository
{
    public function __construct(private EntityManagerInterface $em, private RowLock $rowLock)
    {
    }

    public function add(Workspace $workspace): void
    {
        $this->em->persist($workspace);
    }

    public function addMember(WorkspaceMember $member): void
    {
        $this->em->persist($member);
    }

    public function removeMember(WorkspaceMember $member): void
    {
        $this->em->remove($member);
    }

    public function find(Uuid $id): ?Workspace
    {
        return $this->em->find(Workspace::class, $id);
    }

    public function lock(Uuid $id): void
    {
        $this->rowLock->take('workspace', $id);
    }

    public function team(Uuid $id): WorkspaceTeam
    {
        return new WorkspaceTeam($this->em->createQueryBuilder()
            ->select('m')->from(WorkspaceMember::class, 'm')
            ->where('m.workspaceId = :id')->setParameter('id', $id, UuidType::NAME)
            ->orderBy('m.actorId')
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult());
    }

    public function ofActor(Uuid $actor): array
    {
        return $this->em->createQueryBuilder()
            ->select('w')->from(Workspace::class, 'w')
            ->join(WorkspaceMember::class, 'm', 'WITH', 'm.workspaceId = w.id')
            ->where('m.actorId = :actor')->setParameter('actor', $actor, UuidType::NAME)
            ->orderBy('w.id')
            ->getQuery()->getResult();
    }
}
