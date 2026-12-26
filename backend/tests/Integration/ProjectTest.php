<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class ProjectTest extends ApiTestCase
{
    private string $owner;
    private string $ownerId;
    private string $workspace;
    private string $project;

    /** @var array<string, string> role name => id */
    private array $roles;

    protected function setUp(): void
    {
        parent::setUp();
        $access = $this->firstAccess();
        $this->owner = $access->token->plain;
        $this->ownerId = $access->actor->id()->value;
        $this->workspace = '/workspaces/'.$access->workspace->id()->value;
        $this->project = '/projects/'.$this->call(201, 'POST', $this->workspace.'/projects', $this->owner, ['key' => 'WEB', 'name' => 'Site'])['id'];
        $this->roles = array_column($this->call(200, 'GET', $this->project.'/roles', $this->owner)['items'], 'id', 'name');
    }

    public function testNewProjectIsReadyToUse(): void
    {
        $project = $this->call(200, 'GET', $this->project, $this->owner);

        self::assertSame(['*'], $project['my_permissions']);
        self::assertNull($project['responsible'], 'Empty is shown as empty.');
        self::assertSame(['Contributor', 'Owner'], array_keys($this->roles));
    }

    public function testKeyIsUniqueInsideOneWorkspaceOnly(): void
    {
        self::assertSame('project_key_taken', $this->call(409, 'POST', $this->workspace.'/projects', $this->owner, ['key' => 'WEB', 'name' => 'Other'])['code']);
        self::assertSame('invalid_project_key', $this->call(422, 'POST', $this->workspace.'/projects', $this->owner, ['key' => 'web', 'name' => 'Other'])['code']);

        $other = '/workspaces/'.$this->call(201, 'POST', '/workspaces', $this->owner, ['name' => 'Second'])['id'];
        $this->call(201, 'POST', $other.'/projects', $this->owner, ['key' => 'WEB', 'name' => 'Other']);
    }

    public function testChangingOneFieldKeepsTheOthers(): void
    {
        $this->call(200, 'PATCH', $this->project, $this->owner, ['description' => 'About', 'responsible' => 'ACME']);
        $project = $this->call(200, 'PATCH', $this->project, $this->owner, ['description' => null]);

        self::assertSame(['Site', null, 'ACME'], [$project['name'], $project['description'], $project['responsible']]);
        self::assertSame('unknown_field', $this->call(422, 'PATCH', $this->project, $this->owner, ['key' => 'NEW'])['code']);
    }

    public function testManagerOfTheWorkspaceDoesNotSeeForeignProjects(): void
    {
        [$bob] = $this->member('Bob', manager: true);

        self::assertSame([], $this->call(200, 'GET', $this->workspace.'/projects', $bob)['items']);
        foreach (['', '/roles', '/members'] as $path) {
            $this->call(404, 'GET', $this->project.$path, $bob);
        }
        $this->call(404, 'PATCH', $this->project, $bob, ['name' => 'Mine']);
    }

    public function testTokenAloneLeadsToMyProjects(): void
    {
        [$bob, $bobId] = $this->member('Bob');
        self::assertSame([], $this->call(200, 'GET', '/projects', $bob)['items'], 'No projects is an empty list, not an error.');

        $other = '/workspaces/'.$this->call(201, 'POST', '/workspaces', $this->owner, ['name' => 'Second'])['id'];
        $this->call(201, 'POST', $other.'/projects', $this->owner, ['key' => 'APP', 'name' => 'App']);
        $this->role('Reader', []);
        $this->role('Editor', ['project.manage']);
        $this->call(200, 'PUT', $this->project.'/members/'.$bobId, $this->owner, ['role_ids' => [$this->roles['Reader'], $this->roles['Editor']]]);

        $seen = fn (string $token): array => array_column($this->call(200, 'GET', '/projects', $token)['items'], 'my_permissions', 'key');
        self::assertSame(['WEB' => ['*'], 'APP' => ['*']], $seen($this->owner));
        self::assertSame(['WEB' => ['project.manage']], $seen($bob));
        self::assertSame($this->call(200, 'GET', $this->project, $bob), $this->call(200, 'GET', '/projects', $bob)['items'][0]);
    }

    public function testMemberWithoutPermissionsReadsButChangesNothing(): void
    {
        [$bob, $bobId] = $this->member('Bob');
        $this->role('Reader', []);
        $this->assign($bobId, 'Reader');

        self::assertSame([], $this->call(200, 'GET', $this->project, $bob)['my_permissions']);
        $this->call(200, 'GET', $this->project.'/roles', $bob);
        $this->call(200, 'GET', $this->project.'/members', $bob);
        self::assertSame('permission_required', $this->call(403, 'PATCH', $this->project, $bob, ['name' => 'Mine'])['code']);
    }

    public function testActorHasDifferentRolesInDifferentProjects(): void
    {
        [$bob, $bobId] = $this->member('Bob', manager: true);
        $this->assign($bobId, 'Contributor');
        $own = '/projects/'.$this->call(201, 'POST', $this->workspace.'/projects', $bob, ['key' => 'BOB', 'name' => 'Own'])['id'];

        self::assertSame(['decisions.propose', 'tasks.change', 'tasks.comment', 'tasks.create'], $this->call(200, 'GET', $this->project, $bob)['my_permissions']);
        self::assertSame(['*'], $this->call(200, 'GET', $own, $bob)['my_permissions']);
        self::assertSame('permission_required', $this->call(403, 'PATCH', $this->project, $bob, ['name' => 'Mine'])['code']);
    }

    public function testNobodyGivesMoreThanTheyHave(): void
    {
        $this->role('Lead', ['members.manage', 'roles.manage']);
        [$lead, $leadId] = $this->member('Lead');
        [, $bobId] = $this->member('Bob');
        $this->assign($leadId, 'Lead');
        $code = 'beyond_own_permissions';

        // To themselves, to others, through a new role and through an existing one.
        self::assertSame($code, $this->call(403, 'PUT', $this->project.'/members/'.$leadId, $lead, ['role_ids' => [$this->roles['Owner']]])['code']);
        self::assertSame($code, $this->call(403, 'PUT', $this->project.'/members/'.$bobId, $lead, ['role_ids' => [$this->roles['Owner']]])['code']);
        self::assertSame($code, $this->call(403, 'POST', $this->project.'/roles', $lead, ['name' => 'Boss', 'permissions' => ['project.manage']])['code']);
        self::assertSame($code, $this->call(403, 'PATCH', $this->project.'/roles/'.$this->roles['Lead'], $lead, ['permissions' => ['*']])['code']);
        // And does not take away from those who have more.
        self::assertSame($code, $this->call(403, 'DELETE', $this->project.'/members/'.$this->ownerId, $lead)['code']);
        self::assertSame($code, $this->call(403, 'PUT', $this->project.'/members/'.$this->ownerId, $lead, ['role_ids' => [$this->roles['Contributor']]])['code']);
        self::assertSame($code, $this->call(403, 'PATCH', $this->project.'/roles/'.$this->roles['Owner'], $lead, ['name' => 'Nobody'])['code']);

        // Within their own permissions everything works.
        $this->call(200, 'PUT', $this->project.'/members/'.$bobId, $lead, ['role_ids' => [$this->roles['Lead']]]);
        $this->call(204, 'DELETE', $this->project.'/members/'.$bobId, $lead);
    }

    public function testProjectAlwaysHasAnOwner(): void
    {
        $me = $this->project.'/members/'.$this->ownerId;

        self::assertSame('last_owner', $this->call(409, 'DELETE', $me, $this->owner)['code']);
        self::assertSame('last_owner', $this->call(409, 'PUT', $me, $this->owner, ['role_ids' => [$this->roles['Contributor']]])['code']);
        self::assertSame('last_owner', $this->call(409, 'PATCH', $this->project.'/roles/'.$this->roles['Owner'], $this->owner, ['permissions' => []])['code']);
        self::assertSame(['*'], $this->call(200, 'GET', $this->project, $this->owner)['my_permissions'], 'A refused change is not saved.');

        [, $bobId] = $this->member('Bob');
        $this->assign($bobId, 'Owner');
        $this->call(204, 'DELETE', $me, $this->owner);
        $this->call(404, 'GET', $this->project, $this->owner);
    }

    public function testOnlyMembersOfTheWorkspaceJoin(): void
    {
        [$bob, $bobId] = $this->member('Bob');
        $this->allowCreatingWorkspaces($bobId);
        $foreign = '/workspaces/'.$this->call(201, 'POST', '/workspaces', $bob, ['name' => 'Private'])['id'];
        $stranger = $this->call(201, 'POST', $foreign.'/members', $bob, ['name' => 'Stranger']);

        $this->call(404, 'PUT', $this->project.'/members/'.$stranger['actor']['id'], $this->owner, ['role_ids' => [$this->roles['Contributor']]]);
        self::assertCount(1, $this->call(200, 'GET', $this->project.'/members', $this->owner)['items']);
    }

    public function testRoleOfAnotherProjectDoesNotFit(): void
    {
        $other = '/projects/'.$this->call(201, 'POST', $this->workspace.'/projects', $this->owner, ['key' => 'APP', 'name' => 'App'])['id'];
        $foreign = $this->call(200, 'GET', $other.'/roles', $this->owner)['items'][0]['id'];

        $this->call(404, 'PUT', $this->project.'/members/'.$this->ownerId, $this->owner, ['role_ids' => [$foreign]]);
        $this->call(404, 'PATCH', $this->project.'/roles/'.$foreign, $this->owner, ['name' => 'Mine']);
        $this->call(404, 'DELETE', $this->project.'/roles/'.$foreign, $this->owner);
    }

    public function testRoleInUseIsNotDeleted(): void
    {
        [, $bobId] = $this->member('Bob');
        $this->assign($bobId, 'Contributor');
        $role = $this->project.'/roles/'.$this->roles['Contributor'];

        self::assertSame('role_in_use', $this->call(409, 'DELETE', $role, $this->owner)['code']);
        $this->call(204, 'DELETE', $this->project.'/members/'.$bobId, $this->owner);
        $this->call(204, 'DELETE', $role, $this->owner);
        self::assertCount(1, $this->call(200, 'GET', $this->project.'/roles', $this->owner)['items']);
    }

    public function testRoleIsChecked(): void
    {
        self::assertSame('unknown_permission', $this->call(422, 'POST', $this->project.'/roles', $this->owner, ['name' => 'X', 'permissions' => ['fly']])['code']);
        self::assertSame('role_name_taken', $this->call(409, 'POST', $this->project.'/roles', $this->owner, ['name' => 'owner', 'permissions' => []])['code']);
        self::assertSame('role_required', $this->call(422, 'PUT', $this->project.'/members/'.$this->ownerId, $this->owner, ['role_ids' => []])['code']);
        self::assertSame(['*', 'project.manage', 'members.manage', 'roles.manage', 'workflow.manage', 'rules.manage', 'tasks.create', 'tasks.change', 'tasks.comment', 'decisions.propose', 'decisions.accept'], array_column($this->call(200, 'GET', '/permissions', $this->owner)['items'], 'name'));
    }

    /** @return array{string, string} token and id */
    private function member(string $name, bool $manager = false): array
    {
        $member = $this->call(201, 'POST', $this->workspace.'/members', $this->owner, ['name' => $name, 'manager' => $manager]);

        return [$member['token'], $member['actor']['id']];
    }

    /** @param list<string> $permissions */
    private function role(string $name, array $permissions): void
    {
        $this->roles[$name] = $this->call(201, 'POST', $this->project.'/roles', $this->owner, ['name' => $name, 'permissions' => $permissions])['id'];
    }

    private function assign(string $actor, string $role): void
    {
        $this->call(200, 'PUT', $this->project.'/members/'.$actor, $this->owner, ['role_ids' => [$this->roles[$role]]]);
    }
}
