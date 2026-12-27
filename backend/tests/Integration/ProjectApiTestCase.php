<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/** A project with an owner and Bob, an ordinary contributor. */
abstract class ProjectApiTestCase extends ApiTestCase
{
    protected string $owner;
    protected string $ownerId;
    protected string $bob;
    protected string $bobId;
    protected string $workspace;
    protected string $project;

    /** @var array<string, string> role name => id */
    protected array $roles;

    /** @var array<string, string> status name => id */
    protected array $statuses;

    protected function setUp(): void
    {
        parent::setUp();
        $access = $this->firstAccess();
        $this->owner = $access->token->plain;
        $this->ownerId = $access->actor->id()->value;
        $this->workspace = '/workspaces/'.$access->workspace->id()->value;
        $this->project = $this->newProject('WEB');
        $this->roles = array_column($this->call(200, 'GET', $this->project.'/roles', $this->owner)['items'], 'id', 'name');
        $this->statuses = array_column($this->call(200, 'GET', $this->project.'/statuses', $this->owner)['items'], 'id', 'name');
        [$this->bob, $this->bobId] = $this->join('Bob', 'Contributor');
    }

    protected function newProject(string $key): string
    {
        return '/projects/'.$this->call(201, 'POST', $this->workspace.'/projects', $this->owner, ['key' => $key, 'name' => $key])['id'];
    }

    /** @return array{string, string} token and id */
    protected function join(string $name, ?string $role): array
    {
        $member = $this->call(201, 'POST', $this->workspace.'/members', $this->owner, ['name' => $name]);
        if (null !== $role) {
            $this->call(200, 'PUT', $this->project.'/members/'.$member['actor']['id'], $this->owner, ['role_ids' => [$this->roles[$role]]]);
        }

        return [$member['token'], $member['actor']['id']];
    }

    /**
     * @param array<string, mixed> $more
     *
     * @return array<string, mixed>
     */
    protected function task(string $title, array $more = [], ?string $token = null): array
    {
        return $this->call(201, 'POST', $this->project.'/tasks', $token ?? $this->owner, ['title' => $title] + $more);
    }

    /**
     * @param array<string, mixed> $task
     * @param array<string, mixed> $change
     *
     * @return array<string, mixed>
     */
    protected function changeTask(array $task, array $change, ?string $token = null): array
    {
        return $this->call(200, 'PATCH', '/tasks/'.$task['id'], $token ?? $this->owner, ['version' => $task['version']] + $change);
    }

    /** @return list<array<string, mixed>> */
    protected function events(string $path): array
    {
        return $this->call(200, 'GET', $path.'/events?limit=200', $this->owner)['items'];
    }

    /** @return list<string> */
    protected function reasons(string $token): array
    {
        return array_column($this->call(200, 'GET', '/inbox?limit=200', $token)['items'], 'reason');
    }

    protected function clear(string ...$tokens): void
    {
        foreach ($tokens as $token) {
            $ids = array_column($this->call(200, 'GET', '/inbox?limit=200', $token)['items'], 'id');
            if ([] !== $ids) {
                $this->call(200, 'POST', '/inbox/read', $token, ['ids' => $ids]);
            }
        }
    }
}
