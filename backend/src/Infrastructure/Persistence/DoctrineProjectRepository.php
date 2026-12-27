<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Project\Membership;
use App\Domain\Project\PermissionSet;
use App\Domain\Project\Project;
use App\Domain\Project\ProjectAccess;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Project\Role;
use App\Domain\Shared\Uuid;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

final readonly class DoctrineProjectRepository implements ProjectRepository
{
    public function __construct(private EntityManagerInterface $em, private RowLock $rowLock)
    {
    }

    public function add(Project $project): void
    {
        $this->em->persist($project);
    }

    public function addRole(Role $role): void
    {
        $this->em->persist($role);
    }

    public function removeRole(Role $role): void
    {
        $this->em->remove($role);
    }

    public function addMember(Membership $member): void
    {
        $this->em->persist($member);
    }

    public function removeMember(Membership $member): void
    {
        $this->em->remove($member);
    }

    public function find(Uuid $id): ?Project
    {
        return $this->em->find(Project::class, $id);
    }

    public function keys(array $ids): array
    {
        $keys = [];
        foreach ($this->em->getRepository(Project::class)->findBy(['id' => $ids]) as $project) {
            $keys[$project->id()->value] = $project->key();
        }

        return $keys;
    }

    public function membersAmong(Uuid $project, array $actors): array
    {
        $rows = $this->em->createQueryBuilder()->select('m.actorId')->from(Membership::class, 'm')
            ->where('m.projectId = :project AND m.actorId IN (:actors)')
            ->setParameter('project', $project, UuidType::NAME)
            ->setParameter('actors', array_map(strval(...), $actors), ArrayParameterType::STRING)
            ->getQuery()->getResult();

        return array_map(static fn (array $row): string => $row['actorId']->value, $rows);
    }

    public function keyExists(Uuid $workspace, string $key): bool
    {
        return $this->em->getRepository(Project::class)->count(['workspaceId' => $workspace, 'key' => $key]) > 0;
    }

    public function lock(Uuid $id): void
    {
        $this->rowLock->take('project', $id);
        // The project may have been read before the lock, and its counters must be current.
        $known = $this->em->getUnitOfWork()->tryGetById(['id' => $id], Project::class);
        if ($known instanceof Project) {
            $this->em->refresh($known);
        }
    }

    public function team(Uuid $id): ProjectTeam
    {
        return new ProjectTeam($id, $this->ofProject(Role::class, $id, 'name'), $this->ofProject(Membership::class, $id, 'actorId'));
    }

    public function ofActor(Uuid $actor, ?Uuid $workspace = null): array
    {
        $query = $this->em->createQueryBuilder()
            ->select('p')->from(Project::class, 'p')
            ->join(Membership::class, 'm', 'WITH', 'm.projectId = p.id AND m.suspended = false')
            ->where('m.actorId = :actor')->setParameter('actor', $actor, UuidType::NAME)
            ->orderBy('p.id');
        if (null !== $workspace) {
            $query->andWhere('p.workspaceId = :workspace')->setParameter('workspace', $workspace, UuidType::NAME);
        }

        // The number of queries does not depend on the number of projects.
        $permissions = $this->permissionsByProject($actor);

        return array_map(
            static fn (Project $p): ProjectAccess => new ProjectAccess($p, PermissionSet::of($permissions[$p->id()->value] ?? [])),
            $query->getQuery()->getResult(),
        );
    }

    public function withMember(Uuid $actor, Uuid $workspace): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')->from(Project::class, 'p')
            ->join(Membership::class, 'm', 'WITH', 'm.projectId = p.id')
            ->where('m.actorId = :actor AND p.workspaceId = :workspace')
            ->setParameter('actor', $actor, UuidType::NAME)->setParameter('workspace', $workspace, UuidType::NAME)
            ->orderBy('p.id')
            ->getQuery()->getResult();
    }

    /** @return array<string, list<string>> project id => permissions from all roles of the actor */
    private function permissionsByProject(Uuid $actor): array
    {
        $held = [];
        $members = $this->em->createQueryBuilder()
            ->select('m')->from(Membership::class, 'm')
            ->where('m.actorId = :actor')->setParameter('actor', $actor, UuidType::NAME)
            ->getQuery()->getResult();
        foreach ($members as $member) {
            foreach ($member->roleIds() as $role) {
                $held[(string) $role] = true;
            }
        }

        $roles = $this->em->createQueryBuilder()
            ->select('r')->from(Role::class, 'r')
            ->join(Membership::class, 'm', 'WITH', 'm.projectId = r.projectId')
            ->where('m.actorId = :actor')->setParameter('actor', $actor, UuidType::NAME)
            ->getQuery()->getResult();
        $permissions = [];
        foreach ($roles as $role) {
            if (isset($held[$role->id()->value])) {
                $project = $role->projectId()->value;
                $permissions[$project] = [...$permissions[$project] ?? [], ...$role->permissions()->values];
            }
        }

        return $permissions;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function ofProject(string $class, Uuid $id, string $order): array
    {
        return $this->em->createQueryBuilder()
            ->select('x')->from($class, 'x')
            ->where('x.projectId = :id')->setParameter('id', $id, UuidType::NAME)
            ->orderBy('x.'.$order)
            // After taking the lock we need the current state, not what was read before it.
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult();
    }
}
