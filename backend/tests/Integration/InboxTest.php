<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class InboxTest extends ProjectApiTestCase
{
    public function testAssignedTaskWaitsUntilItIsDealtWith(): void
    {
        $this->clear($this->bob);
        $task = $this->task('For Bob', ['assignee_id' => $this->bobId]);

        $inbox = $this->call(200, 'GET', '/inbox', $this->bob);
        self::assertSame([1, 'assigned', 'WEB-1', 'Zoë'], [$inbox['unread'], $inbox['items'][0]['reason'], $inbox['items'][0]['task']['key'], $inbox['items'][0]['event']['actor']['name']]);
        self::assertSame($this->events('/tasks/'.$task['id'])[0], $inbox['items'][0]['event'], 'It is the same event as in the journal.');
        self::assertSame($inbox, $this->call(200, 'GET', '/inbox', $this->bob), 'Looking is not reading.');

        $read = ['ids' => [$inbox['items'][0]['id']]];
        $this->call(200, 'POST', '/inbox/read', $this->owner, $read);
        self::assertSame(['assigned'], $this->reasons($this->bob), 'Nobody reads for others.');
        self::assertSame(0, $this->call(200, 'POST', '/inbox/read', $this->bob, $read)['unread']);
        $this->call(200, 'POST', '/inbox/read', $this->bob, $read);
        self::assertSame([], $this->reasons($this->bob));
        self::assertSame([], $this->reasons($this->owner), 'Nobody is told of what they have done themselves.');
    }

    public function testWhoHearsOfATask(): void
    {
        [$rita, $ritaId] = $this->join('Rita', 'Contributor');
        $task = $this->task('Shared', ['assignee_id' => $this->bobId], $rita);
        $this->clear($this->bob, $rita, $this->owner);

        $task = $this->changeTask($task, ['title' => 'Renamed']);
        self::assertSame([['task_changed'], []], [$this->reasons($this->bob), $this->reasons($rita)], 'The creator does not care about every detail,');
        $task = $this->changeTask($task, ['status_id' => $this->statuses['Done']], $this->bob);
        self::assertSame(['task_changed'], $this->reasons($rita), 'but about the status.');
        $this->clear($this->bob, $rita);

        $this->changeTask($task, ['assignee_id' => $ritaId]);
        self::assertSame([['unassigned'], ['assigned']], [$this->reasons($this->bob), $this->reasons($rita)]);
    }

    public function testCommentsReachThoseWhoTalkAndThoseWhoAreNamed(): void
    {
        [$rita, $ritaId] = $this->join('Rita', 'Contributor');
        [, $eveId] = $this->join('Eve', null);
        $path = '/tasks/'.$this->task('Talk')['id'].'/comments';
        $this->call(201, 'POST', $path, $this->bob, ['body' => 'First']);
        $this->clear($this->bob, $rita, $this->owner);

        $this->call(201, 'POST', $path, $this->owner, ['body' => 'Rita, look', 'mentions' => [$ritaId]]);
        self::assertSame([['commented'], ['mentioned'], []], [$this->reasons($this->bob), $this->reasons($rita), $this->reasons($this->owner)]);
        self::assertSame('mention_not_a_member', $this->call(422, 'POST', $path, $this->owner, ['body' => 'x', 'mentions' => [$eveId]])['code']);
    }

    public function testRequestLeavesTheInboxOnceItIsAnswered(): void
    {
        $this->roles['Reviewer'] = $this->call(201, 'POST', $this->project.'/roles', $this->owner, ['name' => 'Reviewer', 'permissions' => []])['id'];
        [$rita] = $this->join('Rita', 'Reviewer');
        [$sam] = $this->join('Sam', 'Reviewer');
        $this->call(201, 'POST', $this->project.'/rules', $this->owner, ['name' => 'Gate', 'effect' => 'approval', 'approver_role_id' => $this->roles['Reviewer'], 'becomes' => ['status_class' => 'done']]);
        $task = $this->task('Gated', [], $this->bob);
        $this->clear($this->bob, $rita, $sam);
        $request = $this->call(202, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => 1, 'status_id' => $this->statuses['Done']]);
        self::assertSame([['approval_needed'], ['approval_needed'], []], [$this->reasons($rita), $this->reasons($sam), $this->reasons($this->bob)]);

        $this->call(200, 'POST', '/approvals/'.$request['id'].'/approve', $rita);
        self::assertSame([[], [], ['approval_answered']], [$this->reasons($rita), $this->reasons($sam), $this->reasons($this->bob)], 'Sam must not run to a closed door.');
    }

    public function testDecisions(): void
    {
        $task = $this->task('Choose', ['assignee_id' => $this->bobId]);
        [$rita] = $this->join('Rita', 'Contributor');
        $this->clear($this->bob, $rita, $this->owner);
        $propose = fn (array $more, string $token): string => $this->call(201, 'POST', $this->project.'/decisions', $token, $more + ['what' => 'x', 'why' => 'y', 'task_id' => $task['id']])['id'];

        $decision = $propose([], $rita);
        self::assertSame(['decision_needed'], $this->reasons($this->owner));
        $this->call(200, 'POST', '/decisions/'.$decision.'/accept', $this->owner);
        self::assertSame([[], ['decision_answered'], ['decision_made']], [$this->reasons($this->owner), $this->reasons($rita), $this->reasons($this->bob)]);

        $this->clear($this->bob);
        $propose(['accept' => true], $this->owner);
        self::assertSame(['decision_made'], $this->reasons($this->bob));
    }

    public function testMembershipAndLeaving(): void
    {
        self::assertSame(['membership'], $this->reasons($this->bob));
        $this->call(200, 'PUT', $this->project.'/members/'.$this->bobId, $this->owner, ['role_ids' => [$this->roles['Owner']]]);
        self::assertSame(['membership', 'membership'], $this->reasons($this->bob));

        $this->call(204, 'DELETE', $this->project.'/members/'.$this->bobId, $this->owner);
        self::assertSame(['items' => [], 'next' => null, 'unread' => 0], $this->call(200, 'GET', '/inbox', $this->bob), 'What happens there is no longer their business.');
        $this->call(404, 'GET', '/inbox?project='.basename($this->project), $this->bob);
        $this->call(200, 'PUT', $this->project.'/members/'.$this->bobId, $this->owner, ['role_ids' => [$this->roles['Contributor']]]);
        self::assertSame(['membership'], $this->reasons($this->bob), 'Old news does not come back.');
    }

    public function testPagesAndProjects(): void
    {
        $this->clear($this->bob);
        foreach (['A', 'B', 'C'] as $title) {
            $this->task($title, ['assignee_id' => $this->bobId]);
        }
        $first = $this->call(200, 'GET', '/inbox?limit=2', $this->bob);
        $rest = $this->call(200, 'GET', '/inbox?limit=2&after='.$first['next'], $this->bob);
        self::assertSame([['A', 'B'], ['C'], 3, null], [
            array_column(array_column($first['items'], 'task'), 'title'), array_column(array_column($rest['items'], 'task'), 'title'), $first['unread'], $rest['next'],
        ]);
        $this->call(422, 'POST', '/inbox/read', $this->bob, ['ids' => []]);
        $this->call(422, 'POST', '/inbox/read', $this->bob, ['ids' => ['x']]);
    }

    /** @return list<string> */
    private function reasons(string $token): array
    {
        return array_column($this->call(200, 'GET', '/inbox?limit=200', $token)['items'], 'reason');
    }

    private function clear(string ...$tokens): void
    {
        foreach ($tokens as $token) {
            $ids = array_column($this->call(200, 'GET', '/inbox?limit=200', $token)['items'], 'id');
            if ([] !== $ids) {
                $this->call(200, 'POST', '/inbox/read', $token, ['ids' => $ids]);
            }
        }
    }
}
