<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Decision\Decision;
use App\Domain\Decision\DecisionFilter;
use App\Domain\Decision\DecisionRepository;
use App\Domain\Decision\DecisionState;
use App\Domain\Project\Membership;
use App\Domain\Shared\Uuid;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

final readonly class DoctrineDecisionRepository implements DecisionRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function add(Decision $decision): void
    {
        $this->em->persist($decision);
    }

    public function projectOf(Uuid $decision): ?Uuid
    {
        return $this->em->createQueryBuilder()->select('d.projectId')->from(Decision::class, 'd')
            ->where('d.id = :id')->setParameter('id', $decision, UuidType::NAME)
            ->getQuery()->getOneOrNullResult()['projectId'] ?? null;
    }

    public function find(Uuid $id): ?Decision
    {
        return $this->em->createQueryBuilder()->select('d')->from(Decision::class, 'd')
            ->where('d.id = :id')->setParameter('id', $id, UuidType::NAME)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    public function matching(DecisionFilter $filter, int $limit, ?Uuid $after): array
    {
        if ([] === $filter->projects) {
            return [];
        }
        $query = $this->em->createQueryBuilder()
            ->select('d')->from(Decision::class, 'd')
            ->join(Membership::class, 'm', 'WITH', 'm.projectId = d.projectId AND m.actorId = :me AND m.suspended = false')
            ->setParameter('me', $filter->visibleTo, UuidType::NAME)
            ->orderBy('d.id')->setMaxResults($limit);
        if (null !== $filter->projects) {
            $query->andWhere('d.projectId IN (:projects)')->setParameter('projects', array_map(strval(...), $filter->projects), ArrayParameterType::STRING);
        }
        if (null !== $filter->task) {
            $query->andWhere('d.taskId = :task')->setParameter('task', $filter->task, UuidType::NAME);
        }
        if ($filter->withoutTask) {
            $query->andWhere('d.taskId IS NULL');
        }
        if (null !== $filter->state) {
            $query->andWhere('d.state = :state')->setParameter('state', $filter->state->value);
        }
        if (null !== $after) {
            $query->andWhere('d.id > :after')->setParameter('after', $after, UuidType::NAME);
        }

        return $query->getQuery()->getResult();
    }

    public function about(Uuid $task, array $above, Uuid $project, DecisionState $state, int $limit): array
    {
        return $this->em->createQueryBuilder()
            ->select('d')->from(Decision::class, 'd')
            ->addSelect('CASE WHEN d.taskId = :task THEN 0 WHEN d.taskId IS NOT NULL THEN 1 ELSE 2 END AS HIDDEN distance')
            ->where('d.projectId = :project')->setParameter('project', $project, UuidType::NAME)
            ->andWhere('d.taskId IS NULL OR d.taskId IN (:tasks)')->setParameter('tasks', array_map(strval(...), [$task, ...$above]), ArrayParameterType::STRING)
            ->andWhere('d.state = :state')->setParameter('state', $state->value)
            ->setParameter('task', $task, UuidType::NAME)
            ->orderBy('distance')->addOrderBy('d.number', 'DESC')->setMaxResults($limit)
            ->getQuery()->getResult();
    }
}
