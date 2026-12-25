<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class WorkspaceTest extends ApiTestCase
{
    private string $owner;
    private string $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $access = $this->firstAccess();
        $this->owner = $access->token->plain;
        $this->workspace = '/workspaces/'.$access->workspace->id()->value;
    }

    public function testSetupGivesAWorkspaceToStartIn(): void
    {
        $list = $this->call(200, 'GET', '/workspaces', $this->owner)['items'];

        self::assertSame(['Main'], array_column($list, 'name'));
    }

    public function testNewMemberGetsAWorkingToken(): void
    {
        $member = $this->call(201, 'POST', $this->workspace.'/members', $this->owner, ['name' => 'Bob', 'label' => 'human']);

        self::assertFalse($member['manager']);
        self::assertSame('Bob', $this->call(200, 'GET', '/me', $member['token'])['name']);
        self::assertCount(2, $this->call(200, 'GET', $this->workspace.'/members', $member['token'])['items']);
    }

    public function testMemberWhoIsNotAManagerChangesNothing(): void
    {
        $member = $this->call(201, 'POST', $this->workspace.'/members', $this->owner, ['name' => 'Bob']);
        $path = $this->workspace.'/members/'.$member['actor']['id'];

        self::assertSame('not_a_manager', $this->call(403, 'POST', $this->workspace.'/members', $member['token'], ['name' => 'Eve'])['code']);
        self::assertSame('not_a_manager', $this->call(403, 'PATCH', $path, $member['token'], ['manager' => true])['code']);
        $this->call(403, 'PATCH', $this->workspace, $member['token'], ['name' => 'Mine']);
        $this->call(403, 'POST', $this->workspace.'/projects', $member['token'], ['key' => 'WEB', 'name' => 'Site']);
    }

    public function testOutsiderCannotTellThatWorkspaceExists(): void
    {
        $member = $this->call(201, 'POST', $this->workspace.'/members', $this->owner, ['name' => 'Bob']);
        $this->allowCreatingWorkspaces($member['actor']['id']);
        $foreign = '/workspaces/'.$this->call(201, 'POST', '/workspaces', $member['token'], ['name' => 'Private'])['id'];

        $real = $this->call(404, 'GET', $foreign, $this->owner);
        $made = $this->call(404, 'GET', '/workspaces/01900000-0000-7000-8000-000000000001', $this->owner);
        self::assertSame($made, $real);
        $this->call(404, 'GET', $foreign.'/members', $this->owner);
        $this->call(404, 'GET', $foreign.'/projects', $this->owner);
        $this->call(404, 'POST', $foreign.'/members', $this->owner, ['name' => 'Spy']);
    }

    public function testOnlyThoseAllowedByTheServerCreateWorkspaces(): void
    {
        $member = $this->call(201, 'POST', $this->workspace.'/members', $this->owner, ['name' => 'Bob', 'manager' => true]);
        self::assertFalse($this->call(200, 'GET', '/me', $member['token'])['can_create_workspaces'], 'Managing a workspace is not enough.');
        self::assertSame('workspace_creation_not_allowed', $this->call(403, 'POST', '/workspaces', $member['token'], ['name' => 'Rogue'])['code']);

        $this->allowCreatingWorkspaces($member['actor']['id']);
        self::assertTrue($this->call(200, 'GET', '/me', $member['token'])['can_create_workspaces']);
        $this->call(201, 'POST', '/workspaces', $member['token'], ['name' => 'Allowed']);
    }

    public function testLastManagerStaysUntilSomeoneElseIsOne(): void
    {
        $me = $this->workspace.'/members/'.$this->call(200, 'GET', '/me', $this->owner)['id'];
        $bob = $this->call(201, 'POST', $this->workspace.'/members', $this->owner, ['name' => 'Bob']);

        self::assertSame('last_manager', $this->call(409, 'DELETE', $me, $this->owner)['code']);
        self::assertSame('last_manager', $this->call(409, 'PATCH', $me, $this->owner, ['manager' => false])['code']);
        $members = $this->call(200, 'GET', $this->workspace.'/members', $this->owner)['items'];
        self::assertSame(['Zoë'], array_column(array_column(array_filter($members, static fn (array $m): bool => $m['manager']), 'actor'), 'name'), 'A refused change is not saved.');

        $this->call(200, 'PATCH', $this->workspace.'/members/'.$bob['actor']['id'], $this->owner, ['manager' => true]);
        $this->call(204, 'DELETE', $me, $this->owner);
        $this->call(404, 'GET', $this->workspace, $this->owner);
    }

    public function testLeavingAWorkspaceMeansLeavingItsProjects(): void
    {
        $project = '/projects/'.$this->call(201, 'POST', $this->workspace.'/projects', $this->owner, ['key' => 'WEB', 'name' => 'Site'])['id'];
        $bob = $this->call(201, 'POST', $this->workspace.'/members', $this->owner, ['name' => 'Bob']);
        $roles = array_column($this->call(200, 'GET', $project.'/roles', $this->owner)['items'], 'id', 'name');
        $this->call(200, 'PUT', $project.'/members/'.$bob['actor']['id'], $this->owner, ['role_ids' => [$roles['Contributor']]]);
        $this->call(200, 'GET', $project, $bob['token']);

        $this->call(204, 'DELETE', $this->workspace.'/members/'.$bob['actor']['id'], $this->owner);

        $this->call(404, 'GET', $project, $bob['token']);
        self::assertCount(1, $this->call(200, 'GET', $project.'/members', $this->owner)['items']);
    }

    public function testOnlyOwnerOfAProjectCannotLeaveTheWorkspace(): void
    {
        $this->call(201, 'POST', $this->workspace.'/projects', $this->owner, ['key' => 'WEB', 'name' => 'Site']);
        $this->call(201, 'POST', $this->workspace.'/members', $this->owner, ['name' => 'Bob', 'manager' => true]);
        $me = $this->workspace.'/members/'.$this->call(200, 'GET', '/me', $this->owner)['id'];

        $problem = $this->call(409, 'DELETE', $me, $this->owner);
        self::assertSame('last_owner', $problem['code']);
        self::assertStringContainsString('WEB', $problem['detail']);
    }

    public function testMistakesInTheRequestAreExplained(): void
    {
        $path = $this->workspace.'/members';

        self::assertStringContainsString('Allowed: name, label, manager', $this->call(422, 'POST', $path, $this->owner, ['nmae' => 'Bob'])['detail']);
        self::assertSame('field_required', $this->call(422, 'POST', $path, $this->owner, [])['code']);
        self::assertSame('invalid_field', $this->call(422, 'POST', $path, $this->owner, ['name' => 5])['code']);
        self::assertSame('invalid_field', $this->call(422, 'POST', $path, $this->owner, ['name' => 'Bob', 'manager' => 'yes'])['code']);
        self::assertSame('invalid_json', $this->call(422, 'POST', $path, $this->owner)['code']);
        $this->call(404, 'GET', '/workspaces/not-an-id', $this->owner);
    }
}
