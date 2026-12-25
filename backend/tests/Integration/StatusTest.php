<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class StatusTest extends ProjectApiTestCase
{
    public function testProjectShapesItsOwnWorkflow(): void
    {
        $path = $this->project.'/statuses';
        $this->call(201, 'POST', $path, $this->owner, ['name' => 'Review', 'class' => 'in_progress', 'position' => 2]);
        self::assertSame(['To do', 'In progress', 'Review', 'Done'], $this->names());

        $this->call(200, 'PATCH', $path.'/'.$this->statuses['Done'], $this->owner, ['name' => 'Shipped', 'position' => 0]);
        self::assertSame(['Shipped', 'To do', 'In progress', 'Review'], $this->names());
        self::assertSame('To do', $this->task('Starts where work starts, not in the first status')['status']['name']);

        self::assertSame('status_name_taken', $this->call(409, 'POST', $path, $this->owner, ['name' => 'to do', 'class' => 'done'])['code']);
        self::assertSame('invalid_field', $this->call(422, 'POST', $path, $this->owner, ['name' => 'X', 'class' => 'closed'])['code']);
        self::assertSame('invalid_position', $this->call(422, 'POST', $path, $this->owner, ['name' => 'X', 'class' => 'done', 'position' => 9])['code']);
    }

    public function testDeletedStatusHandsItsTasksOverAndStaysInHistory(): void
    {
        $task = $this->task('Moving', ['status_id' => $this->statuses['In progress']]);
        $status = $this->project.'/statuses/'.$this->statuses['In progress'];

        self::assertSame('status_in_use', $this->call(409, 'DELETE', $status, $this->owner)['code']);
        $this->call(404, 'DELETE', $status.'?replace_with='.$this->statuses['In progress'], $this->owner);
        $this->call(204, 'DELETE', $status.'?replace_with='.$this->statuses['To do'], $this->owner);

        $now = $this->call(200, 'GET', '/tasks/'.$task['id'], $this->owner);
        self::assertSame(['To do', 2], [$now['status']['name'], $now['version']]);
        $change = $this->events('/tasks/'.$task['id'])[1]['changes']['status'];
        self::assertSame(['In progress', 'To do'], [$change['from']['name'], $change['to']['name']]);
    }

    public function testThereIsAlwaysAStatusToStartAndToFinish(): void
    {
        foreach (['To do', 'Done'] as $name) {
            $status = $this->project.'/statuses/'.$this->statuses[$name];
            self::assertSame('last_status_of_class', $this->call(409, 'DELETE', $status, $this->owner)['code']);
            self::assertSame('last_status_of_class', $this->call(409, 'PATCH', $status, $this->owner, ['class' => 'in_progress'])['code']);
        }
    }

    public function testStatusOfAnotherProjectDoesNotFit(): void
    {
        $foreign = $this->call(200, 'GET', $this->newProject('APP').'/statuses', $this->owner)['items'][0]['id'];

        $this->call(404, 'POST', $this->project.'/tasks', $this->owner, ['title' => 'x', 'status_id' => $foreign]);
        $this->call(404, 'PATCH', $this->project.'/statuses/'.$foreign, $this->owner, ['name' => 'Mine']);
    }

    /** @return list<string> */
    private function names(): array
    {
        return array_column($this->call(200, 'GET', $this->project.'/statuses', $this->bob)['items'], 'name');
    }
}
