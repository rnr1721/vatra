<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Inbox\Reason;
use App\Domain\Journal\Action;
use App\Infrastructure\Mcp\Toolbox;
use App\Application\Access\RecoverAccess;
use App\Domain\Shared\Uuid;

/** Someone with only an address and a token must find the way without guessing. */
final class DiscoveryTest extends ProjectApiTestCase
{
    public function testIndexNeedsNoTokenAndExplainsEveryPath(): void
    {
        $index = self::json($this->request('GET', '/api/v1'));

        self::assertContains('/api/v1/tasks/{task}/events', array_column($index['paths'], 'path'));
        foreach ($index['paths'] as $path) {
            self::assertNotEmpty($path['summary'], $path['method'].' '.$path['path'].' has no summary.');
        }
        foreach ($index['start_with'] as $path) {
            self::assertSame(200, $this->request('GET', $path, $this->bob)->getStatusCode(), $path);
        }
    }

    public function testWrongPathShowsWhereToLook(): void
    {
        $problem = self::json($this->request('GET', '/api/v1/tasks/1/journal/x'));

        self::assertSame('unknown_path', $problem['code']);
        self::assertSame(200, $this->request('GET', $problem['index'])->getStatusCode());
    }

    public function testEveryLinkWorks(): void
    {
        $project = $this->call(200, 'GET', $this->project, $this->bob);
        $task = $this->task('Follow me');
        self::assertSame(['context', 'comments', 'attachments', 'events', 'decisions', 'approvals'], array_keys($task['links']));

        foreach ([...$project['links'], ...$task['links']] as $link) {
            self::assertSame(200, $this->request('GET', $link, $this->bob)->getStatusCode(), $link);
        }
    }

    public function testLostTokenIsReplacedOnTheServer(): void
    {
        $access = $this->service(RecoverAccess::class);
        self::assertSame(['Zoë', 'Bob'], array_map(static fn ($a): string => $a->name(), $access->actors()));

        $second = $access->newToken(Uuid::fromString($this->ownerId), false)->plain;
        $this->call(200, 'GET', '/me', $this->owner);
        $this->call(200, 'GET', '/me', $second);

        $third = $access->newToken(Uuid::fromString($this->ownerId), true)->plain;
        $this->call(401, 'GET', '/me', $this->owner);
        $this->call(401, 'GET', '/me', $second);
        self::assertSame($this->ownerId, $this->call(200, 'GET', '/me', $third)['id']);
        $this->call(200, 'GET', '/me', $this->bob);
    }

    /** Someone who writes a module or connects an agent has only the documentation. */
    public function testDocumentationNamesEverythingThatMayCome(): void
    {
        $docs = \dirname(__DIR__, 3).'/docs/';
        $modules = (string) file_get_contents($docs.'modules.md');
        foreach ([...Action::cases(), ...Reason::cases()] as $name) {
            self::assertStringContainsString('`'.$name->value.'`', $modules);
        }
        $agents = (string) file_get_contents($docs.'agents.md');
        foreach ((new Toolbox())->definitions() as $tool) {
            self::assertStringContainsString('`'.$tool['name'].'`', $agents);
        }
    }
}
