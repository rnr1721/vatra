<?php

declare(strict_types=1);

namespace Vatra\Assistant;

/** One project as it is now. It never looks into another one, even if the assistant takes part in both. */
final class Project
{
    /** @var array<string, mixed> */
    public readonly array $info;

    /** @var array<string, list<array<string, mixed>>> */
    private array $lists = [];

    public function __construct(private readonly Vatra $vatra, public readonly string $id)
    {
        $this->info = $vatra->call('GET', $this->path());
    }

    public function path(string $rest = ''): string
    {
        return '/projects/'.$this->id.$rest;
    }

    /** @return list<array<string, mixed>> statuses, fields, roles, members or rules */
    public function all(string $what): array
    {
        return $this->lists[$what] ??= $this->vatra->call('GET', $this->path('/'.$what))['items'];
    }

    /** @return list<string>|null null for someone who is not a member */
    public function permissionsOf(string $actor): ?array
    {
        foreach ($this->all('members') as $member) {
            if ($member['actor']['id'] === $actor) {
                $roles = array_filter($this->all('roles'), static fn (array $r): bool => \in_array($r['id'], $member['role_ids'], true));

                return array_values(array_unique(array_merge(...array_column($roles, 'permissions'))));
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function taskByNumber(int $number): ?array
    {
        return $this->vatra->call('GET', $this->path('/tasks?number='.$number))['items'][0] ?? null;
    }

    public function hasTask(string $id): bool
    {
        try {
            return $this->vatra->call('GET', '/tasks/'.$id)['project_id'] === $this->id;
        } catch (Refusal $refusal) {
            return $refusal->isTemporary() ? throw $refusal : false;
        }
    }

    /** What stands behind an id, in words. */
    public function nameOf(string $id): ?string
    {
        foreach (['statuses', 'fields', 'roles', 'rules'] as $what) {
            foreach ($this->all($what) as $item) {
                if ($item['id'] === $id) {
                    return $item['name'];
                }
            }
        }
        foreach ($this->all('members') as $member) {
            if ($member['actor']['id'] === $id) {
                return $member['actor']['name'];
            }
        }

        return null;
    }
}
