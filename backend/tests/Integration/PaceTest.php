<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Shared\Clock;
use App\Application\Task\Pace;
use App\Domain\Journal\EventRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

final class PaceTest extends ProjectApiTestCase
{
    public function testWhoeverGoesInCirclesIsStoppedAndOthersAreNot(): void
    {
        $task = $this->task('Ping');
        $comments = '/tasks/'.$task['id'].'/comments';
        for ($i = 0; $i < 60; ++$i) {
            $this->call(201, 'POST', $comments, $this->bob, ['body' => 'Pong '.$i]);
        }

        $answer = $this->request('POST', '/api/v1'.$comments, $this->bob, ['body' => 'Pong']);
        self::assertSame([429, 'going_in_circles'], [$answer->getStatusCode(), self::json($answer)['code']]);
        self::assertGreaterThan(3500, (int) $answer->headers->get('Retry-After'));
        self::assertLessThanOrEqual(3600, (int) $answer->headers->get('Retry-After'));
        $this->call(429, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => 1, 'title' => 'Pong']);
        $this->call(200, 'PATCH', '/tasks/'.$task['id'], $this->bob, ['version' => 1, 'title' => 'Ping']);

        $this->call(201, 'POST', $comments, $this->owner, ['body' => 'Stop, both of you.']);
        $this->call(201, 'POST', '/tasks/'.$this->task('Another')['id'].'/comments', $this->bob, ['body' => 'Work goes on.']);
    }

    public function testTheHourPassesAndTheLimitCanBeLifted(): void
    {
        $task = Uuid::fromString($this->task('Ping')['id']);
        $owner = Uuid::fromString($this->ownerId);
        $events = $this->service(EventRepository::class);
        $at = static fn (string $when): Clock => new readonly class($when) implements Clock {
            public function __construct(private string $when)
            {
            }

            public function now(): \DateTimeImmutable
            {
                return new \DateTimeImmutable($this->when);
            }
        };

        (new Pace($events, $at('now'), 2))->assertCalm($owner, $task);
        (new Pace($events, $at('now'), 0))->assertCalm($owner, $task);
        (new Pace($events, $at('+61 minutes'), 1))->assertCalm($owner, $task);
        $this->expectException(DomainError::class);
        (new Pace($events, $at('now'), 1))->assertCalm($owner, $task);
    }
}
