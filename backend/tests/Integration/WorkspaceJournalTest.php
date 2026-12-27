<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class WorkspaceJournalTest extends ProjectApiTestCase
{
    public function testItTellsWhoLetWhomInAndWhoHasPower(): void
    {
        $this->call(200, 'PATCH', $this->workspace, $this->owner, ['name' => 'Home']);
        $this->call(200, 'PATCH', $this->workspace, $this->owner, ['name' => 'Home']);
        $bob = $this->workspace.'/members/'.$this->bobId;
        $this->call(200, 'PATCH', $bob, $this->owner, ['manager' => true, 'note' => 'While I am away']);
        $this->call(200, 'PATCH', $bob, $this->owner, ['manager' => true]);
        $this->call(200, 'PATCH', $bob, $this->owner, ['suspended' => true, 'note' => 'Lost laptop']);
        $this->call(200, 'PATCH', $bob, $this->owner, ['suspended' => false]);
        $this->call(204, 'DELETE', $bob, $this->owner);

        $events = $this->journal();
        self::assertSame(range(1, 7), array_column($events, 'number'), 'What changes nothing is not written.');
        self::assertSame(['workspace.created', 'member.added', 'workspace.changed', 'member.changed', 'member.suspended', 'member.resumed', 'member.removed'], array_column($events, 'action'));
        self::assertSame(['from' => 'Main', 'to' => 'Home'], $events[2]['changes']['name']);
        self::assertSame([['manager' => ['from' => false, 'to' => true]], 'While I am away'], [$events[3]['changes'], $events[3]['note']]);
        self::assertSame('Bob', $events[6]['member']['name'], 'They are in no list any more, and still have a name.');

        $page = $this->call(200, 'GET', $this->workspace.'/events?order=newest&limit=2', $this->owner);
        self::assertSame([[7, 6], 6], [array_column($page['items'], 'number'), $page['next']]);
        self::assertSame([5, 4], array_column($this->call(200, 'GET', $this->workspace.'/events?order=newest&limit=2&after=6', $this->owner)['items'], 'number'));
        self::assertSame([7], array_column($this->call(200, 'GET', $this->workspace.'/events?after=6', $this->owner)['items'], 'number'));
    }

    public function testInvitationsLeaveATraceWithoutTheCode(): void
    {
        $lost = $this->call(201, 'POST', $this->workspace.'/invitations', $this->owner, ['note' => 'Lost']);
        $this->call(204, 'DELETE', $this->workspace.'/invitations/'.$lost['id'], $this->owner);
        $invitation = $this->call(201, 'POST', $this->workspace.'/invitations', $this->owner, ['note' => 'For Rita', 'project_id' => substr($this->project, 10), 'role_ids' => [$this->roles['Contributor']]]);
        $rita = self::json($this->request('POST', '/api/v1/invitations/accept', null, ['code' => $invitation['code'], 'name' => 'Rita']))['actor']['id'];

        $events = \array_slice($this->journal(), -5);
        self::assertSame(['invitation.created', 'invitation.revoked', 'invitation.created', 'invitation.used', 'member.added'], array_column($events, 'action'));
        self::assertSame([$invitation['id'], $rita], [$events[3]['subject_id'], $events[3]['actor']['id']]);
        self::assertStringNotContainsString($invitation['code'], json_encode($events, \JSON_THROW_ON_ERROR));
    }

    public function testOnlyManagersReadIt(): void
    {
        self::assertSame('not_a_manager', $this->call(403, 'GET', $this->workspace.'/events', $this->bob)['code']);
        [$stranger] = $this->join('Stranger', null);
        $this->allowCreatingWorkspaces($this->bobId);
        $foreign = '/workspaces/'.$this->call(201, 'POST', '/workspaces', $this->bob, ['name' => 'Private'])['id'];
        $this->call(404, 'GET', $foreign.'/events', $stranger);
    }

    public function testJournalOfAProjectShowsOnlyWhatIsAskedFor(): void
    {
        $this->task('Noise');
        $this->call(200, 'PUT', $this->project.'/members/'.$this->bobId, $this->owner, ['role_ids' => [$this->roles['Owner']]]);

        $power = $this->call(200, 'GET', $this->project.'/events?about=member,role,rule', $this->owner)['items'];
        self::assertSame(['member.added', 'member.changed'], array_column($power, 'action'));
        self::assertSame(['from' => ['Contributor'], 'to' => ['Owner']], $power[1]['changes']['roles']);
        self::assertSame('invalid_parameter', $this->call(422, 'GET', $this->project.'/events?about=members', $this->owner)['code']);
        self::assertSame('invalid_parameter', $this->call(422, 'GET', $this->project.'/events?order=up', $this->owner)['code']);
    }

    /** @return list<array<string, mixed>> */
    private function journal(): array
    {
        return $this->events($this->workspace);
    }
}
