<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Shared\Clock;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class IdempotencyKeys
{
    private const string KEEP = '-7 days';

    public function __construct(private Connection $connection, private Clock $clock)
    {
    }

    /**
     * @param callable(): Response         $action
     * @param callable(Response): ?string $storable the body as it may be stored
     */
    public function once(Uuid $actor, string $key, string $hash, callable $action, callable $storable): Response
    {
        $now = $this->clock->now();
        $this->connection->executeStatement(
            'DELETE FROM idempotency_key WHERE actor_id = ? AND created_at < ?',
            [$actor->value, $now->modify(self::KEEP)],
            [Types::STRING, Types::DATETIME_IMMUTABLE],
        );

        return $this->connection->transactional(function () use ($actor, $key, $hash, $action, $storable, $now): Response {
            // Both databases make a second request with the same key wait here until the first one ends.
            $isFirst = 1 === (int) $this->connection->executeStatement(
                'INSERT INTO idempotency_key (actor_id, request_key, request_hash, created_at) VALUES (?, ?, ?, ?) ON CONFLICT DO NOTHING',
                [$actor->value, $key, $hash, $now],
                [Types::STRING, Types::STRING, Types::STRING, Types::DATETIME_IMMUTABLE],
            );
            if (!$isFirst) {
                return $this->replay($actor, $key, $hash);
            }

            $response = $action();
            $this->connection->update(
                'idempotency_key',
                ['status' => $response->getStatusCode(), 'body' => $storable($response)],
                ['actor_id' => $actor->value, 'request_key' => $key],
            );

            return $response;
        });
    }

    private function replay(Uuid $actor, string $key, string $hash): Response
    {
        $saved = $this->connection->fetchAssociative(
            'SELECT request_hash, status, body FROM idempotency_key WHERE actor_id = ? AND request_key = ?',
            [$actor->value, $key],
        );
        if (false === $saved || $saved['request_hash'] !== $hash) {
            throw DomainError::conflict('idempotency_key_reused', 'This Idempotency-Key was already used for a different request. Use a new key.');
        }
        $headers = ['Idempotency-Replayed' => 'true'];

        return null === $saved['body']
            ? new Response(null, (int) $saved['status'], $headers)
            : new JsonResponse($saved['body'], (int) $saved['status'], $headers, true);
    }
}
