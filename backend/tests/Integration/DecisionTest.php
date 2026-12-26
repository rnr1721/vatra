<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class DecisionTest extends ProjectApiTestCase
{
    public function testAgreementFromTheCommentsBecomesADecision(): void
    {
        $task = $this->task('Sessions');
        $comment = $this->call(201, 'POST', '/tasks/'.$task['id'].'/comments', $this->bob, ['body' => 'Then cookies it is.'])['id'];
        $decision = $this->propose(['what' => 'Sessions live in cookies', 'task_id' => $task['id'], 'source_comment_ids' => [$comment]]);

        self::assertSame(['WEB-D1', 'proposed', 'Bob', 'WEB-1', [$comment]], [$decision['key'], $decision['state'], $decision['proposed_by']['name'], $decision['task']['key'], $decision['source_comment_ids']]);
        self::assertNull($decision['answered_by']);
        self::assertSame('permission_required', $this->call(403, 'POST', '/decisions/'.$decision['id'].'/accept', $this->bob)['code'], 'Proposing is not deciding.');
        self::assertSame([$decision], $this->call(200, 'GET', '/decisions?waiting_for=me', $this->owner)['items']);
        self::assertSame([], $this->call(200, 'GET', '/decisions?waiting_for=me', $this->bob)['items']);

        $accepted = $this->call(200, 'POST', '/decisions/'.$decision['id'].'/accept', $this->owner, ['note' => 'Agreed.']);
        self::assertSame(['accepted', 'Zoë', 'Agreed.'], [$accepted['state'], $accepted['answered_by']['name'], $accepted['answer_note']]);
        self::assertSame(['decision.proposed', 'decision.accepted'], array_column(\array_slice($this->events('/tasks/'.$task['id']), -2), 'action'));
        self::assertSame(1, $this->call(200, 'GET', '/tasks/'.$task['id'], $this->bob)['version'], 'The task itself has not changed.');
    }

    public function testNewDecisionTakesThePlaceOfTheOldOne(): void
    {
        $old = $this->propose(['what' => 'MySQL', 'accept' => true], $this->owner);
        self::assertSame('accepted', $old['state']);
        $new = $this->propose(['what' => 'PostgreSQL', 'replaces_id' => $old['id']]);
        self::assertSame('accepted', $this->call(200, 'GET', '/decisions/'.$old['id'], $this->bob)['state'], 'A proposal alone changes nothing.');

        $this->call(200, 'POST', '/decisions/'.$new['id'].'/accept', $this->owner);
        $old = $this->call(200, 'GET', '/decisions/'.$old['id'], $this->bob);
        self::assertSame(['replaced', $new['id'], 'MySQL'], [$old['state'], $old['replaced_by_id'], $old['what']]);
        self::assertSame(['WEB-D2'], array_column($this->call(200, 'GET', '/decisions?state=accepted', $this->bob)['items'], 'key'));
        self::assertSame('decision_not_in_force', $this->call(409, 'POST', $this->project.'/decisions', $this->bob, ['what' => 'x', 'why' => 'y', 'replaces_id' => $old['id']])['code']);
    }

    public function testOnlyOneOfTwoRivalsReplacesTheOldDecision(): void
    {
        $old = $this->propose(['accept' => true], $this->owner);
        $one = $this->propose(['what' => 'One', 'replaces_id' => $old['id']]);
        $two = $this->propose(['what' => 'Two', 'replaces_id' => $old['id']]);

        $this->call(200, 'POST', '/decisions/'.$one['id'].'/accept', $this->owner);
        self::assertSame('decision_not_in_force', $this->call(409, 'POST', '/decisions/'.$two['id'].'/accept', $this->owner)['code']);
        self::assertSame('proposed', $this->call(200, 'GET', '/decisions/'.$two['id'], $this->owner)['state']);
    }

    public function testDecisionIsNeverEditedAndAnsweredOnce(): void
    {
        $decision = '/decisions/'.$this->propose()['id'];
        $this->call(405, 'PATCH', $decision, $this->owner, ['what' => 'Other']);
        $this->call(405, 'DELETE', $decision, $this->owner);
        $this->call(422, 'POST', $decision.'/reject', $this->owner, []);
        $this->call(422, 'POST', $decision.'/reject', $this->owner, ['note' => ' ']);

        self::assertSame(['rejected', 'Too early.'], array_values(array_intersect_key($this->call(200, 'POST', $decision.'/reject', $this->owner, ['note' => 'Too early.']), ['state' => 1, 'answer_note' => 1])));
        foreach (['/accept', '/withdraw'] as $action) {
            self::assertContains($this->request('POST', '/api/v1'.$decision.$action, $this->owner)->getStatusCode(), [403, 409]);
        }

        $own = '/decisions/'.$this->propose()['id'];
        self::assertSame('not_the_proposer', $this->call(403, 'POST', $own.'/withdraw', $this->owner)['code']);
        self::assertSame('withdrawn', $this->call(200, 'POST', $own.'/withdraw', $this->bob)['state']);
    }

    public function testDecisionNeedsAReasonAndHonestLinks(): void
    {
        $path = $this->project.'/decisions';
        $other = $this->newProject('APP');
        $foreign = $this->call(201, 'POST', $other.'/tasks', $this->owner, ['title' => 'x'])['id'];
        $comment = $this->call(201, 'POST', '/tasks/'.$foreign.'/comments', $this->owner, ['body' => 'x'])['id'];
        $decision = $this->call(201, 'POST', $other.'/decisions', $this->owner, ['what' => 'x', 'why' => 'y', 'accept' => true])['id'];

        $this->call(422, 'POST', $path, $this->owner, ['what' => 'No reason']);
        foreach (['invalid_task' => ['task_id' => $foreign], 'invalid_source' => ['source_comment_ids' => [$comment]], 'invalid_replaces' => ['replaces_id' => $decision]] as $code => $wrong) {
            self::assertSame($code, $this->call(422, 'POST', $path, $this->owner, ['what' => 'x', 'why' => 'y'] + $wrong)['code']);
        }
        self::assertSame('permission_required', $this->call(403, 'POST', $path, $this->bob, ['what' => 'x', 'why' => 'y', 'accept' => true])['code'], 'Nobody accepts by the back door.');
        self::assertSame([], $this->call(200, 'GET', '/decisions', $this->bob)['items']);
    }

    public function testOutsiderSeesNothing(): void
    {
        $decision = $this->propose();
        [$eve] = $this->join('Eve', null);
        $missing = '01900000-0000-7000-8000-000000000001';

        self::assertSame([], $this->call(200, 'GET', '/decisions', $eve)['items']);
        $this->call(404, 'GET', '/decisions?project='.basename($this->project), $eve);
        foreach (['', '/accept', '/withdraw'] as $action) {
            $method = '' === $action ? 'GET' : 'POST';
            self::assertSame($this->call(404, $method, '/decisions/'.$missing.$action, $eve), $this->call(404, $method, '/decisions/'.$decision['id'].$action, $eve));
        }
    }

    /**
     * @param array<string, mixed> $more
     *
     * @return array<string, mixed>
     */
    private function propose(array $more = [], ?string $token = null): array
    {
        return $this->call(201, 'POST', $this->project.'/decisions', $token ?? $this->bob, $more + ['what' => 'Something', 'why' => 'Because']);
    }
}
