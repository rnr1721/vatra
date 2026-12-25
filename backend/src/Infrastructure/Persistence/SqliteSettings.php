<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * By default SQLite does not check foreign keys and blocks reads during a write.
 * Turns on the checks, the WAL journal and waiting for the write lock.
 */
final class SqliteSettings implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                $connection = parent::connect($params);
                if (str_contains($params['driver'] ?? '', 'sqlite')) {
                    $connection->exec('PRAGMA foreign_keys = ON');
                    $connection->exec('PRAGMA busy_timeout = 5000');
                    $connection->exec('PRAGMA journal_mode = WAL');
                }

                return $connection;
            }
        };
    }
}
