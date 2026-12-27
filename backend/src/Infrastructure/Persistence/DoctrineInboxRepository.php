<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Inbox\InboxRepository;
use App\Domain\Inbox\Notice;
use App\Domain\Inbox\Reason;
use App\Domain\Project\Membership;
use App\Domain\Shared\Uuid;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final readonly class DoctrineInboxRepository implements InboxRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function add(Notice $notice): void
    {
        $this->em->persist($notice);
    }

    public function unread(Uuid $actor, ?Uuid $project, int $limit, ?Uuid $after): array
    {
        $query = $this->of($actor, $project)->select('n')->orderBy('n.id')->setMaxResults($limit);
        if (null !== $after) {
            $query->andWhere('n.id > :after')->setParameter('after', $after, UuidType::NAME);
        }

        return $query->getQuery()->getResult();
    }

    public function count(Uuid $actor, ?Uuid $project): int
    {
        return (int) $this->of($actor, $project)->select('COUNT(n.id)')->getQuery()->getSingleScalarResult();
    }

    public function read(Uuid $actor, array $ids): void
    {
        $this->em->createQueryBuilder()->delete(Notice::class, 'n')
            ->where('n.actorId = :actor AND n.id IN (:ids)')
            ->setParameter('actor', $actor, UuidType::NAME)
            ->setParameter('ids', array_map(strval(...), $ids), ArrayParameterType::STRING)
            ->getQuery()->execute();
    }

    public function settle(Uuid $subject, Reason $reason, ?Uuid $actor = null): void
    {
        $query = $this->em->createQueryBuilder()->delete(Notice::class, 'n')
            ->where('n.subjectId = :subject AND n.reason = :reason')
            ->setParameter('subject', $subject, UuidType::NAME)
            ->setParameter('reason', $reason->value);
        if (null !== $actor) {
            $query->andWhere('n.actorId = :actor')->setParameter('actor', $actor, UuidType::NAME);
        }
        $query->getQuery()->execute();
    }

    public function forget(Uuid $actor, Uuid $project): void
    {
        $this->em->createQueryBuilder()->delete(Notice::class, 'n')
            ->where('n.actorId = :actor AND n.projectId = :project')
            ->setParameter('actor', $actor, UuidType::NAME)
            ->setParameter('project', $project, UuidType::NAME)
            ->getQuery()->execute();
    }

    private function of(Uuid $actor, ?Uuid $project): QueryBuilder
    {
        $query = $this->em->createQueryBuilder()->from(Notice::class, 'n')
            ->join(Membership::class, 'm', 'WITH', 'm.projectId = n.projectId AND m.actorId = n.actorId AND m.suspended = false')
            ->where('n.actorId = :actor')->setParameter('actor', $actor, UuidType::NAME);
        if (null !== $project) {
            $query->andWhere('n.projectId = :project')->setParameter('project', $project, UuidType::NAME);
        }

        return $query;
    }
}
