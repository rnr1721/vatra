<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Component\HttpFoundation\Response;

final class RuleTest extends ProjectApiTestCase
{
    private string $rita;
    private string $ritaId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->addRole('Reviewer', []);
        [$this->rita, $this->ritaId] = $this->join('Rita', 'Reviewer');
    }

    public function testApprovedChangeHappensAtOnceExactlyAsAsked(): void
    {
        $this->rule(['becomes' => ['status_class' => 'done']]);
        $task = $this->task('Ship it');
        $task = $this->changeTask($task, ['status_id' => $this->statuses['In progress']], $this->bob);

        $request = $this->call(202, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => 2, 'status_id' => $this->statuses['Done'], 'fields' => ['estimate' => 5], 'note' => 'All checked.']);
        self::assertSame(['pending', 'WEB-1', 'Bob', 'All checked.'], [$request['state'], $request['task']['key'], $request['requested_by']['name'], $request['note']]);
        self::assertSame(['Reviewer' => 1], array_column($request['waits_for'], 'members', 'role'));
        self::assertSame($task, $this->call(200, 'GET', '/tasks/'.$task['id'], $this->owner), 'Nothing has changed yet.');
        self::assertSame([$request], $this->call(200, 'GET', '/approvals?waiting_for=me', $this->rita)['items']);
        self::assertSame([], $this->call(200, 'GET', '/approvals?waiting_for=me', $this->bob)['items']);

        $done = $this->call(200, 'POST', '/approvals/'.$request['id'].'/approve', $this->rita, ['note' => 'Fine.']);
        self::assertSame(['approved', [], 'Rita', 'Fine.'], [$done['state'], $done['waits_for'], $done['answers'][0]['actor']['name'], $done['answers'][0]['note']]);

        $task = $this->call(200, 'GET', '/tasks/'.$task['id'], $this->bob);
        self::assertSame(['done', 5, 3], [$task['status']['class'], $task['fields']['estimate'], $task['version']]);
        [$asked, $approved, $changed] = \array_slice($this->events('/tasks/'.$task['id']), -3);
        self::assertSame(['approval.requested', 'approval.approved', 'task.changed'], [$asked['action'], $approved['action'], $changed['action']]);
        self::assertSame(['Bob', 'Rita', 'Bob'], [$asked['actor']['name'], $approved['actor']['name'], $changed['actor']['name']]);
        self::assertSame([$request['id'], 'All checked.'], [$changed['approval_id'], $changed['note']]);

        self::assertSame('approval_closed', $this->call(409, 'POST', '/approvals/'.$request['id'].'/approve', $this->rita)['code'], 'It works once.');
    }

    public function testRejectionNeedsAReasonAndChangesNothing(): void
    {
        $this->rule(['becomes' => ['status_class' => 'done']]);
        [$task, $request] = $this->ask();

        $this->call(422, 'POST', '/approvals/'.$request['id'].'/reject', $this->rita, []);
        $this->call(422, 'POST', '/approvals/'.$request['id'].'/reject', $this->rita, ['note' => ' ']);
        $answer = $this->call(200, 'POST', '/approvals/'.$request['id'].'/reject', $this->rita, ['note' => 'No tests.']);
        self::assertSame(['rejected', false, 'No tests.'], [$answer['state'], $answer['answers'][0]['approved'], $answer['answers'][0]['note']]);
        self::assertSame($task, $this->call(200, 'GET', '/tasks/'.$task['id'], $this->bob));

        self::assertNotSame($request['id'], $this->finish($task, 202)['id'], 'After a refusal one may ask anew.');
    }

    public function testChangedTaskMakesTheRequestOutdated(): void
    {
        $this->rule(['becomes' => ['status_class' => 'done']]);
        [$task, $request] = $this->ask();
        $this->changeTask($task, ['title' => 'Something else entirely']);

        self::assertSame('outdated', $this->call(200, 'GET', '/approvals/'.$request['id'], $this->bob)['state']);
        self::assertSame('approval_outdated', $this->call(409, 'POST', '/approvals/'.$request['id'].'/approve', $this->rita)['code']);
        self::assertSame([], $this->call(200, 'GET', '/approvals?waiting_for=me', $this->rita)['items']);
        self::assertSame([], $this->call(200, 'GET', '/approvals?state=pending', $this->rita)['items']);
        self::assertCount(1, $this->call(200, 'GET', '/approvals?state=outdated&task='.$task['id'], $this->rita)['items']);
    }

    /** Whoever asked was told to wait for an answer, so silence would hold them forever. */
    public function testWhoeverAskedHearsThatNobodyWillAnswer(): void
    {
        $this->rule(['becomes' => ['status_class' => 'done']]);
        $this->clear($this->bob, $this->rita);
        [$task] = $this->ask();
        self::assertSame(['approval_needed'], $this->reasons($this->rita));

        $task = $this->changeTask($task, ['title' => 'A typo']);
        self::assertSame([['approval_lapsed'], []], [$this->reasons($this->bob), $this->reasons($this->rita)], 'And Rita must not run to a closed door.');
        $task = $this->changeTask($task, ['title' => 'One more']);
        self::assertSame(['approval_lapsed'], $this->reasons($this->bob), 'It is said once.');

        $this->clear($this->bob);
        $this->finish($task, 202);
        $this->changeTask($task, ['title' => 'My own'], $this->bob);
        self::assertSame([[], []], [$this->reasons($this->bob), $this->reasons($this->rita)], 'Bob knows what he has done himself.');
    }

    public function testApprovedRequestIsAnsweredAndTheOtherOneLapses(): void
    {
        $this->rule(['becomes' => ['status_class' => 'done']]);
        [$ann] = $this->join('Ann', 'Contributor');
        [$task, $request] = $this->ask();
        $this->finish($task, 202, $ann);
        $this->clear($this->bob, $ann, $this->rita);

        $this->call(200, 'POST', '/approvals/'.$request['id'].'/approve', $this->rita);
        self::assertSame([['approval_answered'], ['approval_lapsed'], []], [$this->reasons($this->bob), $this->reasons($ann), $this->reasons($this->rita)]);
    }

    public function testChangedRulesSetRequestsFree(): void
    {
        $rule = $this->rule(['becomes' => ['status_class' => 'done']]);
        $this->clear($this->bob, $this->rita);
        $this->ask();
        $this->call(200, 'PATCH', $rule, $this->owner, ['name' => 'Another name']);
        self::assertSame([[], ['approval_needed']], [$this->reasons($this->bob), $this->reasons($this->rita)]);
        $this->call(200, 'PATCH', $rule, $this->owner, ['by_role_ids' => [$this->roles['Reviewer']]]);
        self::assertSame([['approval_lapsed'], []], [$this->reasons($this->bob), $this->reasons($this->rita)]);

        $rule = $this->rule(['becomes' => ['status_class' => 'done']]);
        $this->ask();
        $this->clear($this->bob);
        $this->call(204, 'DELETE', $rule, $this->owner);
        self::assertSame([['approval_lapsed'], []], [$this->reasons($this->bob), $this->reasons($this->rita)]);
    }

    /** What a task cannot do alone, a crowd of tasks cannot do either. */
    public function testMassChangesAreNoWayAroundARule(): void
    {
        $this->addRole('Flow', ['workflow.manage']);
        [$flo] = $this->join('Flo', 'Flow');
        $this->rule(['becomes' => ['status_class' => 'done']]);
        $this->rule(['name' => 'Fire', 'effect' => 'deny', 'approver_role_id' => null, 'becomes' => ['fields' => ['priority' => 'Urgent']]]);
        $task = $this->task('Sneaky', ['status_id' => $this->statuses['In progress'], 'fields' => ['priority' => 'High']]);
        $status = $this->project.'/statuses/'.$this->statuses['In progress'];
        $fields = array_column($this->call(200, 'GET', $this->project.'/fields', $flo)['items'], null, 'key');
        $options = array_values(array_diff($fields['priority']['options'], ['High']));

        $refusal = $this->call(403, 'DELETE', $status.'?replace_with='.$this->statuses['Done'], $flo);
        self::assertSame('approval_needed', $refusal['code']);
        self::assertStringContainsString('Gate', $refusal['detail']);
        self::assertSame('approval_needed', $this->call(403, 'PATCH', $status, $flo, ['class' => 'done'])['code']);
        self::assertSame('denied_by_rule', $this->call(403, 'PATCH', $this->project.'/fields/'.$fields['priority']['id'], $flo, ['options' => $options, 'replace_options' => ['High' => 'Urgent']])['code']);
        self::assertSame($task, $this->call(200, 'GET', '/tasks/'.$task['id'], $flo));

        $this->call(200, 'PATCH', $status, $flo, ['name' => 'Doing', 'position' => 0]);
        $this->call(204, 'DELETE', $status.'?replace_with='.$this->statuses['To do'], $flo);
        $empty = $this->call(201, 'POST', $this->project.'/statuses', $flo, ['name' => 'Empty', 'class' => 'in_progress'])['id'];
        $this->call(200, 'PATCH', $this->project.'/statuses/'.$empty, $flo, ['class' => 'done']);
    }

    public function testAskingTwiceForTheSameGivesOneRequest(): void
    {
        $this->rule(['becomes' => ['status_class' => 'done']]);
        [$task, $request] = $this->ask();

        self::assertSame($request, $this->finish($task, 202));
        self::assertCount(1, $this->call(200, 'GET', '/approvals', $this->bob)['items']);
        self::assertSame('cancelled', $this->call(200, 'POST', '/approvals/'.$request['id'].'/cancel', $this->bob)['state']);
    }

    /** Holding every permission is not an exception, and nobody approves themselves unless the rule says so. */
    public function testNobodyIsAboveARule(): void
    {
        $rule = $this->rule(['becomes' => ['status_class' => 'done']]);
        $this->call(200, 'PUT', $this->project.'/members/'.$this->ownerId, $this->owner, ['role_ids' => [$this->roles['Owner'], $this->roles['Reviewer']]]);
        $request = $this->finish($this->task('Mine'), 202, $this->owner);

        self::assertSame('own_request', $this->call(403, 'POST', '/approvals/'.$request['id'].'/approve', $this->owner)['code']);
        self::assertSame('not_an_approver', $this->call(403, 'POST', '/approvals/'.$request['id'].'/approve', $this->bob)['code']);
        self::assertSame('not_the_requester', $this->call(403, 'POST', '/approvals/'.$request['id'].'/cancel', $this->rita)['code']);

        $this->call(200, 'PATCH', $rule, $this->owner, ['own_approval' => true]);
        $this->finish($this->task('Mine too'), 200, $this->owner);
        $this->finish($this->task('Not his'), 202, $this->bob);
    }

    public function testRuleMayConcernOnlySomeRoles(): void
    {
        $this->rule(['becomes' => ['status_class' => 'done'], 'by_role_ids' => [$this->roles['Contributor']]]);

        $this->finish($this->task('By owner'), 200, $this->owner);
        $this->finish($this->task('By Bob'), 202, $this->bob);
    }

    public function testTaskCannotBeBornBehindARule(): void
    {
        $this->rule(['becomes' => ['fields' => ['priority' => 'urgent']]]);

        self::assertSame('approval_needed', $this->call(403, 'POST', $this->project.'/tasks', $this->bob, ['title' => 'x', 'fields' => ['priority' => 'Urgent']])['code']);
        $task = $this->task('Calm', ['fields' => ['priority' => 'High']], $this->bob);
        $this->call(202, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => 1, 'fields' => ['priority' => 'Urgent']]);
        $this->changeTask($task, ['fields' => ['estimate' => 1]], $this->bob);
    }

    public function testDenialAndReactionToAnyChangeOfAField(): void
    {
        $this->rule(['effect' => 'deny', 'approver_role_id' => null, 'changed' => ['fields.due_date', 'assignee_id'], 'by_role_ids' => [$this->roles['Contributor']]]);
        $task = $this->task('Fixed', [], $this->bob);

        foreach ([['fields' => ['due_date' => '2027-01-01']], ['assignee_id' => $this->bobId]] as $change) {
            $refusal = $this->call(403, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => 1] + $change);
            self::assertSame('denied_by_rule', $refusal['code']);
            self::assertStringContainsString('Gate', $refusal['detail'], 'The refusal names the rule.');
        }
        $task = $this->changeTask($task, ['title' => 'Still free'], $this->bob);
        $this->changeTask($task, ['fields' => ['due_date' => '2027-01-01']], $this->owner);
    }

    public function testTwoRulesNeedTwoWords(): void
    {
        $this->addRole('Security', []);
        [$sam] = $this->join('Sam', 'Security');
        $this->rule(['becomes' => ['status_class' => 'done']]);
        $this->rule(['name' => 'Security', 'approver_role_id' => $this->roles['Security'], 'changed' => ['*']]);
        [$task, $request] = $this->ask();
        self::assertCount(2, $request['waits_for']);

        $half = $this->call(200, 'POST', '/approvals/'.$request['id'].'/approve', $this->rita);
        self::assertSame(['pending', ['Security']], [$half['state'], array_column($half['waits_for'], 'role')]);
        self::assertSame(1, $this->call(200, 'GET', '/tasks/'.$task['id'], $this->bob)['version']);
        $this->call(403, 'POST', '/approvals/'.$request['id'].'/approve', $this->rita);

        // Rita loses the role before the second word, so hers does not count any more.
        $this->call(200, 'PUT', $this->project.'/members/'.$this->ritaId, $this->owner, ['role_ids' => [$this->roles['Contributor']]]);
        self::assertSame(['Reviewer'], array_column($this->call(200, 'POST', '/approvals/'.$request['id'].'/approve', $sam)['waits_for'], 'role'));
        $this->call(200, 'PUT', $this->project.'/members/'.$this->ritaId, $this->owner, ['role_ids' => [$this->roles['Reviewer']]]);
        self::assertSame(2, \count($this->call(200, 'GET', '/approvals/'.$request['id'], $this->bob)['answers']));
    }

    public function testApproverIsAppointedOnlyByThoseWhoMayDecide(): void
    {
        $this->addRole('Lead', ['members.manage']);
        [$lead, $leadId] = $this->join('Lee', 'Lead');
        $give = ['role_ids' => [$this->roles['Lead'], $this->roles['Reviewer']]];
        $this->rule(['becomes' => ['status_class' => 'done']]);

        self::assertSame('approver_role', $this->call(403, 'PUT', $this->project.'/members/'.$leadId, $lead, $give)['code'], 'Otherwise a manager of members could approve anything.');
        $this->call(200, 'PUT', $this->project.'/members/'.$leadId, $this->owner, $give);
        [, $new] = $this->join('New', null);
        $this->call(200, 'PUT', $this->project.'/members/'.$new, $lead, ['role_ids' => [$this->roles['Reviewer']]]);
    }

    public function testRequesterWhoLeftCannotChangeAnythingLater(): void
    {
        $this->rule(['becomes' => ['status_class' => 'done']]);
        [, $request] = $this->ask();
        $this->call(204, 'DELETE', $this->project.'/members/'.$this->bobId, $this->owner);

        self::assertSame('requester_may_not', $this->call(409, 'POST', '/approvals/'.$request['id'].'/approve', $this->rita)['code']);
        $this->call(200, 'POST', '/approvals/'.$request['id'].'/reject', $this->rita, ['note' => 'He left.']);
    }

    public function testDeletedRuleNoLongerHoldsAnyone(): void
    {
        $rule = $this->rule(['becomes' => ['status_class' => 'done']]);
        [$task, $request] = $this->ask();
        $this->call(204, 'DELETE', $rule, $this->owner);

        self::assertSame('approval_not_needed', $this->call(409, 'POST', '/approvals/'.$request['id'].'/approve', $this->rita)['code']);
        $this->finish($task, 200);
        self::assertSame('outdated', $this->call(200, 'GET', '/approvals/'.$request['id'], $this->bob)['state']);
    }

    /** A rule that points to something deleted would quietly stop protecting. */
    public function testWhatARuleRefersToStays(): void
    {
        $fields = array_column($this->call(200, 'GET', $this->project.'/fields', $this->owner)['items'], 'id', 'key');
        $this->rule(['becomes' => ['status_id' => $this->statuses['In progress'], 'fields' => ['priority' => 'Urgent']], 'changed' => ['fields.tags']]);

        foreach ([
            ['DELETE', '/statuses/'.$this->statuses['In progress'], null],
            ['DELETE', '/fields/'.$fields['priority'], null],
            ['DELETE', '/fields/'.$fields['tags'], null],
            ['PATCH', '/fields/'.$fields['priority'], ['options' => ['Low', 'High']]],
        ] as [$method, $path, $body]) {
            self::assertSame('used_in_rule', $this->call(409, $method, $this->project.$path, $this->owner, $body)['code'], $path);
        }
        $this->call(200, 'PUT', $this->project.'/members/'.$this->ritaId, $this->owner, ['role_ids' => [$this->roles['Contributor']]]);
        self::assertSame('used_in_rule', $this->call(409, 'DELETE', $this->project.'/roles/'.$this->roles['Reviewer'], $this->owner)['code']);
    }

    public function testRuleWithAMistakeIsNotAccepted(): void
    {
        foreach ([
            ['becomes' => ['status_class' => 'closed']],
            ['becomes' => ['status' => 'done']],
            ['becomes' => ['fields' => ['priority' => 'Highest']]],
            ['becomes' => ['fields' => ['nope' => 1]]],
            ['becomes' => ['fields' => ['priority' => null]]],
            ['changed' => ['priority']],
            [],
            ['changed' => ['*'], 'approver_role_id' => null],
            ['changed' => ['*'], 'effect' => 'deny'],
        ] as $wrong) {
            $this->call(422, 'POST', $this->project.'/rules', $this->owner, $wrong + $this->base());
        }
        $this->call(404, 'POST', $this->project.'/rules', $this->owner, ['approver_role_id' => $this->ownerId, 'changed' => ['*']] + $this->base());
        self::assertSame('permission_required', $this->call(403, 'POST', $this->project.'/rules', $this->bob, ['changed' => ['*']] + $this->base())['code']);
        self::assertSame([], $this->call(200, 'GET', $this->project.'/rules', $this->bob)['items']);
    }

    public function testOutsiderSeesNoRequests(): void
    {
        $this->rule(['becomes' => ['status_class' => 'done']]);
        [, $request] = $this->ask();
        [$eve] = $this->join('Eve', null);

        self::assertSame([], $this->call(200, 'GET', '/approvals', $eve)['items']);
        $missing = '01900000-0000-7000-8000-000000000001';
        foreach (['', '/approve', '/reject', '/cancel'] as $action) {
            [$method, $body] = '' === $action ? ['GET', null] : ['POST', ['/reject' => ['note' => 'x']][$action] ?? null];
            self::assertSame($this->call(404, $method, '/approvals/'.$missing.$action, $eve, $body), $this->call(404, $method, '/approvals/'.$request['id'].$action, $eve, $body));
        }
    }

    public function testRepeatedApprovalWithAKeyIsSafe(): void
    {
        $this->rule(['becomes' => ['status_class' => 'done']]);
        [$task, $request] = $this->ask();
        $send = fn (): Response => $this->request('POST', '/api/v1/approvals/'.$request['id'].'/approve', $this->rita, null, ['Idempotency-Key' => 'k']);

        $first = $send();
        self::assertSame([200, $first->getContent()], [$send()->getStatusCode(), $send()->getContent()]);
        self::assertSame(2, $this->call(200, 'GET', '/tasks/'.$task['id'], $this->bob)['version']);
    }

    /** @param array<string, mixed> $rule */
    private function rule(array $rule): string
    {
        return $this->project.'/rules/'.$this->call(201, 'POST', $this->project.'/rules', $this->owner, $rule + $this->base())['id'];
    }

    /** @return array<string, mixed> */
    private function base(): array
    {
        return ['name' => 'Gate', 'effect' => 'approval', 'approver_role_id' => $this->roles['Reviewer']];
    }

    /** @param list<string> $permissions */
    private function addRole(string $name, array $permissions): void
    {
        $this->roles[$name] = $this->call(201, 'POST', $this->project.'/roles', $this->owner, ['name' => $name, 'permissions' => $permissions])['id'];
    }

    /** @return array{array<string, mixed>, array<string, mixed>} a task and Bob's request to finish it */
    private function ask(): array
    {
        $task = $this->task('Work');

        return [$task, $this->finish($task, 202)];
    }

    /**
     * @param array<string, mixed> $task
     *
     * @return array<string, mixed>
     */
    private function finish(array $task, int $status, ?string $token = null): array
    {
        return $this->call($status, 'PATCH', '/tasks/'.$task['id'], $token ?? $this->bob, ['version' => $task['version'], 'status_id' => $this->statuses['Done']]);
    }

    /** Otherwise it would wait for a word nobody can give, and nobody would know why. */
    public function testRequestSaysWhenNobodyCanAnswer(): void
    {
        $empty = $this->call(201, 'POST', $this->project.'/roles', $this->owner, ['name' => 'Empty', 'permissions' => []])['id'];
        $rule = $this->call(201, 'POST', $this->project.'/rules', $this->owner, ['name' => 'Review', 'effect' => 'approval', 'approver_role_id' => $empty, 'becomes' => ['status_class' => 'done']])['id'];
        $task = $this->task('Stuck');
        $done = array_column($this->call(200, 'GET', $this->project.'/statuses', $this->bob)['items'], 'id', 'class')['done'];
        $request = $this->call(202, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => 1, 'status_id' => $done]);
        self::assertSame(['Empty' => 0], array_column($request['waits_for'], 'members', 'role'));

        // Two ways out: someone gets the role, or the rule goes.
        $this->call(200, 'PUT', $this->project.'/members/'.$this->ownerId, $this->owner, ['role_ids' => [$this->roles['Owner'], $empty]]);
        self::assertSame(1, $this->call(200, 'GET', '/approvals/'.$request['id'], $this->owner)['waits_for'][0]['members']);
        $this->call(204, 'DELETE', $this->project.'/rules/'.$rule, $this->owner);
        $this->changeTask($task, ['status_id' => $done]);
    }
}
