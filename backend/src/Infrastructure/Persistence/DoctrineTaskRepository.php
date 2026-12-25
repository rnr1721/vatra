<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Project\Membership;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Comment;
use App\Domain\Task\Status;
use App\Domain\Task\StatusClass;
use App\Domain\Task\Task;
use App\Domain\Task\TaskFilter;
use App\Domain\Task\TaskRepository;
use App\Domain\Task\Workflow;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;

final readonly class DoctrineTaskRepository implements TaskRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function add(Task $task): void
    {
        $this->em->persist($task);
    }

    public function addStatus(Status $status): void
    {
        $this->em->persist($status);
    }

    public function removeStatus(Status $status): void
    {
        $this->em->remove($status);
    }

    public function addComment(Comment $comment): void
    {
        $this->em->persist($comment);
    }

    public function projectOf(Uuid $task): ?Uuid
    {
        return $this->one(Task::class, 'projectId', $task);
    }

    public function parentOf(Uuid $task): ?Uuid
    {
        return $this->one(Task::class, 'parentId', $task);
    }

    public function taskOf(Uuid $comment): ?Uuid
    {
        return $this->one(Comment::class, 'taskId', $comment);
    }

    public function find(Uuid $id): ?Task
    {
        return $this->select(Task::class)->where('x.id = :id')->setParameter('id', $id, UuidType::NAME)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    public function findComment(Uuid $id): ?Comment
    {
        return $this->select(Comment::class)->where('x.id = :id')->setParameter('id', $id, UuidType::NAME)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    public function matching(TaskFilter $filter): array
    {
        $query = $this->select(Task::class)
            ->join(Membership::class, 'm', 'WITH', 'm.projectId = x.projectId AND m.actorId = :me')
            ->setParameter('me', $filter->visibleTo, UuidType::NAME)
            ->orderBy('x.id')->setMaxResults($filter->limit);
        foreach (['projectId' => $filter->project, 'statusId' => $filter->status, 'assigneeId' => $filter->assignee, 'parentId' => $filter->parent] as $field => $value) {
            if (null !== $value) {
                $query->andWhere("x.$field = :$field")->setParameter($field, $value, UuidType::NAME);
            }
        }
        if (null !== $filter->number) {
            $query->andWhere('x.number = :number')->setParameter('number', $filter->number);
        }
        if (null !== $filter->statusClass) {
            $query->join(Status::class, 's', 'WITH', 's.id = x.statusId AND s.class = :class')->setParameter('class', $filter->statusClass->value);
        }
        if ($filter->withoutAssignee) {
            $query->andWhere('x.assigneeId IS NULL');
        }
        if ($filter->withoutParent) {
            $query->andWhere('x.parentId IS NULL');
        }
        if (null !== $filter->after) {
            $query->andWhere('x.id > :after')->setParameter('after', $filter->after, UuidType::NAME);
        }

        return $query->getQuery()->getResult();
    }

    public function withStatus(Uuid $status): array
    {
        return $this->select(Task::class)->where('x.statusId = :status')->setParameter('status', $status, UuidType::NAME)
            ->orderBy('x.id')->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult();
    }

    public function unfinishedOf(Uuid $project, Uuid $assignee): array
    {
        return $this->select(Task::class)
            ->join(Status::class, 's', 'WITH', 's.id = x.statusId AND s.class <> :done')->setParameter('done', StatusClass::Done->value)
            ->where('x.projectId = :project AND x.assigneeId = :assignee')
            ->setParameter('project', $project, UuidType::NAME)
            ->setParameter('assignee', $assignee, UuidType::NAME)
            ->orderBy('x.id')->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult();
    }

    public function workflow(Uuid $project): Workflow
    {
        return new Workflow($project, $this->select(Status::class)
            ->where('x.projectId = :project')->setParameter('project', $project, UuidType::NAME)
            ->orderBy('x.position')->addOrderBy('x.id')
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult());
    }

    public function statuses(array $ids): array
    {
        $statuses = [];
        foreach ($this->em->getRepository(Status::class)->findBy(['id' => $ids]) as $status) {
            $statuses[$status->id()->value] = $status;
        }

        return $statuses;
    }

    public function comments(Uuid $task, int $limit, ?Uuid $after): array
    {
        $query = $this->select(Comment::class)
            ->where('x.taskId = :task')->setParameter('task', $task, UuidType::NAME)
            ->orderBy('x.id')->setMaxResults($limit);
        if (null !== $after) {
            $query->andWhere('x.id > :after')->setParameter('after', $after, UuidType::NAME);
        }

        return $query->getQuery()->getResult();
    }

    /** @param class-string $class */
    private function select(string $class): QueryBuilder
    {
        return $this->em->createQueryBuilder()->select('x')->from($class, 'x');
    }

    /** @param class-string $class */
    private function one(string $class, string $field, Uuid $id): ?Uuid
    {
        $row = $this->em->createQueryBuilder()->select('x.'.$field)->from($class, 'x')
            ->where('x.id = :id')->setParameter('id', $id, UuidType::NAME)
            ->getQuery()->getOneOrNullResult();

        return $row[$field] ?? null;
    }
}
