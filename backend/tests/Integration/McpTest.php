<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Infrastructure\Mcp\Tool;
use App\Infrastructure\Mcp\Toolbox;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class McpTest extends ProjectApiTestCase
{
    private const string VERSION = '2026-07-28';

    public function testDiscoveryAndTheListOfTools(): void
    {
        $discovered = $this->ask('server/discover');
        self::assertSame(['complete', self::VERSION, 'public'], [$discovered['resultType'], $discovered['supportedVersions'][0], $discovered['cacheScope']]);
        self::assertSame('vatra', $discovered['_meta']['io.modelcontextprotocol/serverInfo']['name']);

        $tools = $this->ask('tools/list')['tools'];
        self::assertSame($tools, $this->ask('tools/list')['tools']);
        self::assertLessThanOrEqual(20, \count($tools), 'Every tool takes a place in the attention of a model.');
        foreach ($tools as $tool) {
            self::assertMatchesRegularExpression('/^[a-z_]{1,64}$/', $tool['name']);
            self::assertNotEmpty($tool['description']);
            self::assertSame([], array_diff($tool['inputSchema']['required'], array_keys($tool['inputSchema']['properties'])), $tool['name']);
        }
    }

    /** A tool that points to a path or an argument that does not exist would fail only in someone's hands. */
    public function testEveryToolMatchesTheApi(): void
    {
        $paths = [];
        foreach (self::json($this->request('GET', '/api/v1'))['paths'] as $path) {
            $paths[] = $path['method'].' '.preg_replace('/\{\w+\}/', '{}', $path['path']);
        }
        $toolbox = new Toolbox();
        foreach ($toolbox->definitions() as $definition) {
            $tool = $toolbox->find($definition['name']);
            if (null === $tool) {
                continue;
            }
            foreach ($this->variants($tool) as $variant) {
                self::assertContains($tool->method.' '.$variant, $paths, $tool->name);
            }
        }
    }

    public function testParticipantWorksWithToolsAlone(): void
    {
        $project = $this->tool('list_projects', [])['items'][0]['id'];
        $progress = array_column($this->tool('get_project_settings', ['project_id' => $project, 'what' => 'statuses'])['items'], 'id', 'name')['In progress'];
        $task = $this->tool('create_task', ['project_id' => $project, 'title' => 'Через MCP', 'fields' => ['priority' => 'High', 'estimate' => 1.5]]);
        $task = $this->tool('update_task', ['task_id' => $task['id'], 'version' => 1, 'assignee_id' => $this->bobId, 'status_id' => $progress, 'note' => 'Starting.']);
        $this->tool('add_comment', ['task_id' => $task['id'], 'body' => 'Half done.']);

        self::assertSame(['Через MCP'], array_column($this->tool('list_tasks', ['assignee' => 'me', 'fields' => ['priority' => 'High', 'estimate' => ['from' => 1]]])['items'], 'title'));
        self::assertSame([], $this->tool('list_tasks', ['project_id' => $project, 'fields' => ['priority' => ['set' => false]]])['items']);
        $context = $this->tool('get_task', ['task_id' => $task['id']]);
        self::assertSame(['Half done.', 'Starting.'], [$context['comments'][0]['body'], $context['events'][1]['note']]);
        self::assertSame($this->events('/tasks/'.$task['id']), \array_slice($this->tool('read_journal', ['project_id' => $project])['items'], -3), 'The journal is the same whichever way one came.');

        $decision = $this->tool('propose_decision', ['project_id' => $project, 'what' => 'Tools', 'why' => 'Easier']);
        self::assertSame('withdrawn', $this->tool('answer_decision', ['decision_id' => $decision['id'], 'answer' => 'withdraw'])['state']);
    }

    public function testRulesHoldHereToo(): void
    {
        $role = $this->tool('api_request', ['method' => 'POST', 'path' => '/api/v1'.$this->project.'/roles', 'body' => ['name' => 'Reviewer', 'permissions' => []]], $this->owner)['id'];
        $this->roles['Reviewer'] = $role;
        [$rita] = $this->join('Rita', 'Reviewer');
        $this->call(201, 'POST', $this->project.'/rules', $this->owner, ['name' => 'Gate', 'effect' => 'approval', 'approver_role_id' => $role, 'becomes' => ['status_class' => 'done']]);
        $task = $this->task('Gated');

        $text = $this->callTool('update_task', ['task_id' => $task['id'], 'version' => 1, 'status_id' => $this->statuses['Done']])['content'][0]['text'];
        self::assertStringStartsWith('NOT DONE YET', $text);
        $request = $this->tool('list_approvals', ['waiting_for' => 'me'], $rita)['items'][0];
        self::assertSame('approved', $this->tool('answer_approval', ['approval_id' => $request['id'], 'answer' => 'approve'], $rita)['state']);
        self::assertSame('done', $this->call(200, 'GET', '/tasks/'.$task['id'], $this->bob)['status']['class']);
    }

    public function testMistakesComeBackAsAdvice(): void
    {
        $task = $this->task('Old', [], $this->bob);
        $this->changeTask($task, ['title' => 'New']);
        [$eve] = $this->join('Eve', null);

        foreach ([
            ['version_conflict', 'update_task', ['task_id' => $task['id'], 'version' => 1, 'title' => 'Late'], $this->bob],
            ['not_found', 'get_task', ['task_id' => $task['id']], $eve],
            ['permission_required', 'api_request', ['method' => 'PATCH', 'path' => '/api/v1'.$this->project, 'body' => ['name' => 'Mine']], $this->bob],
            ['field_required', 'get_task', [], $this->bob],
            ['unknown_field', 'get_task', ['id' => $task['id']], $this->bob],
            ['invalid_field', 'answer_approval', ['approval_id' => $task['id'], 'answer' => 'approve/../cancel'], $this->bob],
            ['invalid_field', 'api_request', ['method' => 'GET', 'path' => '/mcp'], $this->bob],
            ['invalid_field', 'api_request', ['method' => 'GET', 'path' => 'http://example.com/api/v1'], $this->bob],
            ['invalid_id', 'get_task', ['task_id' => '../projects'], $this->bob],
            ['not_found', 'get_task', ['task_id' => 'WEB-99'], $this->bob],
            ['not_found', 'get_task', ['task_id' => 'WEB-1'], $eve],
            ['not_found', 'create_task', ['project_id' => 'NONE', 'title' => 'x'], $this->bob],
            ['invalid_id', 'get_task', ['task_id' => 'web-1'], $this->bob],
        ] as [$code, $tool, $arguments, $token]) {
            $result = $this->callTool($tool, $arguments, $token);
            self::assertTrue($result['isError'], $tool);
            self::assertSame($code, json_decode($result['content'][0]['text'], true)['code'], $tool.json_encode($arguments));
        }
    }

    public function testKeysAreAsGoodAsIds(): void
    {
        $goal = $this->tool('create_task', ['project_id' => 'WEB', 'title' => 'Goal']);
        $part = $this->tool('create_task', ['project_id' => 'WEB', 'title' => 'Part', 'parent_id' => $goal['key']]);
        self::assertSame($goal['id'], $part['parent_id']);
        self::assertSame('Part', $this->tool('get_task', ['task_id' => $part['key']])['task']['title']);
        self::assertSame(['Part'], array_column($this->tool('list_tasks', ['project_id' => 'WEB', 'parent' => $goal['key']])['items'], 'title'));
        self::assertSame(['Goal'], array_column($this->tool('list_tasks', ['parent' => 'none'])['items'], 'title'));

        $second = '/workspaces/'.$this->call(201, 'POST', '/workspaces', $this->owner, ['name' => 'Second'])['id'];
        $this->call(201, 'POST', $second.'/projects', $this->owner, ['key' => 'WEB', 'name' => 'Another']);
        $result = $this->callTool('get_task', ['task_id' => 'WEB-1'], $this->owner);
        self::assertSame('ambiguous_key', json_decode($result['content'][0]['text'], true)['code']);
    }

    public function testRepeatedCallWithAKeyHappensOnce(): void
    {
        $arguments = ['project_id' => basename($this->project), 'title' => 'Once', Tool::KEY => 'k'];
        self::assertSame($this->tool('create_task', $arguments), $this->tool('create_task', $arguments));
        self::assertCount(1, $this->call(200, 'GET', $this->project.'/tasks', $this->bob)['items']);
    }

    public function testClientsOfEarlierVersionsAreServed(): void
    {
        $hello = self::json($this->rpc(['id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'old', 'version' => '1']]], []))['result'];
        self::assertSame(['2025-06-18', 'vatra'], [$hello['protocolVersion'], $hello['serverInfo']['name']]);
        self::assertSame(202, $this->rpc(['method' => 'notifications/initialized'], ['MCP-Protocol-Version' => '2025-06-18'])->getStatusCode());
        self::assertSame('{"jsonrpc":"2.0","id":2,"result":{}}', $this->rpc(['id' => 2, 'method' => 'ping'], ['MCP-Protocol-Version' => '2025-06-18'])->getContent());

        $call = self::json($this->rpc(['id' => 'a', 'method' => 'tools/call', 'params' => ['name' => 'who_am_i']], ['MCP-Protocol-Version' => '2025-11-25']));
        self::assertSame('a', $call['id']);
        self::assertSame('Bob', json_decode($call['result']['content'][0]['text'], true)['name']);
        self::assertArrayNotHasKey('resultType', $call['result']);
        $unknown = $this->rpc(['id' => 3, 'method' => 'resources/list'], []);
        self::assertSame([200, -32601], [$unknown->getStatusCode(), self::json($unknown)['error']['code']]);
        self::assertSame('2025-11-25', self::json($this->rpc(['id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2024-11-05']], []))['result']['protocolVersion']);
    }

    public function testProtocolIsKeptStrictly(): void
    {
        $meta = ['io.modelcontextprotocol/protocolVersion' => self::VERSION, 'io.modelcontextprotocol/clientCapabilities' => []];
        $headers = ['MCP-Protocol-Version' => self::VERSION, 'Mcp-Method' => 'tools/call', 'Mcp-Name' => 'who_am_i'];
        $call = ['id' => 7, 'method' => 'tools/call', 'params' => ['name' => 'who_am_i', '_meta' => $meta]];
        self::assertSame(200, $this->rpc($call, $headers)->getStatusCode());
        self::assertSame(200, $this->rpc($call, ['Mcp-Name' => '=?base64?'.base64_encode('who_am_i').'?='] + $headers)->getStatusCode());

        $old = $call;
        $old['params']['_meta']['io.modelcontextprotocol/protocolVersion'] = '1900-01-01';
        $bare = $call;
        unset($bare['params']['_meta']['io.modelcontextprotocol/clientCapabilities']);
        foreach ([
            'another tool in the header' => [400, -32020, $call, ['Mcp-Name' => 'get_task'] + $headers],
            'another method in the header' => [400, -32020, $call, ['Mcp-Method' => 'tools/list'] + $headers],
            'no headers' => [400, -32020, $call, []],
            'unknown version' => [400, -32022, $old, ['MCP-Protocol-Version' => '1900-01-01'] + $headers],
            'no capabilities' => [400, -32602, $bare, $headers],
            'unknown method' => [404, -32601, ['method' => 'prompts/list'] + $call, ['Mcp-Method' => 'prompts/list'] + $headers],
            'null id' => [400, -32600, ['id' => null] + $call, $headers],
            'strange site' => [403, -32600, $call, ['Origin' => 'https://evil.example'] + $headers],
        ] as $case => [$status, $code, $message, $with]) {
            $response = $this->rpc($message, $with);
            self::assertSame([$status, $code], [$response->getStatusCode(), self::json($response)['error']['code']], $case);
        }
        self::assertSame(200, $this->rpc($call, ['Origin' => 'http://localhost:6274'] + $headers)->getStatusCode());
        self::assertSame(-32700, self::json($this->raw('{oops', $headers))['error']['code']);
        self::assertSame(-32600, self::json($this->raw('[]', $headers))['error']['code']);
        self::assertSame(401, $this->raw('{}', $headers, 'vatra_wrong')->getStatusCode());
        self::assertSame(405, $this->request('GET', '/mcp', $this->bob)->getStatusCode());
        $unknown = self::json($this->rpc(['params' => ['name' => 'fly', '_meta' => $meta]] + $call, ['Mcp-Name' => 'fly'] + $headers));
        self::assertSame(-32602, $unknown['error']['code']);
    }

    /** @return list<string> every path a tool can turn into, with nameless ids */
    private function variants(Tool $tool): array
    {
        $variants = array_filter([$tool->path, $tool->wider]);
        foreach ($tool->properties as $name => $schema) {
            if (isset($schema['enum'])) {
                $variants = array_merge(...array_map(static fn (string $path): array => str_contains($path, '{'.$name.'}')
                    ? array_map(static fn (string $value): string => str_replace('{'.$name.'}', $value, $path), $schema['enum'])
                    : [$path], $variants));
            }
        }

        return array_values(array_unique(array_map(static fn (string $p): string => (string) preg_replace('/\{\w+\}/', '{}', $p), $variants)));
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function tool(string $name, array $arguments, ?string $token = null): array
    {
        $result = $this->callTool($name, $arguments, $token);
        self::assertFalse($result['isError'], $result['content'][0]['text']);

        return json_decode($result['content'][0]['text'], true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function callTool(string $name, array $arguments, ?string $token = null): array
    {
        return $this->ask('tools/call', ['name' => $name, 'arguments' => (object) $arguments], $token, ['Mcp-Name' => $name]);
    }

    /**
     * @param array<string, mixed>  $params
     * @param array<string, string> $headers
     *
     * @return array<string, mixed>
     */
    private function ask(string $method, array $params = [], ?string $token = null, array $headers = []): array
    {
        $params['_meta'] = ['io.modelcontextprotocol/protocolVersion' => self::VERSION, 'io.modelcontextprotocol/clientCapabilities' => new \stdClass()];
        $response = $this->rpc(['id' => 1, 'method' => $method, 'params' => $params], $headers + ['MCP-Protocol-Version' => self::VERSION, 'Mcp-Method' => $method], $token);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return self::json($response)['result'];
    }

    /**
     * @param array<string, mixed>  $message
     * @param array<string, string> $headers
     */
    private function rpc(array $message, array $headers, ?string $token = null): Response
    {
        return $this->raw(json_encode(['jsonrpc' => '2.0'] + $message, \JSON_THROW_ON_ERROR), $headers, $token);
    }

    /** @param array<string, string> $headers */
    private function raw(string $body, array $headers, ?string $token = null): Response
    {
        $request = Request::create('/mcp', 'POST', content: $body);
        $request->headers->add($headers + ['Authorization' => 'Bearer '.($token ?? $this->bob)]);

        return $this->handle($request);
    }
}
