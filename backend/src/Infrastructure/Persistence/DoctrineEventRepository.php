<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Journal\Action;
use App\Domain\Journal\Event;
use App\Domain\Journal\EventRepository;
use App\Domain\Shared\Uuid;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final readonly class DoctrineEventRepository implements EventRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function add(Event $event): void
    {
        $this->em->persist($event);
    }

    public function findMany(array $ids): array
    {
        $events = [];
        foreach ($this->em->getRepository(Event::class)->findBy(['id' => $ids]) as $event) {
            $events[$event->id()->value] = $event;
        }

        return $events;
    }

    public function ofProject(Uuid $project, ?int $after, int $limit, bool $newestFirst = false, array $about = []): array
    {
        $query = $this->read('projectId', $project, $after, $limit, $newestFirst);
        if ([] !== $about) {
            $kinds = array_filter(Action::cases(), static fn (Action $a): bool => \in_array(strstr($a->value, '.', true), $about, true));
            $query->andWhere('e.action IN (:actions)')->setParameter('actions', array_column($kinds, 'value'), ArrayParameterType::STRING);
        }

        return $query->getQuery()->getResult();
    }

    public function ofTask(Uuid $task, int $after, int $limit): array
    {
        return $this->read('taskId', $task, $after, $limit, false)->getQuery()->getResult();
    }

    public function lastOfTask(Uuid $task, int $limit): array
    {
        return $this->em->createQueryBuilder()
            ->select('e')->from(Event::class, 'e')
            ->where('e.taskId = :id AND e.action <> :comment')
            ->setParameter('id', $task, UuidType::NAME)->setParameter('comment', Action::CommentCreated->value)
            ->orderBy('e.number', 'DESC')->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    public function timeOfRecent(Uuid $task, Uuid $actor, int $back): ?\DateTimeImmutable
    {
        return $this->em->createQueryBuilder()
            ->select('e.createdAt')->from(Event::class, 'e')
            ->where('e.taskId = :task AND e.actorId = :actor')
            ->setParameter('task', $task, UuidType::NAME)->setParameter('actor', $actor, UuidType::NAME)
            ->orderBy('e.number', 'DESC')->setFirstResult($back - 1)->setMaxResults(1)
            ->getQuery()->getOneOrNullResult()['createdAt'] ?? null;
    }

    private function read(string $field, Uuid $id, ?int $after, int $limit, bool $newestFirst): QueryBuilder
    {
        $query = $this->em->createQueryBuilder()
            ->select('e')->from(Event::class, 'e')
            ->where("e.$field = :id")->setParameter('id', $id, UuidType::NAME)
            ->orderBy('e.number', $newestFirst ? 'DESC' : 'ASC')->setMaxResults($limit);

        return null === $after ? $query : $query->andWhere('e.number '.($newestFirst ? '<' : '>').' :after')->setParameter('after', $after);
    }
}
