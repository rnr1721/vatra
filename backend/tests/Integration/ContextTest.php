<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class ContextTest extends ProjectApiTestCase
{
    /** Someone who sees the task for the first time reads one answer and goes on, without asking anyone. */
    public function testOneAnswerIsEnoughToContinue(): void
    {
        $reviewer = $this->call(201, 'POST', $this->project.'/roles', $this->owner, ['name' => 'Reviewer', 'permissions' => []])['id'];
        $this->call(201, 'POST', $this->project.'/rules', $this->owner, ['name' => 'Review', 'effect' => 'approval', 'approver_role_id' => $reviewer, 'becomes' => ['status_class' => 'done']]);
        $goal = $this->task('Launch', ['description' => 'Open the shop by spring.']);
        $epic = $this->task('Payments', ['parent_id' => $goal['id']]);
        $task = $this->task('Refunds', ['parent_id' => $epic['id'], 'assignee_id' => $this->bobId]);
        $this->task('Partial refunds', ['parent_id' => $task['id']]);
        $other = $this->task('Unrelated');
        $this->call(201, 'POST', '/tasks/'.$task['id'].'/comments', $this->bob, ['body' => 'Next: the partial ones.']);
        $task = $this->changeTask($task, ['status_id' => $this->statuses['In progress'], 'note' => 'Started.'], $this->bob);

        $this->decide('Everywhere', null);
        $this->decide('For the goal', $goal['id']);
        $this->decide('Elsewhere', $other['id']);
        $old = $this->decide('Old', $task['id']);
        $this->decide('New', $task['id'], ['replaces_id' => $old]);
        $this->call(202, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => 2, 'status_id' => $this->statuses['Done']]);

        $context = $this->call(200, 'GET', '/tasks/'.$task['id'].'/context', $this->bob);

        self::assertSame($task, $context['task']);
        self::assertSame(['Payments', 'Launch'], array_column($context['above'], 'title'));
        self::assertSame('Open the shop by spring.', $context['above'][1]['description']);
        self::assertSame(['Partial refunds'], array_column($context['subtasks'], 'title'));
        self::assertSame(['New', 'For the goal', 'Everywhere'], array_column($context['decisions'], 'what'), 'Neither replaced nor unrelated ones.');
        self::assertSame(['Next: the partial ones.'], array_column($context['comments'], 'body'));
        self::assertSame(['task.created', 'task.changed'], \array_slice(array_column($context['events'], 'action'), 0, 2));
        self::assertNotContains('comment.created', array_column($context['events'], 'action'));
        self::assertSame(['Reviewer'], array_column($context['waiting_approvals'][0]['waits_for'], 'role'));
        self::assertSame(['Review'], array_column($context['rules'], 'name'));
        self::assertContains('tasks.change', $context['my_permissions']);
        self::assertSame(['To do', 'In progress', 'Done'], array_column($context['statuses'], 'name'));
        self::assertContains('priority', array_column($context['fields'], 'key'));
        self::assertSame([], $context['incomplete']);
    }

    public function testLongHistoryIsCutFromTheOldEndAndSaysSo(): void
    {
        $task = $this->task('Long');
        for ($i = 1; $i <= 51; ++$i) {
            $this->call(201, 'POST', '/tasks/'.$task['id'].'/comments', $this->bob, ['body' => 'No. '.$i]);
        }
        $context = $this->call(200, 'GET', '/tasks/'.$task['id'].'/context', $this->bob);

        self::assertSame(['comments'], $context['incomplete']);
        self::assertSame([50, 'No. 2', 'No. 51'], [\count($context['comments']), $context['comments'][0]['body'], $context['comments'][49]['body']]);
    }

    public function testProposalsDoNotPushOutWhatIsDecided(): void
    {
        $task = $this->task('Busy');
        $this->decide('In force', $task['id']);
        for ($i = 0; $i < 50; ++$i) {
            $this->call(201, 'POST', $this->project.'/decisions', $this->bob, ['what' => 'Idea', 'why' => 'Why not', 'task_id' => $task['id']]);
        }
        $context = $this->call(200, 'GET', '/tasks/'.$task['id'].'/context', $this->bob);

        self::assertSame(['decisions', 'events'], $context['incomplete']);
        self::assertSame('In force', $context['decisions'][0]['what']);
    }

    public function testOutsiderGetsNoContext(): void
    {
        [$eve] = $this->join('Eve', null);
        $this->call(404, 'GET', '/tasks/'.$this->task('Secret')['id'].'/context', $eve);
    }

    /** @param array<string, mixed> $more */
    private function decide(string $what, ?string $task, array $more = []): string
    {
        return $this->call(201, 'POST', $this->project.'/decisions', $this->owner, $more + ['what' => $what, 'why' => 'Because', 'task_id' => $task, 'accept' => true])['id'];
    }
}
