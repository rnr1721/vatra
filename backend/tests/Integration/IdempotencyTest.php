<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;

final class IdempotencyTest extends ProjectApiTestCase
{
    public function testRepeatedRequestReturnsTheSameAnswerAndDoesNothing(): void
    {
        $first = $this->send('POST', $this->project.'/tasks', ['title' => 'Once'], 'k1');
        $second = $this->send('POST', $this->project.'/tasks', ['title' => 'Once'], 'k1');

        self::assertSame([201, 201], [$first->getStatusCode(), $second->getStatusCode()]);
        self::assertSame($first->getContent(), $second->getContent());
        self::assertNull($first->headers->get('Idempotency-Replayed'));
        self::assertSame('true', $second->headers->get('Idempotency-Replayed'));
        self::assertCount(1, $this->call(200, 'GET', $this->project.'/tasks', $this->owner)['items']);
        self::assertCount(1, $this->events('/tasks/'.self::json($first)['id']));
    }

    public function testKeyBelongsToOneRequestOfOneActor(): void
    {
        $this->send('POST', $this->project.'/tasks', ['title' => 'Once'], 'k1');

        $other = $this->send('POST', $this->project.'/tasks', ['title' => 'Different'], 'k1');
        self::assertSame([409, 'idempotency_key_reused'], [$other->getStatusCode(), self::json($other)['code']]);
        self::assertSame(201, $this->send('POST', $this->project.'/tasks', ['title' => 'Once'], 'k1', $this->bob)->getStatusCode());
        self::assertSame(422, $this->send('POST', $this->project.'/tasks', ['title' => 'x'], 'with space')->getStatusCode());
    }

    public function testRefusedRequestMayBeTriedAgain(): void
    {
        $body = ['name' => 'Rita', 'manager' => false];
        self::assertSame(403, $this->send('POST', $this->workspace.'/members', $body, 'k1', $this->bob)->getStatusCode());
        $this->call(200, 'PATCH', $this->workspace.'/members/'.$this->bobId, $this->owner, ['manager' => true]);
        self::assertSame(201, $this->send('POST', $this->workspace.'/members', $body, 'k1', $this->bob)->getStatusCode());
    }

    public function testAnswerWithoutABodyIsRepeatedToo(): void
    {
        $path = $this->project.'/members/'.$this->bobId;
        foreach ([1, 2] as $_) {
            self::assertSame(204, $this->send('DELETE', $path, null, 'k1')->getStatusCode());
        }
        $this->call(404, 'DELETE', $path, $this->owner);
    }

    public function testTokenIsNeverStored(): void
    {
        $first = self::json($this->send('POST', $this->workspace.'/members', ['name' => 'Rita'], 'k1'));
        $second = self::json($this->send('POST', $this->workspace.'/members', ['name' => 'Rita'], 'k1'));

        self::assertStringStartsWith('vatra_', $first['token']);
        self::assertNull($second['token']);
        self::assertSame($first['actor'], $second['actor']);
        $rows = json_encode($this->service(Connection::class)->fetchAllAssociative('SELECT * FROM idempotency_key'), \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($first['token'], $rows);
    }

    /** @param array<string, mixed>|null $body */
    private function send(string $method, string $path, ?array $body, string $key, ?string $token = null): Response
    {
        return $this->request($method, '/api/v1'.$path, $token ?? $this->owner, $body, ['Idempotency-Key' => $key]);
    }
}
