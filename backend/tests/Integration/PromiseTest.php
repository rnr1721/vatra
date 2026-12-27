<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Inbox\Reason;
use App\Domain\Journal\Action;
use App\Domain\Project\Permission;
use App\Domain\Workspace\WorkspaceAction;
use App\Infrastructure\Mcp\Toolbox;
use Symfony\Component\HttpFoundation\Request;

/**
 * What agents, modules and scripts of others rely on must not disappear by accident.
 * More may come at any time, so only what is missing is a failure. The list itself is in promise.json,
 * and new things get into it with a release: WRITE_PROMISE=1 vendor/bin/phpunit --filter PromiseTest
 */
final class PromiseTest extends ProjectApiTestCase
{
    private const string FILE = __DIR__.'/../promise.json';

    public function testNothingPromisedIsMissing(): void
    {
        $now = $this->whatThereIs();
        if (false !== getenv('WRITE_PROMISE')) {
            file_put_contents(self::FILE, json_encode($now, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES)."\n");
        }
        $promised = json_decode((string) file_get_contents(self::FILE), true, flags: \JSON_THROW_ON_ERROR);

        self::assertNotEmpty($promised);
        foreach ($promised as $what => $names) {
            self::assertSame([], array_values(array_diff($names, $now[$what] ?? [])), \sprintf('Others rely on these %s. If they really have to go, see "Changes" in docs/api.md.', $what));
        }
    }

    /** @return array<string, list<string>> */
    private function whatThereIs(): array
    {
        $paths = array_map(static fn (array $p): string => $p['method'].' '.$p['path'], $this->call(200, 'GET', '', $this->owner)['paths']);
        $tools = [];
        foreach ((new Toolbox())->definitions() as $described) {
            $tools[] = $described['name'];
            foreach (array_keys((array) ($described['inputSchema']['properties'] ?? [])) as $argument) {
                $tools[] = $described['name'].'.'.$argument;
            }
        }

        return array_map(static function (array $names): array {
            sort($names);

            return array_values(array_unique($names));
        }, [
            'paths' => $paths,
            'permissions' => array_column(Permission::cases(), 'value'),
            'actions in the journal of a project' => array_column(Action::cases(), 'value'),
            'actions in the journal of a workspace' => array_column(WorkspaceAction::cases(), 'value'),
            'reasons in the inbox' => array_column(Reason::cases(), 'value'),
            'MCP tools' => $tools,
            'fields in answers' => $this->fields(),
        ]);
    }

    /** @return list<string> like "task.status.class" */
    private function fields(): array
    {
        $task = $this->task('Promise', ['assignee_id' => $this->bobId, 'fields' => ['priority' => 'High']]);
        $this->call(201, 'POST', $this->project.'/rules', $this->owner, ['name' => 'Review', 'effect' => 'approval', 'approver_role_id' => $this->roles['Owner'], 'becomes' => ['status_class' => 'done']]);
        $approval = $this->call(202, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => 1, 'status_id' => $this->statuses['Done']]);
        $comment = $this->call(201, 'POST', '/tasks/'.$task['id'].'/comments', $this->bob, ['body' => 'Here', 'mentions' => [$this->ownerId]]);
        $decision = $this->call(201, 'POST', $this->project.'/decisions', $this->bob, ['what' => 'This', 'why' => 'That', 'task_id' => $task['id']]);
        $file = self::json($this->handle(Request::create('/api/v1/tasks/'.$task['id'].'/attachments?name=a.txt', 'POST', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->bob], content: 'x')));
        $first = fn (string $path): array => $this->call(200, 'GET', $path, $this->owner)['items'][0];
        $seen = [
            'health' => self::json($this->request('GET', '/api/v1/health')),
            'me' => $this->call(200, 'GET', '/me', $this->owner),
            'token' => $first('/me/tokens'),
            'workspace' => $first('/workspaces'),
            'workspace_member' => $first($this->workspace.'/members'),
            'workspace_event' => $first($this->workspace.'/events'),
            'invitation' => $this->call(201, 'POST', $this->workspace.'/invitations', $this->owner, []),
            'project' => $first('/projects'),
            'member' => $first($this->project.'/members'),
            'role' => $first($this->project.'/roles'),
            'status' => $first($this->project.'/statuses'),
            'field' => $first($this->project.'/fields'),
            'rule' => $first($this->project.'/rules'),
            'task' => $task,
            'comment' => $comment,
            'attachment' => $file,
            'approval' => $approval,
            'decision' => $decision,
            'event' => $first($this->project.'/events'),
            'inbox_item' => $first('/inbox'),
            'context' => $this->call(200, 'GET', '/tasks/'.$task['id'].'/context', $this->bob),
        ];
        $names = [];
        foreach ($seen as $name => $object) {
            self::collect($name, $object, $names);
        }

        return $names;
    }

    /** @param list<string> $names */
    private static function collect(string $path, mixed $value, array &$names): void
    {
        // Changes and fields of tasks are named by the project, not by us.
        if (!\is_array($value) || 1 === preg_match('/\.(changes|fields|incomplete)$/', $path)) {
            $names[] = $path;
        } elseif ([] === $value || array_is_list($value)) {
            $names[] = $path;
            isset($value[0]) && \is_array($value[0]) && self::collect($path.'[]', $value[0], $names);
        } else {
            foreach ($value as $key => $inner) {
                self::collect($path.'.'.$key, $inner, $names);
            }
        }
    }
}
