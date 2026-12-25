<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Shared\Uuid;
use Doctrine\DBAL\Connection;

/**
 * Takes the write lock with an update that changes nothing. It works the same in both databases:
 * PostgreSQL locks the row, SQLite locks writing. It must be the first statement of the transaction,
 * because everything read after it is fresh.
 */
final readonly class RowLock
{
    public function __construct(private Connection $connection)
    {
    }

    public function take(string $table, Uuid $id): void
    {
        $this->connection->executeStatement(\sprintf('UPDATE %s SET id = id WHERE id = ?', $table), [$id->value]);
    }
}
