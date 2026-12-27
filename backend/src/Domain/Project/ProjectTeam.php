<?php

declare(strict_types=1);

namespace App\Domain\Project;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Workspace\WorkspaceMember;

/**
 * Members and roles of one project and the rules about them:
 *
 * - nobody gives, changes or takes away more than they have themselves;
 * - at least one member always holds every permission.
 */
final class ProjectTeam
{
    /** @var array<string, Role> */
    private array $roles = [];

    /** @var array<string, Membership> */
    private array $members = [];

    /**
     * @param iterable<Role>       $roles
     * @param iterable<Membership> $members
     */
    public function __construct(private readonly Uuid $projectId, iterable $roles, iterable $members)
    {
        foreach ($roles as $role) {
            $this->roles[$role->id()->value] = $role;
        }
        foreach ($members as $member) {
            $this->members[$member->actorId()->value] = $member;
        }
    }

    public function projectId(): Uuid
    {
        return $this->projectId;
    }

    /** @return list<Role> */
    public function roles(): array
    {
        return array_values($this->roles);
    }

    /** @return list<Membership> */
    public function members(): array
    {
        return array_values($this->members);
    }

    public function find(Uuid $actor): ?Membership
    {
        return $this->members[$actor->value] ?? null;
    }

    /** How many members have the role. A rule may wait for the word of a role that nobody has. */
    public function holders(Uuid $role): int
    {
        return \count(array_filter($this->members(), fn (Membership $m): bool => $this->hasRole($m->actorId(), $role)));
    }

    /** Whether the word of this actor counts as the word of the role now. The word of someone suspended does not. */
    public function hasRole(Uuid $actor, Uuid $role): bool
    {
        $member = $this->find($actor);

        return null !== $member && !$member->isSuspended() && $member->hasRole($role);
    }

    /**
     * For the journal: a role may be renamed or deleted later.
     *
     * @return list<string>
     */
    public function roleNames(Membership $member): array
    {
        $names = array_map(fn (Uuid $id): string => $this->role($id)->name(), $member->roleIds());
        sort($names);

        return $names;
    }

    /**
     * What an actor may do now. Everything anyone does or reads in a project comes through here.
     * To outsiders neither the project nor anything in it exists.
     *
     * @param string $what what they were looking for
     */
    public function permissionsOf(Uuid $actor, string $what = 'Project'): PermissionSet
    {
        $member = $this->find($actor) ?? throw DomainError::notFound($what);

        return $member->isSuspended() ? throw WorkspaceMember::closed() : $this->union($member->roleIds());
    }

    public function require(Uuid $actor, Permission $permission): PermissionSet
    {
        $permissions = $this->permissionsOf($actor);
        if (!$permissions->has($permission)) {
            throw DomainError::forbidden('permission_required', \sprintf('This needs the permission "%s".', $permission->value));
        }

        return $permissions;
    }

    /**
     * Adds a member or replaces the roles of an existing one.
     *
     * @param list<Uuid> $roleIds
     */
    public function assign(Uuid $by, Uuid $target, array $roleIds, \DateTimeImmutable $now): Membership
    {
        $this->assertMayGive($by, $roleIds);
        $own = $this->permissionsOf($by);

        $member = $this->find($target);
        if (null === $member) {
            return $this->members[$target->value] = new Membership($this->projectId, $target, $roleIds, $now);
        }
        $this->assertCovers($own, $this->union($member->roleIds()));
        $member->setRoles($roleIds);
        $this->assertOwned();

        return $member;
    }

    /** @param list<Uuid> $roleIds */
    public function assertMayGive(Uuid $by, array $roleIds): void
    {
        $own = $this->require($by, Permission::ManageMembers);
        if ([] === $roleIds) {
            throw new DomainError('role_required', 'A member needs at least one role.');
        }
        $this->assertCovers($own, $this->union($roleIds));
    }

    /** Anyone may leave. Removing others takes a permission. */
    public function remove(Uuid $by, Uuid $target): Membership
    {
        $this->permissionsOf($by);
        $member = $this->find($target) ?? throw DomainError::notFound('Member');
        if (!$by->equals($target)) {
            $this->assertCovers($this->require($by, Permission::ManageMembers), $this->union($member->roleIds()));
        }

        return $this->drop($member);
    }

    /** Used when an actor leaves the whole workspace: the decision is already made there. */
    public function drop(Membership $member): Membership
    {
        unset($this->members[$member->actorId()->value]);
        $this->assertOwned();

        return $member;
    }

    public function addRole(Uuid $by, Uuid $id, string $name, PermissionSet $permissions): Role
    {
        $this->assertCovers($this->require($by, Permission::ManageRoles), $permissions);
        $role = new Role($id, $this->projectId, $name, $permissions);
        $this->assertNameIsFree($role);

        return $this->roles[$id->value] = $role;
    }

    public function changeRole(Uuid $by, Uuid $id, ?string $name, ?PermissionSet $permissions): Role
    {
        $own = $this->require($by, Permission::ManageRoles);
        $role = $this->role($id);
        $this->assertCovers($own, $role->permissions());
        $this->assertCovers($own, $permissions ?? $role->permissions());
        $role->change($name ?? $role->name(), $permissions ?? $role->permissions());
        $this->assertNameIsFree($role);
        $this->assertOwned();

        return $role;
    }

    public function removeRole(Uuid $by, Uuid $id): Role
    {
        $own = $this->require($by, Permission::ManageRoles);
        $role = $this->role($id);
        $this->assertCovers($own, $role->permissions());
        foreach ($this->members as $member) {
            if (\in_array($id->value, array_map(strval(...), $member->roleIds()), true)) {
                throw DomainError::conflict('role_in_use', 'Some members still have this role. Give them another one first.');
            }
        }
        unset($this->roles[$id->value]);

        return $role;
    }

    public function role(Uuid $id): Role
    {
        return $this->roles[$id->value] ?? throw DomainError::notFound('Role');
    }

    /** @param list<Uuid> $roleIds */
    private function union(array $roleIds): PermissionSet
    {
        return array_reduce(
            $roleIds,
            fn (PermissionSet $sum, Uuid $id): PermissionSet => $sum->plus($this->role($id)->permissions()),
            PermissionSet::of([]),
        );
    }

    private function assertCovers(PermissionSet $own, PermissionSet $needed): void
    {
        if (!$own->covers($needed)) {
            throw DomainError::forbidden('beyond_own_permissions', 'You cannot give, change or take away permissions that you do not have yourself.');
        }
    }

    private function assertNameIsFree(Role $role): void
    {
        foreach ($this->roles as $other) {
            if ($other !== $role && mb_strtolower($other->name()) === mb_strtolower($role->name())) {
                throw DomainError::conflict('role_name_taken', 'The project already has a role with this name.');
            }
        }
    }

    private function assertOwned(): void
    {
        foreach ($this->members as $member) {
            if ($this->union($member->roleIds())->isAll()) {
                return;
            }
        }

        throw DomainError::conflict('last_owner', 'At least one member must hold every permission. Hand them over first.');
    }
}
