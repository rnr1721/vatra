<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Access\Limits;
use App\Domain\Shared\Uuid;

use Doctrine\DBAL\Connection;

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

    public function testTokenStopsWorkingByItself(): void
    {
        $token = $this->call(201, 'POST', '/me/tokens', $this->owner, ['title' => 'For a week', 'expires_in_days' => 7])['token'];
        $list = array_column($this->call(200, 'GET', '/me/tokens', $token)['items'], null, 'title');
        self::assertSame(7 * 86400, strtotime($list['For a week']['expires_at']) - strtotime($list['For a week']['created_at']));
        self::assertNull($list['First access']['expires_at']);

        $this->service(Connection::class)->executeStatement("UPDATE credential SET expires_at = '2026-01-01 00:00:00' WHERE title = 'For a week'");

        $this->call(401, 'GET', '/me', $token);
        self::assertNotContains('For a week', array_column($this->call(200, 'GET', '/me/tokens', $this->owner)['items'], 'title'));
        foreach ([0, 367] as $days) {
            self::assertSame('invalid_expiry', $this->call(422, 'POST', '/me/tokens', $this->owner, ['title' => 'Wrong', 'expires_in_days' => $days])['code']);
        }
    }

    public function testListShowsWhatIsNotUsedAnyMore(): void
    {
        $token = $this->call(201, 'POST', '/me/tokens', $this->owner, ['title' => 'Laptop'])['token'];
        $used = fn (): array => array_column($this->call(200, 'GET', '/me/tokens', $this->owner)['items'], 'last_used_at', 'title');
        self::assertNull($used()['Laptop']);

        $this->call(200, 'GET', '/me', $token);
        self::assertNotNull($first = $used()['Laptop']);

        // Within an hour nothing is written again, later it is.
        $connection = $this->service(Connection::class);
        $recent = (new \DateTimeImmutable('-50 minutes'))->format('Y-m-d H:i:s');
        $connection->executeStatement("UPDATE credential SET last_used_at = ? WHERE title = 'Laptop'", [$recent]);
        $this->call(200, 'GET', '/me', $token);
        self::assertLessThan($first, $used()['Laptop']);
        $connection->executeStatement("UPDATE credential SET last_used_at = '2026-01-01 00:00:00' WHERE title = 'Laptop'");
        $this->call(200, 'GET', '/me', $token);
        self::assertGreaterThanOrEqual($first, $used()['Laptop']);
    }
}
