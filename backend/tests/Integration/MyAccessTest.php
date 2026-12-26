<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Access\Limits;
use App\Domain\Shared\Uuid;

final class MyAccessTest extends ProjectApiTestCase
{
    public function testTokensAreChangedWithoutAskingAnyone(): void
    {
        $laptop = $this->call(201, 'POST', '/me/tokens', $this->bob, ['title' => 'Laptop'])['token'];
        $tokens = $this->call(200, 'GET', '/me/tokens', $laptop)['items'];
        self::assertSame([['First access', false], ['Laptop', true]], array_map(static fn (array $t): array => [$t['title'], $t['current']], $tokens));

        $this->call(404, 'DELETE', '/me/tokens/'.$tokens[0]['id'], $this->owner);
        $this->call(204, 'DELETE', '/me/tokens/'.$tokens[0]['id'], $laptop);
        $this->call(401, 'GET', '/me', $this->bob);
        self::assertSame('last_token', $this->call(409, 'DELETE', '/me/tokens/'.$tokens[1]['id'], $laptop)['code']);
        $this->call(404, 'DELETE', '/me/tokens/'.$tokens[0]['id'], $laptop);
        $this->call(422, 'POST', '/me/tokens', $laptop, ['title' => ' ']);
    }

    public function testWhoeverGoesInCirclesStopsOnlyThemselves(): void
    {
        $this->service(Limits::class)->set(Uuid::fromString($this->bobId), 5);
        self::assertSame(5, $this->call(200, 'GET', '/me', $this->bob)['requests_per_minute']);
        for ($i = 0; $i < 4; ++$i) {
            $this->call(200, 'GET', '/me', $this->bob);
        }

        $refusal = $this->request('POST', '/api/v1'.$this->project.'/tasks', $this->bob, ['title' => 'Too fast']);
        self::assertSame([429, 'too_many_requests'], [$refusal->getStatusCode(), self::json($refusal)['code']]);
        self::assertEqualsWithDelta(12, (int) $refusal->headers->get('Retry-After'), 1);
        self::assertSame(429, $this->request('POST', '/mcp', $this->bob, [])->getStatusCode(), 'Another door, the same limit.');
        self::assertSame([], $this->call(200, 'GET', $this->project.'/tasks', $this->owner)['items'], 'Others do not notice.');

        $this->service(Limits::class)->set(Uuid::fromString($this->bobId), 0);
        $this->call(200, 'GET', '/me', $this->bob);
    }
}
