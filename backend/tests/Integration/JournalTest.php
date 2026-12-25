<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class JournalTest extends ProjectApiTestCase
{
    public function testEveryChangeSaysWhoWhatAndByWhichPermission(): void
    {
        $task = $this->task('Plan', [], $this->bob);
        $this->changeTask($task, ['title' => 'Better plan'], $this->bob);
        $event = $this->events('/tasks/'.$task['id'])[1];

        self::assertSame(
            ['task.changed', $this->bobId, 'tasks.change', $task['id'], ['title' => ['from' => 'Plan', 'to' => 'Better plan']], null],
            [$event['action'], $event['actor']['id'], $event['permission'], $event['subject_id'], $event['changes'], $event['note']],
        );
    }

    public function testWholeLifeOfAProjectIsRecordedWithoutGaps(): void
    {
        $this->call(200, 'PATCH', $this->project, $this->owner, ['name' => 'Site']);
        $role = $this->call(201, 'POST', $this->project.'/roles', $this->owner, ['name' => 'Temp', 'permissions' => []])['id'];
        $this->call(200, 'PATCH', $this->project.'/roles/'.$role, $this->owner, ['name' => 'Short']);
        $this->call(204, 'DELETE', $this->project.'/roles/'.$role, $this->owner);
        $this->call(200, 'PUT', $this->project.'/members/'.$this->bobId, $this->owner, ['role_ids' => [$this->roles['Owner']]]);
        $this->call(200, 'PUT', $this->project.'/members/'.$this->bobId, $this->owner, ['role_ids' => [$this->roles['Owner']]]);
        $this->call(204, 'DELETE', $this->project.'/members/'.$this->bobId, $this->bob);

        $events = $this->events($this->project);
        self::assertSame([
            'project.created', 'member.added', 'project.changed', 'role.created', 'role.changed', 'role.deleted', 'member.changed', 'member.removed',
        ], array_column($events, 'action'), 'A repeated request that changes nothing is not recorded.');
        self::assertSame(range(1, 8), array_column($events, 'number'));
        self::assertSame(['roles' => ['from' => ['Contributor'], 'to' => ['Owner']]], $events[6]['changes']);
        self::assertNull($events[7]['permission'], 'Leaving needs no permission.');
    }

    public function testRefusedChangeLeavesNoRecordAndNoGap(): void
    {
        $before = \count($this->events($this->project));
        $task = $this->task('One');
        $this->call(409, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => 7, 'title' => 'Late']);
        $this->call(422, 'POST', $this->project.'/tasks', $this->bob, ['title' => '']);
        $this->task('Two');

        self::assertSame(range(1, $before + 2), array_column($this->events($this->project), 'number'));
        self::assertSame(2, $this->call(200, 'GET', $this->project.'/tasks?number=2', $this->owner)['items'][0]['number']);
    }

    public function testReaderContinuesFromTheLastNumber(): void
    {
        foreach (['A', 'B', 'C'] as $title) {
            $this->task($title);
        }
        $page = $this->call(200, 'GET', $this->project.'/events?limit=3', $this->bob);
        self::assertSame(3, $page['next']);
        $page = $this->call(200, 'GET', $this->project.'/events?after=3', $this->bob);
        self::assertSame([[4, 5], null], [array_column($page['items'], 'number'), $page['next']]);
        self::assertSame([], $this->call(200, 'GET', $this->project.'/events?after=5', $this->bob)['items']);
    }

    public function testJournalCannotBeChanged(): void
    {
        $this->task('Fact');
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            self::assertSame('method_not_allowed', $this->call(405, $method, $this->project.'/events', $this->owner, [])['code']);
        }
        $this->call(404, 'DELETE', $this->project.'/events/1', $this->owner);
    }
}
