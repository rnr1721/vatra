<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class SuspensionTest extends ProjectApiTestCase
{
    /** One forgotten check would be a leak, so this goes through every path the API has, including those that do not exist yet. */
    public function testNothingOpensForSomeoneSuspended(): void
    {
        $task = $this->task('Secret', ['assignee_id' => $this->bobId]);
        $role = $this->roles['Contributor'];
        $this->call(201, 'POST', $this->project.'/rules', $this->owner, ['name' => 'Review', 'effect' => 'approval', 'approver_role_id' => $this->roles['Owner'], 'becomes' => ['status_class' => 'done']]);
        $approval = $this->call(202, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => $task['version'], 'status_id' => $this->statuses['Done']]);
        $comment = $this->call(201, 'POST', '/tasks/'.$task['id'].'/comments', $this->bob, ['body' => 'Mine']);
        $attachment = self::json($this->handle(\Symfony\Component\HttpFoundation\Request::create('/api/v1/tasks/'.$task['id'].'/attachments?name=a.txt', 'POST', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->owner, 'CONTENT_TYPE' => 'text/plain'], content: 'x')));
        $decision = $this->call(201, 'POST', $this->project.'/decisions', $this->bob, ['what' => 'This', 'why' => 'That']);
        $field = $this->call(200, 'GET', $this->project.'/fields', $this->owner)['items'][0]['id'];
        $rule = $this->call(200, 'GET', $this->project.'/rules', $this->owner)['items'][0]['id'];
        $invitation = $this->call(201, 'POST', $this->workspace.'/invitations', $this->owner, []);
        $ids = [
            'workspace' => substr($this->workspace, 12), 'project' => substr($this->project, 10), 'task' => $task['id'], 'approval' => $approval['id'], 'comment' => $comment['id'],
            'decision' => $decision['id'], 'status' => $this->statuses['Done'], 'field' => $field, 'rule' => $rule, 'role' => $role, 'member' => $this->ownerId, 'invitation' => $invitation['id'], 'attachment' => $attachment['id'],
        ];

        $this->suspend(true);

        $checked = 0;
        foreach ($this->call(200, 'GET', '', $this->bob)['paths'] as $route) {
            [$method, $path] = [$route['method'], substr($route['path'], 7)];
            if (!str_contains($path, '{') || str_starts_with($path, '/me/')) {
                continue;
            }
            $path = preg_replace_callback('/\{(\w+)\}/', static fn (array $m): string => $ids[$m[1]] ?? self::fail('This test does not know what "'.$m[1].'" is.'), $path);
            $body = match (true) {
                !\in_array($method, ['POST', 'PUT', 'PATCH'], true) => null,
                default => self::body($route['path'], $method, $ids),
            };
            $path .= str_ends_with($path, '/attachments') && 'POST' === $method ? '?name=new.txt' : '';
            self::assertSame('suspended', $this->call(403, $method, $path, $this->bob, $body)['code'], $method.' '.$path);
            ++$checked;
        }
        self::assertGreaterThan(40, $checked);

        foreach (['/projects', '/tasks', '/tasks?search=secret', '/tasks?fields[priority][set]=true', '/approvals', '/approvals?waiting_for=me', '/decisions', '/decisions?waiting_for=me', '/inbox'] as $list) {
            if (str_contains($list, 'fields')) {
                $this->call(422, 'GET', $list, $this->bob);
            } else {
                self::assertSame([], $this->call(200, 'GET', $list, $this->bob)['items'], $list);
            }
        }
        self::assertTrue($this->call(200, 'GET', '/workspaces', $this->bob)['items'][0]['suspended']);
    }

    public function testEverythingIsThereAfterComingBack(): void
    {
        $task = $this->task('Long work', ['assignee_id' => $this->bobId]);
        $before = $this->call(200, 'GET', $this->project, $this->bob)['my_permissions'];
        $this->clear($this->bob);

        $member = $this->suspend(true, 'It answers itself');
        self::assertNotNull($member['suspended_at']);
        $this->call(201, 'POST', '/tasks/'.$task['id'].'/comments', $this->owner, ['body' => 'Where are you?', 'mentions' => [$this->bobId]]);
        self::assertSame($task['assignee'], $this->call(200, 'GET', '/tasks/'.$task['id'], $this->owner)['assignee']);
        self::assertSame([$this->bobId], $this->suspendedIn($this->project));

        self::assertNull($this->suspend(false)['suspended_at']);
        self::assertSame($before, $this->call(200, 'GET', $this->project, $this->bob)['my_permissions']);
        self::assertSame(['mentioned', 'membership'], $this->reasons($this->bob), 'What has happened meanwhile is waiting.');
        self::assertSame([], $this->suspendedIn($this->project));

        $events = $this->call(200, 'GET', $this->project.'/events?about=member&order=newest&limit=2', $this->owner)['items'];
        self::assertSame(['member.resumed', 'member.suspended'], array_column($events, 'action'));
        self::assertSame(['workspace.manager', 'It answers itself', 'Bob'], [$events[1]['permission'], $events[1]['note'], $events[1]['member']['name']]);
    }

    public function testNobodyWaitsForSomeoneSuspended(): void
    {
        $this->call(201, 'POST', $this->project.'/rules', $this->owner, ['name' => 'Review', 'effect' => 'approval', 'approver_role_id' => $this->roles['Contributor'], 'becomes' => ['status_class' => 'done']]);
        $task = $this->task('Work', ['assignee_id' => $this->bobId]);
        $asked = fn (): array => $this->call(202, 'PATCH', '/tasks/'.$task['id'], $this->owner, ['version' => $task['version'], 'status_id' => $this->statuses['Done']]);
        self::assertSame(1, $asked()['waits_for'][0]['members']);

        $this->suspend(true);

        self::assertSame(0, $asked()['waits_for'][0]['members'], 'It shows that nobody can answer now.');
        self::assertSame('assignee_suspended', $this->call(409, 'POST', $this->project.'/tasks', $this->owner, ['title' => 'New', 'assignee_id' => $this->bobId])['code']);
        $this->call(200, 'PATCH', '/tasks/'.$task['id'], $this->owner, ['version' => $task['version'], 'title' => 'Renamed', 'assignee_id' => $this->bobId]);
    }

    public function testRequestOfSomeoneSuspendedWaits(): void
    {
        $this->call(201, 'POST', $this->project.'/rules', $this->owner, ['name' => 'Review', 'effect' => 'approval', 'approver_role_id' => $this->roles['Owner'], 'becomes' => ['status_class' => 'done']]);
        $task = $this->task('Work');
        $request = $this->call(202, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => $task['version'], 'status_id' => $this->statuses['Done']]);

        $this->suspend(true);
        self::assertSame('requester_may_not', $this->call(409, 'POST', '/approvals/'.$request['id'].'/approve', $this->owner)['code']);

        $this->suspend(false);
        self::assertSame('approved', $this->call(200, 'POST', '/approvals/'.$request['id'].'/approve', $this->owner)['state']);
    }

    public function testSomeoneMustStayToLetThemBack(): void
    {
        $me = $this->workspace.'/members/'.$this->ownerId;
        self::assertSame('last_manager', $this->call(409, 'PATCH', $me, $this->owner, ['suspended' => true])['code']);
        $this->call(200, 'GET', $this->project, $this->owner);
        self::assertSame('not_a_manager', $this->call(403, 'PATCH', $me, $this->bob, ['suspended' => true])['code']);

        $this->call(200, 'PATCH', $this->workspace.'/members/'.$this->bobId, $this->owner, ['manager' => true]);
        $this->suspend(true);
        self::assertSame('last_manager', $this->call(409, 'PATCH', $me, $this->owner, ['manager' => false])['code'], 'A suspended manager manages nothing.');
        self::assertSame('suspended', $this->call(403, 'PATCH', $this->workspace.'/members/'.$this->bobId, $this->bob, ['suspended' => false])['code']);

        // The only owner of a project can be stopped as well: the project is not lost, because they can be let back.
        $this->suspend(false);
        $this->call(200, 'PATCH', $me, $this->bob, ['suspended' => true]);
        $this->call(403, 'GET', $this->project, $this->owner);
        $this->call(200, 'PATCH', $me, $this->bob, ['suspended' => false]);
        $this->call(200, 'GET', $this->project, $this->owner);
    }

    public function testNoWayAroundIt(): void
    {
        $other = $this->newProject('OPS');
        $roles = array_column($this->call(200, 'GET', $other.'/roles', $this->owner)['items'], 'id', 'name');
        $this->suspend(true);

        self::assertSame('member_suspended', $this->call(409, 'PUT', $other.'/members/'.$this->bobId, $this->owner, ['role_ids' => [$roles['Contributor']]])['code']);
        $invitation = $this->call(201, 'POST', $this->workspace.'/invitations', $this->owner, ['project_id' => substr($other, 10), 'role_ids' => [$roles['Contributor']]]);
        self::assertSame('suspended', $this->call(403, 'POST', '/invitations/accept', $this->bob, ['code' => $invitation['code']])['code']);

        // Their roles can still be changed, and it opens nothing.
        $this->call(200, 'PUT', $this->project.'/members/'.$this->bobId, $this->owner, ['role_ids' => [$this->roles['Owner']]]);
        $this->call(403, 'GET', $this->project, $this->bob);
    }

    public function testRemovingSomeoneSuspendedLeavesNothingBehind(): void
    {
        $task = $this->task('Work', ['assignee_id' => $this->bobId]);
        $this->suspend(true);

        $this->call(204, 'DELETE', $this->workspace.'/members/'.$this->bobId, $this->owner);

        self::assertNull($this->call(200, 'GET', '/tasks/'.$task['id'], $this->owner)['assignee']);
        self::assertCount(1, $this->call(200, 'GET', $this->project.'/members', $this->owner)['items']);
        $this->call(404, 'GET', $this->project, $this->bob);
    }

    public function testOtherWorkspacesDoNotNotice(): void
    {
        $this->allowCreatingWorkspaces($this->bobId);
        $own = '/workspaces/'.$this->call(201, 'POST', '/workspaces', $this->bob, ['name' => 'Own'])['id'];
        $project = '/projects/'.$this->call(201, 'POST', $own.'/projects', $this->bob, ['key' => 'OWN', 'name' => 'Own'])['id'];

        $this->suspend(true);

        $this->call(201, 'POST', $project.'/tasks', $this->bob, ['title' => 'Still here']);
        self::assertSame(['OWN'], array_column($this->call(200, 'GET', '/projects', $this->bob)['items'], 'key'));
        self::assertCount(1, $this->call(200, 'GET', '/tasks', $this->bob)['items']);
    }

    /** @return array<string, mixed> */
    private function suspend(bool $suspended, ?string $note = null): array
    {
        return $this->call(200, 'PATCH', $this->workspace.'/members/'.$this->bobId, $this->owner, ['suspended' => $suspended, 'note' => $note]);
    }

    /** @return list<string> */
    private function suspendedIn(string $project): array
    {
        $members = array_filter($this->call(200, 'GET', $project.'/members', $this->owner)['items'], static fn (array $m): bool => $m['suspended']);

        return array_values(array_map(static fn (array $m): string => $m['actor']['id'], $members));
    }

    /**
     * Enough for the request to be understood, so that the refusal is about the place and not about the body.
     *
     * @param array<string, string> $ids
     *
     * @return array<string, mixed>
     */
    private static function body(string $path, string $method, array $ids): array
    {
        $last = basename($path);

        return match (true) {
            'projects' === $last => ['key' => 'NEW', 'name' => 'New'],
            'members' === $last, 'roles' === $last && 'POST' === $method => ['name' => 'New'] + ('roles' === $last ? ['permissions' => []] : []),
            str_ends_with($path, '/members/{member}') => 'PUT' === $method ? ['role_ids' => [$ids['role']]] : ['manager' => true],
            'invitations' === $last => [],
            '{task}' === $last => ['version' => 1, 'title' => 'New'],
            'tasks' === $last => ['title' => 'New'],
            'comments' === $last, '{comment}' === $last => ['body' => 'New'],
            'decisions' === $last => ['what' => 'New', 'why' => 'New'],
            'reject' === $last => ['note' => 'No'],
            'accept' === $last, 'approve' === $last, 'cancel' === $last, 'withdraw' === $last => [],
            'statuses' === $last => ['name' => 'New', 'class' => 'done'],
            'fields' === $last => ['key' => 'new', 'name' => 'New', 'type' => 'text'],
            'rules' === $last => ['name' => 'New', 'effect' => 'deny', 'changed' => ['title']],
            default => ['name' => 'New'],
        };
    }
}
