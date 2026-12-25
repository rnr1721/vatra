<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Actor\Actor;
use App\Domain\Project\Membership;
use App\Domain\Project\Project;
use App\Domain\Project\ProjectAccess;
use App\Domain\Project\Role;
use App\Domain\Workspace\Workspace;
use App\Domain\Workspace\WorkspaceMember;

/** How the core looks from the outside. One place, so the same thing is always described the same way. */
final class View
{
    /** @return array<string, mixed> */
    public static function actor(Actor $actor): array
    {
        return [
            'id' => $actor->id()->value,
            'name' => $actor->name(),
            'label' => $actor->label(),
            'created_at' => self::time($actor->createdAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function workspace(Workspace $workspace): array
    {
        return [
            'id' => $workspace->id()->value,
            'name' => $workspace->name(),
            'created_at' => self::time($workspace->createdAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function workspaceMember(WorkspaceMember $member, Actor $actor): array
    {
        return [
            'actor' => self::shortActor($actor),
            'manager' => $member->isManager(),
            'joined_at' => self::time($member->createdAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function project(Project $project): array
    {
        return [
            'id' => $project->id()->value,
            'workspace_id' => $project->workspaceId()->value,
            'key' => $project->key(),
            'name' => $project->name(),
            'description' => $project->description(),
            'responsible' => $project->responsible(),
            'created_at' => self::time($project->createdAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function projectAccess(ProjectAccess $access): array
    {
        return [...self::project($access->project), 'my_permissions' => $access->permissions->values];
    }

    /** @return array<string, mixed> */
    public static function role(Role $role): array
    {
        return [
            'id' => $role->id()->value,
            'name' => $role->name(),
            'permissions' => $role->permissions()->values,
        ];
    }

    /** @return array<string, mixed> */
    public static function projectMember(Membership $member, Actor $actor): array
    {
        return [
            'actor' => self::shortActor($actor),
            'role_ids' => array_map(strval(...), $member->roleIds()),
            'joined_at' => self::time($member->createdAt()),
        ];
    }

    /**
     * Lists are wrapped in an object, so paging can be added later without breaking clients.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return array{items: list<array<string, mixed>>}
     */
    public static function items(array $items): array
    {
        return ['items' => $items];
    }

    /** @return array<string, mixed> */
    private static function shortActor(Actor $actor): array
    {
        return ['id' => $actor->id()->value, 'name' => $actor->name(), 'label' => $actor->label()];
    }

    private static function time(\DateTimeImmutable $time): string
    {
        return $time->format(\DATE_ATOM);
    }
}
