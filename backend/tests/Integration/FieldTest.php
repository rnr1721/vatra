<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class FieldTest extends ProjectApiTestCase
{
    /** @var array<string, string> field key => id */
    private array $fields;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fields = array_column($this->call(200, 'GET', $this->project.'/fields', $this->bob)['items'], 'id', 'key');
    }

    public function testNotSetIsNeverZeroOrEmpty(): void
    {
        $task = $this->task('Bare');
        self::assertSame(['type' => null, 'priority' => null, 'estimate' => null, 'due_date' => null, 'tags' => null], $task['fields']);

        $task = $this->changeTask($task, ['fields' => ['estimate' => 0, 'tags' => [], 'priority' => null]]);
        self::assertSame([0, null], [$task['fields']['estimate'], $task['fields']['tags']], 'Zero is a value, an empty list is not.');
        self::assertSame(['fields.estimate' => ['from' => null, 'to' => 0]], $this->events('/tasks/'.$task['id'])[1]['changes']);

        self::assertSame(['Bare'], $this->titles('fields[estimate]=0'));
        self::assertSame(['Bare'], $this->titles('fields[due_date][set]=false'));
        self::assertSame([], $this->titles('fields[estimate][set]=false'));
        self::assertNull($this->changeTask($task, ['fields' => ['estimate' => null]])['fields']['estimate']);
    }

    public function testValuesAreCheckedAndBroughtToOneForm(): void
    {
        $task = $this->task('Full', ['fields' => ['type' => 'bug', 'priority' => 'HIGH', 'estimate' => 2.5, 'due_date' => '2026-12-31', 'tags' => ['Backend', ' backend ', 'Срочно']]], $this->bob);
        self::assertSame(['type' => 'Bug', 'priority' => 'High', 'estimate' => 2.5, 'due_date' => '2026-12-31', 'tags' => ['backend', 'срочно']], $task['fields']);
        self::assertSame($task, $this->changeTask($task, ['fields' => ['estimate' => 2.5, 'tags' => ['BACKEND', 'срочно']]]), 'The same values change nothing.');

        foreach (['type' => 'Epic', 'priority' => 3, 'estimate' => '5', 'due_date' => '2026-02-30', 'tags' => 'backend'] as $key => $wrong) {
            $refusal = $this->call(422, 'POST', $this->project.'/tasks', $this->owner, ['title' => 'x', 'fields' => [$key => $wrong]]);
            self::assertSame('invalid_value', $refusal['code']);
            self::assertStringContainsString($key, $refusal['detail']);
        }
        $refusal = $this->call(422, 'POST', $this->project.'/tasks', $this->owner, ['title' => 'x', 'fields' => ['prioritty' => 'High']]);
        self::assertSame('unknown_field', $refusal['code']);
        self::assertStringContainsString('priority', $refusal['detail'], 'The answer names the fields that exist.');
        self::assertCount(1, $this->call(200, 'GET', $this->project.'/tasks', $this->owner)['items'], 'A refused task is not created.');
    }

    public function testChangingOneFieldKeepsTheOthers(): void
    {
        $task = $this->task('Two', ['fields' => ['estimate' => 3, 'priority' => 'Low']]);
        $task = $this->changeTask($task, ['fields' => ['priority' => 'High']]);

        self::assertSame([3, 'High', 2], [$task['fields']['estimate'], $task['fields']['priority'], $task['version']]);
        self::assertSame($task, $this->call(200, 'GET', '/tasks/'.$task['id'], $this->bob));
    }

    public function testFilters(): void
    {
        $this->task('A', ['fields' => ['estimate' => 2, 'due_date' => '2026-12-30', 'tags' => ['api', 'db']]]);
        $this->task('B', ['fields' => ['estimate' => 10, 'due_date' => '2027-01-05', 'priority' => 'High']]);
        $this->task('C');

        self::assertSame(['A'], $this->titles('fields[due_date][to]=2026-12-31'));
        self::assertSame(['B'], $this->titles('fields[estimate][from]=3'), 'Compared as numbers, not as texts.');
        self::assertSame(['A', 'B'], $this->titles('fields[estimate][from]=2&fields[estimate][to]=10'));
        self::assertSame(['A'], $this->titles('fields[tags]=DB'));
        self::assertSame(['B'], $this->titles('fields[priority]=high&fields[due_date][set]=true'));
        self::assertSame(['A', 'C'], $this->titles('fields[priority][set]=false'));
        self::assertSame([], $this->titles('fields[priority]=High&fields[tags]=api'));

        foreach (['fields[nope]=1', 'fields[priority]=Highest', 'fields[priority][from]=Low', 'fields[estimate]=many', 'fields[estimate][min]=1', 'fields[estimate][set]=no', 'fields[estimate]=', 'fields=x'] as $wrong) {
            $this->call(422, 'GET', $this->project.'/tasks?'.$wrong, $this->owner);
        }
    }

    public function testOneFilterWorksAcrossProjects(): void
    {
        $this->task('Web', ['fields' => ['due_date' => '2026-12-30', 'priority' => 'High']]);
        $app = $this->newProject('APP');
        $this->call(201, 'POST', $app.'/tasks', $this->owner, ['title' => 'App', 'fields' => ['due_date' => '2026-12-29']]);
        $size = $this->call(201, 'POST', $app.'/fields', $this->owner, ['key' => 'size', 'name' => 'Size', 'type' => 'choice', 'options' => ['S', 'L']]);
        $this->call(201, 'POST', $this->project.'/fields', $this->owner, ['key' => 'size', 'name' => 'Size', 'type' => 'number']);
        $this->call(201, 'POST', $app.'/tasks', $this->owner, ['title' => 'Large', 'fields' => ['size' => 'L']]);
        $this->call(201, 'POST', $this->project.'/tasks', $this->owner, ['title' => 'Sized', 'fields' => ['size' => 7]]);
        self::assertSame(['S', 'L'], $size['options']);

        $all = fn (string $query, string $token): array => array_column($this->call(200, 'GET', '/tasks?'.$query, $token)['items'], 'title');
        self::assertSame(['Web', 'App'], $all('fields[due_date][to]=2026-12-31', $this->owner));
        self::assertSame(['Web'], $all('fields[due_date][to]=2026-12-31', $this->bob), 'Foreign projects stay invisible.');
        self::assertSame(['Large'], $all('fields[size]=L', $this->owner), 'The same key may have another type elsewhere.');
        self::assertSame(['Sized'], $all('fields[size]=7', $this->owner));
        $this->call(422, 'GET', '/tasks?fields[size]=XXL', $this->owner);
    }

    public function testProjectShapesItsOwnFields(): void
    {
        $path = $this->project.'/fields';
        self::assertSame('permission_required', $this->call(403, 'POST', $path, $this->bob, ['key' => 'client', 'name' => 'Client', 'type' => 'text'])['code']);

        $field = $this->call(201, 'POST', $path, $this->owner, ['key' => 'client', 'name' => 'Client', 'type' => 'text', 'position' => 0]);
        self::assertSame(['Client', 'text', null, 0], [$field['name'], $field['type'], $field['options'], $field['position']]);
        self::assertSame('client', array_key_first($this->task('Ordered')['fields']));
        self::assertSame('Acme', $this->task('Named', ['fields' => ['client' => ' Acme ']])['fields']['client']);

        self::assertSame('Customer', $this->call(200, 'PATCH', $path.'/'.$field['id'], $this->owner, ['name' => 'Customer'])['name']);
        self::assertSame('field_key_taken', $this->call(409, 'POST', $path, $this->owner, ['key' => 'client', 'name' => 'x', 'type' => 'text'])['code']);
        foreach ([['key' => 'Bad key', 'type' => 'text'], ['key' => 'a', 'type' => 'money'], ['key' => 'a', 'type' => 'choice'], ['key' => 'a', 'type' => 'choice', 'options' => ['X', 'x']], ['key' => 'a', 'type' => 'text', 'options' => ['X']]] as $wrong) {
            $this->call(422, 'POST', $path, $this->owner, $wrong + ['name' => 'x']);
        }
        $this->call(422, 'PATCH', $path.'/'.$field['id'], $this->owner, ['type' => 'number']);
    }

    public function testRenamedOptionReachesEveryTaskAndHistoryKeepsTheOldName(): void
    {
        $task = $this->task('Hot', ['fields' => ['priority' => 'Urgent']]);
        $path = $this->project.'/fields/'.$this->fields['priority'];
        $options = ['Low', 'Normal', 'High', 'Now'];

        self::assertSame('option_in_use', $this->call(409, 'PATCH', $path, $this->owner, ['options' => $options])['code']);
        $this->call(422, 'PATCH', $path, $this->owner, ['options' => $options, 'replace_options' => ['Urgent' => 'Never']]);
        $this->call(422, 'PATCH', $path, $this->owner, ['options' => $options, 'replace_options' => ['Low' => 'Now']]);
        $this->call(200, 'PATCH', $path, $this->owner, ['options' => $options, 'replace_options' => ['Urgent' => 'Now']]);

        $now = $this->call(200, 'GET', '/tasks/'.$task['id'], $this->owner);
        self::assertSame(['Now', 2], [$now['fields']['priority'], $now['version']]);
        self::assertSame(['fields.priority' => ['from' => 'Urgent', 'to' => 'Now']], $this->events('/tasks/'.$task['id'])[1]['changes']);
        $this->call(200, 'PATCH', $path, $this->owner, ['options' => ['Normal', 'High', 'Now']]);
    }

    public function testDeletedFieldLeavesItsValuesInTheJournal(): void
    {
        $task = $this->task('Tagged', ['fields' => ['tags' => ['a', 'b']]]);
        $path = $this->project.'/fields/'.$this->fields['tags'];

        self::assertSame('field_in_use', $this->call(409, 'DELETE', $path, $this->owner)['code']);
        $this->call(204, 'DELETE', $path.'?with_values=true', $this->owner);
        $this->call(204, 'DELETE', $this->project.'/fields/'.$this->fields['estimate'], $this->owner);

        $now = $this->call(200, 'GET', '/tasks/'.$task['id'], $this->owner);
        self::assertSame([['type', 'priority', 'due_date'], 2], [array_keys($now['fields']), $now['version']]);
        self::assertSame(['fields.tags' => ['from' => ['a', 'b'], 'to' => null]], $this->events('/tasks/'.$task['id'])[1]['changes']);
        self::assertSame(['task.changed', 'field.deleted', 'field.deleted'], array_column(\array_slice($this->events($this->project), -3), 'action'));
    }

    public function testFieldOfAnotherProjectDoesNotFit(): void
    {
        $other = $this->newProject('APP');
        $this->call(404, 'PATCH', $other.'/fields/'.$this->fields['tags'], $this->owner, ['name' => 'Mine']);
        $this->call(404, 'DELETE', $other.'/fields/'.$this->fields['tags'], $this->owner);
    }

    public function testStaleVersionWritesNoValue(): void
    {
        $task = $this->task('Safe', ['fields' => ['estimate' => 1]]);
        $this->changeTask($task, ['fields' => ['estimate' => 2]]);
        $refusal = $this->call(409, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => 1, 'fields' => ['estimate' => 9]]);

        self::assertSame(2, $refusal['current']['fields']['estimate']);
    }

    /** @return list<string> */
    private function titles(string $query): array
    {
        return array_column($this->call(200, 'GET', $this->project.'/tasks?'.$query, $this->owner)['items'], 'title');
    }
}
