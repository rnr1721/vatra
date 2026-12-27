<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Project\Membership;
use App\Domain\Project\Project;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Comment;
use App\Domain\Task\Field;
use App\Domain\Task\FieldCondition;
use App\Domain\Task\FieldSet;
use App\Domain\Task\FieldType;
use App\Domain\Task\FieldValue;
use App\Domain\Task\Status;
use App\Domain\Task\StatusClass;
use App\Domain\Task\Task;
use App\Domain\Task\TaskFilter;
use App\Domain\Task\TaskRepository;
use App\Domain\Task\Workflow;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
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
        // Written at once: values of its fields refer to it. Doing it for every value would make bulk changes slow.
        $this->em->persist($task);
        $this->em->flush();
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

    public function findMany(array $ids): array
    {
        return $this->em->getRepository(Task::class)->findBy(['id' => $ids]);
    }

    public function findComment(Uuid $id): ?Comment
    {
        return $this->select(Comment::class)->where('x.id = :id')->setParameter('id', $id, UuidType::NAME)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    public function matching(TaskFilter $filter, array $conditions): array
    {
        $query = $this->select(Task::class)
            ->join(Membership::class, 'm', 'WITH', 'm.projectId = x.projectId AND m.actorId = :me AND m.suspended = false')
            ->setParameter('me', $filter->visibleTo, UuidType::NAME)
            ->orderBy('x.id', $filter->newestFirst ? 'DESC' : 'ASC')->setMaxResults($filter->limit);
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
        foreach ($filter->words as $i => $word) {
            $found = [
                "x.searchText LIKE :word$i ESCAPE '!'",
                \sprintf("x.id IN (SELECT c%1\$d.taskId FROM %2\$s c%1\$d WHERE c%1\$d.searchText LIKE :word%1\$d ESCAPE '!')", $i, Comment::class),
            ];
            $query->setParameter("word$i", '%'.strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']).'%');
            if (1 === preg_match('/^([a-z][a-z0-9]{1,9})-(\d{1,9})$/D', $word, $key)) {
                $found[] = \sprintf('(x.number = :number%1$d AND x.projectId IN (SELECT p%1$d.id FROM %2$s p%1$d WHERE p%1$d.key = :key%1$d))', $i, Project::class);
                $query->setParameter("number$i", (int) $key[2])->setParameter("key$i", strtoupper($key[1]));
            }
            $query->andWhere($query->expr()->orX(...$found));
        }
        if (null !== $filter->after) {
            $query->andWhere('x.id '.($filter->newestFirst ? '<' : '>').' :after')->setParameter('after', $filter->after, UuidType::NAME);
        }

        foreach ($conditions as $i => $group) {
            $query->andWhere($query->expr()->orX(...array_map(
                fn (FieldCondition $condition, int $j): string => $this->condition($query, $condition, "{$i}_{$j}"),
                $group,
                array_keys($group),
            )));
        }

        return $query->getQuery()->getResult();
    }

    private function condition(QueryBuilder $query, FieldCondition $condition, string $n): string
    {
        $dql = \sprintf('SELECT v%1$s.taskId FROM %2$s v%1$s WHERE v%1$s.fieldId IN (:fields%1$s)', $n, FieldValue::class);
        $query->setParameter('fields'.$n, array_map(strval(...), $condition->fields), ArrayParameterType::STRING);
        foreach (['equals' => '=', 'from' => '>=', 'to' => '<='] as $side => $sign) {
            $value = $condition->$side;
            if (null !== $value) {
                $dql .= \sprintf(' AND v%s.%s %s :%s%s', $n, \is_string($value) ? 'text' : 'number', $sign, $side, $n);
                $query->setParameter($side.$n, \is_string($value) ? $value : (float) $value, \is_string($value) ? Types::STRING : Types::FLOAT);
            }
        }

        // The list of fitting tasks is found once by an index. Asking about every task separately grows as a square in SQLite.
        return $condition->isSet ? 'x.id IN ('.$dql.')' : \sprintf('NOT EXISTS (%s AND v%s.taskId = x.id)', $dql, $n);
    }

    public function hasStatus(Uuid $status): bool
    {
        return [] !== $this->em->createQueryBuilder()->select('x.id')->from(Task::class, 'x')
            ->where('x.statusId = :status')->setParameter('status', $status, UuidType::NAME)->setMaxResults(1)
            ->getQuery()->getResult();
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

    public function addField(Field $field): void
    {
        $this->em->persist($field);
    }

    public function removeField(Field $field): void
    {
        $this->em->getConnection()->delete('task_field_value', ['field_id' => $field->id()->value]);
        $this->em->remove($field);
    }

    public function fieldSet(Uuid $project): FieldSet
    {
        return new FieldSet($project, $this->select(Field::class)
            ->where('x.projectId = :project')->setParameter('project', $project, UuidType::NAME)
            ->orderBy('x.position')->addOrderBy('x.id')
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult());
    }

    public function fieldsOf(array $projects): array
    {
        $fields = [];
        foreach ($this->em->getRepository(Field::class)->findBy(['projectId' => array_values(array_unique($projects))], ['position' => 'ASC', 'id' => 'ASC']) as $field) {
            $fields[$field->projectId()->value][] = $field;
        }

        return $fields;
    }

    public function fieldsNamed(string $key, Uuid $visibleTo): array
    {
        return $this->select(Field::class)
            ->join(Membership::class, 'm', 'WITH', 'm.projectId = x.projectId AND m.actorId = :me AND m.suspended = false')
            ->setParameter('me', $visibleTo, UuidType::NAME)
            ->where('x.key = :key')->setParameter('key', $key)
            ->getQuery()->getResult();
    }

    public function values(array $tasks): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('v.taskId', 'v.fieldId', 'v.text', 'v.number', 'f.type')->from(FieldValue::class, 'v')
            ->join(Field::class, 'f', 'WITH', 'f.id = v.fieldId')
            ->where('v.taskId IN (:tasks)')->setParameter('tasks', array_map(strval(...), $tasks), ArrayParameterType::STRING)
            ->orderBy('v.position')
            ->getQuery()->getResult();
        $values = [];
        foreach ($rows as $row) {
            $value = &$values[$row['taskId']->value][$row['fieldId']->value];
            match ($row['type']) {
                FieldType::Tags => $value[] = $row['text'],
                FieldType::Number => $value = Field::number($row['number']),
                default => $value = $row['text'],
            };
            unset($value);
        }

        return $values;
    }

    public function setValue(Uuid $task, Field $field, string|int|float|array|null $value): void
    {
        $connection = $this->em->getConnection();
        $row = ['task_id' => $task->value, 'field_id' => $field->id()->value];
        $connection->delete('task_field_value', $row);
        foreach (null === $value ? [] : (array) $value as $position => $item) {
            $connection->insert('task_field_value', $row + ['sort_order' => $position, \is_string($item) ? 'text_value' : 'number_value' => $item]);
        }
    }

    public function withValue(Field $field, ?string $value): array
    {
        $query = $this->select(Task::class)->orderBy('x.id');
        $query->where($this->condition($query, new FieldCondition([$field->id()], $value), 'f'));

        return $query->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult();
    }

    public function commentersOf(Uuid $task): array
    {
        return array_column($this->em->createQueryBuilder()->select('DISTINCT x.authorId')->from(Comment::class, 'x')
            ->where('x.taskId = :task')->setParameter('task', $task, UuidType::NAME)
            ->getQuery()->getResult(), 'authorId');
    }

    public function lastComments(Uuid $task, int $limit): array
    {
        return $this->select(Comment::class)
            ->where('x.taskId = :task')->setParameter('task', $task, UuidType::NAME)
            ->orderBy('x.id', 'DESC')->setMaxResults($limit)
            ->getQuery()->getResult();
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
