<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

final class InvitationTest extends ProjectApiTestCase
{
    public function testNewcomerGetsATokenThatNobodyElseSees(): void
    {
        $invitation = $this->invite(['note' => 'For Rita']);
        self::assertStringStartsWith('vatra_invite_', $invitation['code']);
        $open = $this->call(200, 'GET', $this->workspace.'/invitations', $this->owner)['items'];
        self::assertSame([['For Rita', false]], array_map(static fn (array $i): array => [$i['note'], isset($i['code'])], $open));

        $joined = self::json($this->request('POST', '/api/v1/invitations/accept', null, ['code' => $invitation['code'], 'name' => 'Rita', 'label' => 'agent']));
        self::assertSame(['Main', 'Rita', false], [$joined['workspace']['name'], $joined['actor']['name'], $joined['manager']]);
        self::assertSame('Rita', $this->call(200, 'GET', '/me', $joined['token'])['name']);
        self::assertSame([], $this->call(200, 'GET', $this->workspace.'/invitations', $this->owner)['items']);

        $again = $this->request('POST', '/api/v1/invitations/accept', null, ['code' => $invitation['code'], 'name' => 'Eve']);
        self::assertSame([409, 'invitation_closed'], [$again->getStatusCode(), self::json($again)['code']]);
        $rows = json_encode($this->service(Connection::class)->fetchAllAssociative('SELECT * FROM invitation'), \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($invitation['code'], $rows);
    }

    public function testExistingParticipantJoinsAsThemselves(): void
    {
        $second = '/workspaces/'.$this->call(201, 'POST', '/workspaces', $this->owner, ['name' => 'Second'])['id'];
        $code = $this->call(201, 'POST', $second.'/invitations', $this->owner, ['manager' => true])['code'];

        $joined = $this->call(201, 'POST', '/invitations/accept', $this->bob, ['code' => $code]);
        self::assertSame([$this->bobId, true, null], [$joined['actor']['id'], $joined['manager'], $joined['token']]);
        self::assertSame(['Main' => false, 'Second' => true], array_column($this->call(200, 'GET', '/workspaces', $this->bob)['items'], 'manager', 'name'));

        $code = $this->invite()['code'];
        self::assertSame('already_a_member', $this->call(409, 'POST', '/invitations/accept', $this->bob, ['code' => $code])['code']);
        self::assertCount(1, $this->call(200, 'GET', $this->workspace.'/invitations', $this->owner)['items'], 'The invitation is not wasted.');
        $this->call(401, 'POST', '/invitations/accept', 'vatra_wrong', ['code' => $code]);
    }

    public function testInvitationLeadsRightIntoAProject(): void
    {
        $body = ['project_id' => substr($this->project, 10), 'role_ids' => [$this->roles['Contributor']]];
        $code = $this->invite($body)['code'];
        $look = self::json($this->request('POST', '/api/v1/invitations/look', null, ['code' => $code]));
        self::assertSame(['Zoë', 'Main', 'WEB', ['Contributor']], [$look['invited_by']['name'], $look['workspace']['name'], $look['project']['name'], $look['roles']]);
        self::assertStringNotContainsString($this->ownerId, json_encode($look, \JSON_THROW_ON_ERROR));

        $joined = self::json($this->request('POST', '/api/v1/invitations/accept', null, ['code' => $code, 'name' => 'Rita']));
        self::assertSame('WEB', $joined['project']['name']);
        $mine = $this->call(200, 'GET', '/projects', $joined['token'])['items'];
        self::assertSame(['WEB'], array_column($mine, 'name'));
        self::assertContains('tasks.create', $mine[0]['my_permissions']);
        $event = $this->events($this->project)[\count($this->events($this->project)) - 1];
        self::assertSame(['member.added', $this->ownerId, $joined['actor']['id'], 'members.manage'], [$event['action'], $event['actor']['id'], $event['subject_id'], $event['permission']]);
        self::assertSame(['membership'], array_column($this->call(200, 'GET', '/inbox', $joined['token'])['items'], 'reason'));
        self::assertSame('invitation_closed', self::json($this->request('POST', '/api/v1/invitations/look', null, ['code' => $code]))['code']);

        // Someone who is in the workspace but not in the project yet
        [$guest] = $this->join('Guest', null);
        $joined = $this->call(201, 'POST', '/invitations/accept', $guest, ['code' => $this->invite($body)['code']]);
        self::assertSame(['WEB', null], [$joined['project']['name'], $joined['token']]);
        self::assertSame('already_a_member', $this->call(409, 'POST', '/invitations/accept', $guest, ['code' => $this->invite($body)['code']])['code']);
    }

    public function testInvitationGivesNoMoreThanWhoeverInvitesHas(): void
    {
        $project = substr($this->project, 10);
        $path = $this->workspace.'/invitations';
        $this->call(200, 'PATCH', $this->workspace.'/members/'.$this->bobId, $this->owner, ['manager' => true]);
        $wanted = ['project_id' => $project, 'role_ids' => [$this->roles['Contributor']]];
        self::assertSame('permission_required', $this->call(403, 'POST', $path, $this->bob, $wanted)['code']);

        $inviter = $this->call(201, 'POST', $this->project.'/roles', $this->owner, ['name' => 'Inviter', 'permissions' => ['members.manage']])['id'];
        $this->call(200, 'PUT', $this->project.'/members/'.$this->bobId, $this->owner, ['role_ids' => [$inviter, $this->roles['Contributor']]]);
        self::assertSame('beyond_own_permissions', $this->call(403, 'POST', $path, $this->bob, ['project_id' => $project, 'role_ids' => [$this->roles['Owner']]])['code']);
        $reviewer = $this->call(201, 'POST', $this->project.'/roles', $this->owner, ['name' => 'Reviewer', 'permissions' => []])['id'];
        $this->call(201, 'POST', $this->project.'/rules', $this->owner, ['name' => 'Review', 'effect' => 'approval', 'approver_role_id' => $reviewer, 'becomes' => ['status_class' => 'done']]);
        self::assertSame('approver_role', $this->call(403, 'POST', $path, $this->bob, ['project_id' => $project, 'role_ids' => [$reviewer]])['code']);

        // The word of whoever invited holds only while they could still say it.
        $code = $this->call(201, 'POST', $path, $this->bob, $wanted)['code'];
        $this->call(200, 'PUT', $this->project.'/members/'.$this->bobId, $this->owner, ['role_ids' => [$this->roles['Contributor']]]);
        foreach (['look' => ['code' => $code], 'accept' => ['code' => $code, 'name' => 'Eve']] as $action => $body) {
            $answer = $this->request('POST', '/api/v1/invitations/'.$action, null, $body);
            self::assertSame([409, 'invitation_not_valid'], [$answer->getStatusCode(), self::json($answer)['code']], $action);
        }
        self::assertNotContains('Eve', array_column(array_column($this->call(200, 'GET', $this->workspace.'/members', $this->owner)['items'], 'actor'), 'name'), 'Nobody comes in halfway.');

        self::assertSame('invalid_invitation', $this->call(422, 'POST', $path, $this->owner, ['project_id' => $project])['code']);
        self::assertSame('invalid_invitation', $this->call(422, 'POST', $path, $this->owner, ['role_ids' => [$reviewer]])['code']);
        $second = '/workspaces/'.$this->call(201, 'POST', '/workspaces', $this->owner, ['name' => 'Second'])['id'];
        $this->call(404, 'POST', $second.'/invitations', $this->owner, $wanted);
    }

    public function testInvitationStopsWorking(): void
    {
        $accept = fn (string $code): array => self::json($this->request('POST', '/api/v1/invitations/accept', null, ['code' => $code, 'name' => 'Eve']));

        $revoked = $this->invite();
        $this->call(204, 'DELETE', $this->workspace.'/invitations/'.$revoked['id'], $this->owner);
        self::assertSame('invitation_closed', $accept($revoked['code'])['code']);

        $expired = $this->invite();
        $this->service(Connection::class)->executeStatement("UPDATE invitation SET expires_at = '2026-01-01 00:00:00'");
        self::assertSame('invitation_closed', $accept($expired['code'])['code']);

        $this->call(200, 'PATCH', $this->workspace.'/members/'.$this->bobId, $this->owner, ['manager' => true]);
        $orphan = $this->invite([], $this->bob);
        $this->call(200, 'PATCH', $this->workspace.'/members/'.$this->bobId, $this->owner, ['manager' => false]);
        self::assertSame('invitation_not_valid', $accept($orphan['code'])['code'], 'It holds while whoever invited is a manager.');
        $works = static fn (array $list): array => array_column($list['items'], 'works', 'id');
        self::assertSame([$orphan['id'] => false], $works($this->call(200, 'GET', $this->workspace.'/invitations', $this->owner)), 'Managers see it and can revoke it.');
        $this->call(200, 'PATCH', $this->workspace.'/members/'.$this->bobId, $this->owner, ['manager' => true]);
        self::assertSame([$orphan['id'] => true], $works($this->call(200, 'GET', $this->workspace.'/invitations', $this->owner)));
        $this->call(204, 'DELETE', $this->workspace.'/invitations/'.$orphan['id'], $this->owner);
        $this->call(200, 'PATCH', $this->workspace.'/members/'.$this->bobId, $this->owner, ['manager' => false]);

        self::assertSame('not_found', $accept('vatra_invite_nonsense')['code']);
        self::assertCount(2, $this->call(200, 'GET', $this->workspace.'/members', $this->owner)['items']);
    }

    public function testOnlyManagersInvite(): void
    {
        $path = $this->workspace.'/invitations';
        $id = $this->invite()['id'];
        self::assertSame('not_a_manager', $this->call(403, 'POST', $path, $this->bob, [])['code']);
        self::assertSame('not_a_manager', $this->call(403, 'GET', $path, $this->bob)['code']);
        self::assertSame('not_a_manager', $this->call(403, 'DELETE', $path.'/'.$id, $this->bob)['code']);
        foreach ([0, 31] as $days) {
            self::assertSame('invalid_expiry', $this->call(422, 'POST', $path, $this->owner, ['expires_in_days' => $days])['code']);
        }
        self::assertSame('field_required', self::json($this->request('POST', '/api/v1/invitations/accept', null, ['code' => 'x']))['code']);

        $second = '/workspaces/'.$this->call(201, 'POST', '/workspaces', $this->owner, ['name' => 'Second'])['id'];
        $this->call(404, 'DELETE', $second.'/invitations/'.$id, $this->owner);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function invite(array $body = [], ?string $token = null): array
    {
        return $this->call(201, 'POST', $this->workspace.'/invitations', $token ?? $this->owner, $body);
    }
}
