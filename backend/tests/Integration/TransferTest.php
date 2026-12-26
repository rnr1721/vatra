<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Shared\DomainError;
use App\Infrastructure\Persistence\Transfer;

final class TransferTest extends ProjectApiTestCase
{
    public function testEverythingComesOutTheSameAndGoesOn(): void
    {
        $child = $this->task("Ещё \"одна\" 🔥\n%_!", ['fields' => ['estimate' => 2.5, 'tags' => ['a', 'b']]]);
        $parent = $this->task('Later but above');
        $this->changeTask($child, ['parent_id' => $parent['id']]);
        $first = $this->call(201, 'POST', '/tasks/'.$child['id'].'/comments', $this->bob, ['body' => 'Hi', 'mentions' => [$this->ownerId]]);
        $old = $this->call(201, 'POST', $this->project.'/decisions', $this->owner, ['what' => 'Old', 'why' => 'Because', 'accept' => true]);
        $this->call(201, 'POST', $this->project.'/decisions', $this->owner, ['what' => 'New', 'why' => 'Better', 'accept' => true, 'replaces_id' => $old['id'], 'source_comment_ids' => [$first['id']], 'task_id' => $child['id']]);
        $see = fn (): array => array_map(fn (string $path): array => $this->call(200, 'GET', $path, $this->bob), ['/tasks/'.$child['id'].'/context', $this->project.'/events?limit=200', $this->project, '/inbox', '/decisions', '/tasks?search=еще']);
        $before = $see();
        $lines = $this->export();

        [$bob, $project] = [$this->bob, $this->project];
        $this->setUp(); // Someone else's database
        $fresh = $this->export();
        try {
            $this->service(Transfer::class)->import($lines);
            self::fail('This database is not empty.');
        } catch (DomainError $error) {
            self::assertSame('not_empty', $error->errorCode);
        }
        self::assertCount(\count($fresh), $this->export(), 'And nothing has been touched.');

        $this->clean();
        foreach ([
            'incomplete' => \array_slice($lines, 0, -1),
            'not_an_export' => ['{"a":1}'],
            'damaged' => [$lines[0], '["nowhere",{}]'],
            'different_versions' => ['{"vatra":1,"schema":"Old"}'],
            'not_the_same' => array_values(array_filter($lines, static fn (string $l): bool => !str_starts_with($l, '["inbox"'))),
        ] as $code => $bad) {
            try {
                $this->service(Transfer::class)->import($bad);
                self::fail($code);
            } catch (DomainError $error) {
                self::assertSame($code, $error->errorCode);
            }
        }

        $this->service(Transfer::class)->import($lines);
        [$this->bob, $this->project] = [$bob, $project];
        self::assertSame(sorted($lines), sorted($this->export()));
        self::assertEquals($before, $see(), 'Tokens work, and everyone sees the same.');
        self::assertSame('WEB-3', $this->call(201, 'POST', $this->project.'/tasks', $this->bob, ['title' => 'Goes on'])['key']);
    }

    /** @return list<string> */
    private function export(): array
    {
        $lines = [];
        $this->service(Transfer::class)->export(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        return $lines;
    }
}

/**
 * @param list<string> $lines
 *
 * @return list<string>
 */
function sorted(array $lines): array
{
    sort($lines);

    return $lines;
}
