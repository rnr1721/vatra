<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Project\Membership;
use App\Domain\Rule\Approval;
use App\Domain\Rule\ApprovalFilter;
use App\Domain\Rule\ApprovalState;
use App\Domain\Rule\Rule;
use App\Domain\Rule\RuleRepository;
use App\Domain\Rule\RuleSet;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Task;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

final readonly class DoctrineRuleRepository implements RuleRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function add(Rule $rule): void
    {
        $this->em->persist($rule);
    }

    public function remove(Rule $rule): void
    {
        $this->em->remove($rule);
    }

    public function ofProject(Uuid $project): RuleSet
    {
        return new RuleSet($this->em->createQueryBuilder()
            ->select('r')->from(Rule::class, 'r')
            ->where('r.projectId = :project')->setParameter('project', $project, UuidType::NAME)
            ->orderBy('r.id')
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult());
    }

    public function addApproval(Approval $approval): void
    {
        $this->em->persist($approval);
    }

    public function projectOf(Uuid $approval): ?Uuid
    {
        return $this->em->createQueryBuilder()->select('a.projectId')->from(Approval::class, 'a')
            ->where('a.id = :id')->setParameter('id', $approval, UuidType::NAME)
            ->getQuery()->getOneOrNullResult()['projectId'] ?? null;
    }

    public function findApproval(Uuid $id): ?Approval
    {
        return $this->em->createQueryBuilder()->select('a')->from(Approval::class, 'a')
            ->where('a.id = :id')->setParameter('id', $id, UuidType::NAME)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    public function pendingOf(Uuid $project, ?Uuid $task = null): array
    {
        $query = $this->em->createQueryBuilder()
            ->select('a')->from(Approval::class, 'a')
            ->join(Task::class, 't', 'WITH', 't.id = a.taskId AND t.version = a.taskVersion')
            ->where('a.projectId = :project AND a.state = :state')
            ->setParameter('project', $project, UuidType::NAME)->setParameter('state', ApprovalState::Pending->value)
            ->orderBy('a.id');
        if (null !== $task) {
            $query->andWhere('a.taskId = :task')->setParameter('task', $task, UuidType::NAME);
        }

        return $query->getQuery()->getResult();
    }

    public function approvals(ApprovalFilter $filter, int $limit, ?Uuid $after): array
    {
        $query = $this->em->createQueryBuilder()
            ->select('a')->from(Approval::class, 'a')
            ->join(Membership::class, 'm', 'WITH', 'm.projectId = a.projectId AND m.actorId = :me AND m.suspended = false')
            ->setParameter('me', $filter->visibleTo, UuidType::NAME)
            ->orderBy('a.id')->setMaxResults($limit);
        foreach (['projectId' => $filter->project, 'taskId' => $filter->task, 'requestedBy' => $filter->requestedBy] as $field => $value) {
            if (null !== $value) {
                $query->andWhere("a.$field = :$field")->setParameter($field, $value, UuidType::NAME);
            }
        }
        if (null !== $after) {
            $query->andWhere('a.id > :after')->setParameter('after', $after, UuidType::NAME);
        }
        if (null !== $filter->state) {
            $isOutdated = ApprovalState::Outdated === $filter->state;
            $query->andWhere('a.state = :state')->setParameter('state', $isOutdated ? ApprovalState::Pending->value : $filter->state->value);
            if ($isOutdated || ApprovalState::Pending === $filter->state) {
                $query->join(Task::class, 't', 'WITH', 't.id = a.taskId AND t.version '.($isOutdated ? '<>' : '=').' a.taskVersion');
            }
        }

        return $query->getQuery()->getResult();
    }
}
