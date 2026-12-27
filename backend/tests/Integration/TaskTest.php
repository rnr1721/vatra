<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class TaskTest extends ProjectApiTestCase
{
    public function testNewTaskShowsWhatIsNotSetAsNotSet(): void
    {
        $task = $this->task('First');

        self::assertSame(['WEB-1', 1, 1], [$task['key'], $task['number'], $task['version']]);
        self::assertSame('not_started', $task['status']['class']);
        self::assertSame([null, null, null], [$task['description'], $task['assignee'], $task['parent_id']]);
        self::assertSame($task, $this->call(200, 'GET', '/tasks/'.$task['id'], $this->bob));
        self::assertSame('WEB-2', $this->task('Second')['key']);
    }

    /** One actor with an ordinary role goes the whole way alone, with nobody's help. */
    public function testContributorTakesATaskFromStartToFinish(): void
    {
        $task = $this->task('Fix login', [], $this->bob);
        $task = $this->changeTask($task, ['assignee_id' => $this->bobId, 'status_id' => $this->statuses['In progress']], $this->bob);
        self::assertSame(['Bob', 'in_progress', 2], [$task['assignee']['name'], $task['status']['class'], $task['version']]);

        $this->call(201, 'POST', '/tasks/'.$task['id'].'/comments', $this->bob, ['body' => 'The cookie had no path.']);
        $task = $this->changeTask($task, ['status_id' => $this->statuses['Done'], 'note' => 'Fixed and checked in two browsers.'], $this->bob);
        self::assertSame('done', $task['status']['class']);

        $last = $this->events('/tasks/'.$task['id'])[3];
        self::assertSame('Fixed and checked in two browsers.', $last['note']);
    }

    public function testColdStartWithOnlyAToken(): void
    {
        $this->task('Not mine');
        $task = $this->task('Mine', ['assignee_id' => $this->bobId, 'status_id' => $this->statuses['In progress']]);
        $this->call(201, 'POST', '/tasks/'.$task['id'].'/comments', $this->bob, ['body' => 'Next: write the test.']);

        $mine = $this->call(200, 'GET', '/tasks?assignee=me&status_class=in_progress', $this->bob)['items'];
        self::assertSame(['Mine'], array_column($mine, 'title'));
        self::assertSame(['task.created', 'comment.created'], array_column($this->events('/tasks/'.$mine[0]['id']), 'action'));
        self::assertSame('Next: write the test.', $this->call(200, 'GET', '/tasks/'.$mine[0]['id'].'/comments', $this->bob)['items'][0]['body']);
    }

    public function testChangeMadeOnAnOldVersionIsRefusedWithTheCurrentState(): void
    {
        $read = $this->task('Draft');
        $current = $this->changeTask($read, ['title' => 'By owner']);

        $refusal = $this->call(409, 'PATCH', '/tasks/'.$read['id'], $this->bob, ['version' => $read['version'], 'title' => 'By Bob']);
        self::assertSame('version_conflict', $refusal['code']);
        self::assertSame($current, $refusal['current']);
        self::assertSame('field_required', $this->call(422, 'PATCH', '/tasks/'.$read['id'], $this->bob, ['title' => 'Blind'])['code']);
        self::assertSame($current, $this->call(200, 'GET', '/tasks/'.$read['id'], $this->owner));
    }

    public function testChangeThatChangesNothingLeavesNoTrace(): void
    {
        $task = $this->task('Same', ['description' => 'Text']);

        self::assertSame($task, $this->changeTask($task, ['title' => ' Same ', 'description' => 'Text']));
        self::assertCount(1, $this->events('/tasks/'.$task['id']));
        self::assertSame('nothing_changed', $this->call(422, 'PATCH', '/tasks/'.$task['id'], $this->owner, ['version' => 1, 'note' => 'Hm'])['code']);
    }

    public function testFieldCanBeEmptiedAndTheRestStays(): void
    {
        $task = $this->task('Full', ['description' => 'Text', 'assignee_id' => $this->bobId]);
        $task = $this->changeTask($task, ['assignee_id' => null]);

        self::assertSame([null, 'Text'], [$task['assignee'], $task['description']]);
    }

    public function testEveryActionNeedsItsPermission(): void
    {
        $this->roles['Reader'] = $this->call(201, 'POST', $this->project.'/roles', $this->owner, ['name' => 'Reader', 'permissions' => []])['id'];
        [$reader] = $this->join('Rita', 'Reader');
        $task = '/tasks/'.$this->task('Read me')['id'];

        $this->call(200, 'GET', $task, $reader);
        foreach ([
            ['POST', $this->project.'/tasks', ['title' => 'Mine'], 'tasks.create'],
            ['PATCH', $task, ['version' => 1, 'title' => 'Mine'], 'tasks.change'],
            ['POST', $task.'/comments', ['body' => 'Hi'], 'tasks.comment'],
            ['POST', $this->project.'/statuses', ['name' => 'New', 'class' => 'done'], 'workflow.manage'],
        ] as [$method, $path, $body, $permission]) {
            $refusal = $this->call(403, $method, $path, $reader, $body);
            self::assertSame('permission_required', $refusal['code']);
            self::assertStringContainsString($permission, $refusal['detail']);
        }
    }

    public function testOutsiderCannotTellThatTaskExists(): void
    {
        [$eve] = $this->join('Eve', null);
        $task = $this->task('Secret');
        $comment = $this->call(201, 'POST', '/tasks/'.$task['id'].'/comments', $this->owner, ['body' => 'Secret'])['id'];
        $missing = '01900000-0000-7000-8000-000000000001';

        foreach (['GET /tasks/%s' => null, 'PATCH /tasks/%s' => ['version' => 1], 'GET /tasks/%s/events' => null, 'GET /tasks/%s/comments' => null, 'POST /tasks/%s/comments' => ['body' => 'x']] as $route => $body) {
            [$method, $path] = explode(' ', $route);
            self::assertSame($this->call(404, $method, \sprintf($path, $missing), $eve, $body), $this->call(404, $method, \sprintf($path, $task['id']), $eve, $body));
        }
        self::assertSame($this->call(404, 'PATCH', '/comments/'.$missing, $eve, ['body' => 'x']), $this->call(404, 'PATCH', '/comments/'.$comment, $eve, ['body' => 'x']));
        foreach (['/tasks', '/statuses', '/events'] as $path) {
            $this->call(404, 'GET', $this->project.$path, $eve);
        }
        self::assertSame([], $this->call(200, 'GET', '/tasks', $eve)['items']);
    }

    public function testOnlyMembersOfTheProjectGetTasks(): void
    {
        [, $eve] = $this->join('Eve', null);
        self::assertSame('assignee_not_a_member', $this->call(422, 'POST', $this->project.'/tasks', $this->owner, ['title' => 'x', 'assignee_id' => $eve])['code']);
    }

    public function testWhoeverLeavesFreesTheirUnfinishedTasks(): void
    {
        $open = $this->task('Open', ['assignee_id' => $this->bobId]);
        $done = $this->task('Done', ['assignee_id' => $this->bobId, 'status_id' => $this->statuses['Done']]);

        $this->call(204, 'DELETE', $this->workspace.'/members/'.$this->bobId, $this->owner);

        $open = $this->call(200, 'GET', '/tasks/'.$open['id'], $this->owner);
        self::assertSame([null, 2], [$open['assignee'], $open['version']]);
        self::assertSame('Bob', $this->call(200, 'GET', '/tasks/'.$done['id'], $this->owner)['assignee']['name'], 'Finished work keeps its author.');
        $last = \array_slice($this->events($this->project), -2);
        self::assertSame([['task.changed', 'workspace.manager'], ['member.removed', 'workspace.manager']], array_map(static fn (array $e): array => [$e['action'], $e['permission']], $last));
    }

    public function testParentsMakeATree(): void
    {
        $top = $this->task('Top');
        $middle = $this->task('Middle', ['parent_id' => $top['id']]);
        $low = $this->task('Low', ['parent_id' => $middle['id']]);
        foreach ([$top['id'], $low['id']] as $parent) {
            self::assertSame('invalid_parent', $this->call(422, 'PATCH', '/tasks/'.$top['id'], $this->owner, ['version' => 1, 'parent_id' => $parent])['code']);
        }

        $other = $this->newProject('APP');
        self::assertSame('invalid_parent', $this->call(422, 'POST', $other.'/tasks', $this->owner, ['title' => 'x', 'parent_id' => $top['id']])['code']);
        self::assertSame(['Middle'], $this->titles($this->project.'/tasks?parent='.$top['id']));
        self::assertSame(['Top'], $this->titles($this->project.'/tasks?parent=none'));
    }

    public function testFiltersAndPages(): void
    {
        $this->task('A', ['assignee_id' => $this->bobId]);
        $this->task('B', ['status_id' => $this->statuses['Done']]);
        $this->task('C');
        $tasks = $this->project.'/tasks';

        self::assertSame(['A'], $this->titles($tasks.'?assignee='.$this->bobId));
        self::assertSame(['B', 'C'], $this->titles($tasks.'?assignee=none'));
        self::assertSame(['B'], $this->titles($tasks.'?status_class=done'));
        self::assertSame(['B'], $this->titles($tasks.'?number=2'));
        self::assertSame(['A', 'C'], $this->titles($tasks.'?status='.$this->statuses['To do']));

        $first = $this->call(200, 'GET', $tasks.'?limit=2', $this->owner);
        $rest = $this->call(200, 'GET', $tasks.'?limit=2&after='.$first['next'], $this->owner);
        self::assertSame([['A', 'B'], ['C'], null], [array_column($first['items'], 'title'), array_column($rest['items'], 'title'), $rest['next']]);

        $first = $this->call(200, 'GET', $tasks.'?limit=2&order=newest', $this->owner);
        self::assertSame(['C', 'B'], array_column($first['items'], 'title'));
        self::assertSame(['A'], $this->titles($tasks.'?order=newest&after='.$first['next']));

        self::assertSame('unknown_parameter', $this->call(422, 'GET', $tasks.'?asignee=me', $this->owner)['code'], 'A typo must not return everything.');
        foreach (['assignee=bob', 'status_class=closed', 'limit=0', 'limit=9999', 'order=random', 'number=x'] as $wrong) {
            $this->call(422, 'GET', $tasks.'?'.$wrong, $this->owner);
        }
    }

    public function testOnlyTheAuthorEditsACommentAndTheOldTextStays(): void
    {
        $task = $this->task('Talk');
        $comment = $this->call(201, 'POST', '/tasks/'.$task['id'].'/comments', $this->bob, ['body' => 'Frist']);
        self::assertNull($comment['edited_at']);
        self::assertSame('not_the_author', $this->call(403, 'PATCH', '/comments/'.$comment['id'], $this->owner, ['body' => 'Mine'])['code'], 'Even with every permission.');

        self::assertNotNull($this->call(200, 'PATCH', '/comments/'.$comment['id'], $this->bob, ['body' => 'First'])['edited_at']);
        $last = $this->events('/tasks/'.$task['id'])[2];
        self::assertSame(['comment.changed', ['body' => ['from' => 'Frist', 'to' => 'First']]], [$last['action'], $last['changes']]);
    }

    /** @return list<string> */
    private function titles(string $path): array
    {
        return array_column($this->call(200, 'GET', $path, $this->owner)['items'], 'title');
    }

    public function testAProjectThatMovesInKeepsItsNumbers(): void
    {
        self::assertSame('WEB-7', $this->task('Seventh', ['number' => 7])['key']);
        self::assertSame('WEB-8', $this->task('Next')['key'], 'The rest go on from there.');
        self::assertSame('number_taken', $this->call(409, 'POST', $this->project.'/tasks', $this->owner, ['title' => 'x', 'number' => 3])['code'], 'A number that was skipped is not used again: someone may know it.');
        self::assertSame('invalid_number', $this->call(422, 'POST', $this->project.'/tasks', $this->owner, ['title' => 'x', 'number' => 2147483647])['code']);
        self::assertSame('permission_required', $this->call(403, 'POST', $this->project.'/tasks', $this->bob, ['title' => 'x', 'number' => 100])['code']);
        self::assertSame('WEB-9', $this->task('A refusal takes no number')['key']);
    }
}
