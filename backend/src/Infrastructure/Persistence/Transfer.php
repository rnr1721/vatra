<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Shared\DomainError;
use App\Application\Shared\FileStorage;
use App\Domain\Shared\Uuid;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\BigIntType;
use Doctrine\DBAL\Types\BooleanType;
use Doctrine\DBAL\Types\FloatType;
use Doctrine\DBAL\Types\IntegerType;
use Doctrine\DBAL\Types\SmallIntType;
use Doctrine\DBAL\Types\Types;

/**
 * The whole database as lines of JSON, readable without Vatra and the same from SQLite and PostgreSQL.
 *
 * First comes the version, then the rows, then how many there were and a digest of every table.
 * Whoever reads the file back counts again from what is really in the new database, so a loss cannot go unnoticed.
 */
final readonly class Transfer
{
    private const string VERSIONS = 'doctrine_migration_versions';
    private const int FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION;

    /** Divisible by three, so that pieces in Base64 fit together. */
    private const int PIECE = 768 * 1024;

    public function __construct(private Connection $connection, private FileStorage $files)
    {
    }

    /**
     * @param callable(string): void $write one line
     *
     * @return list<string> names of files that the database knows and the disk does not have
     */
    public function export(callable $write): array
    {
        $lost = [];
        // One transaction, so that the parts fit together even if someone keeps working.
        $this->connection->transactional(function () use ($write, &$lost): void {
            if ($this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
                $this->connection->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            }
            $write(json_encode(['vatra' => 1, 'schema' => $this->version()], self::FLAGS));
            $tables = [];
            foreach ($this->tables() as $name => $table) {
                $tables[$name] = $this->digest($table, static fn (array $row) => $write(json_encode([$name, $row], self::FLAGS)));
            }
            $lost = $this->exportFiles($write);
            $write(json_encode(['end' => $tables], self::FLAGS));
        });

        return $lost;
    }

    /**
     * @param iterable<string> $lines
     *
     * @return array<string, int> rows by table
     */
    public function import(iterable $lines): array
    {
        $saved = [];
        try {
            return $this->importAll($lines, $saved);
        } catch (\Throwable $error) {
            array_map($this->files->delete(...), $saved);

            throw $error;
        }
    }

    /**
     * @param iterable<string> $lines
     * @param list<Uuid>       $saved files that have been written
     *
     * @return array<string, int>
     */
    private function importAll(iterable $lines, array &$saved): array
    {
        return $this->connection->transactional(function () use ($lines, &$saved): array {
            $file = null;
            $tables = $this->tables();
            if (0 !== (int) $this->connection->fetchOne('SELECT COUNT(*) FROM actor')) {
                throw new DomainError('not_empty', 'This database already has participants. Everything can be moved only into an empty one, so that nothing is mixed or overwritten.');
            }
            $end = null;
            $version = null;
            $later = [];
            foreach ($lines as $line) {
                if ('' === trim($line)) {
                    continue;
                }
                $data = json_decode($line, true);
                if (null === $version) {
                    $version = \is_array($data) && 1 === ($data['vatra'] ?? null) ? (string) $data['schema'] : throw new DomainError('not_an_export', 'This is not a file made by app:export.');
                    if ($version !== $this->version()) {
                        throw new DomainError('different_versions', \sprintf('The file was made by another version of Vatra (%s, and here it is %s). Update both to the same one and export again.', $version, $this->version()));
                    }
                } elseif (isset($data['end'])) {
                    $end = $data['end'];
                } elseif (isset($data['file'])) {
                    $file ??= tmpfile() ?: throw new \RuntimeException('Cannot create a temporary file.');
                    fwrite($file, (string) base64_decode((string) ($data['data'] ?? ''), true));
                    if ($data['last'] ?? false) {
                        $this->importFile(Uuid::fromString($data['file']), $file, $saved);
                        $file = null;
                    }
                } elseif (\is_array($data) && isset($data[0], $data[1], $tables[$data[0]])) {
                    $this->insert($tables[$data[0]], $data[1], $later);
                } else {
                    throw new DomainError('damaged', 'A line of the file cannot be read. Export again.');
                }
            }
            if (null === $end) {
                throw new DomainError('incomplete', 'The file ends too early. Export again.');
            }
            // A task may stand under one that was created later, so these links come when all rows are there.
            foreach ($later as [$table, $id, $links]) {
                $this->connection->update($table, $links, ['id' => $id]);
            }
            $rows = [];
            foreach ($tables as $name => $table) {
                $found = $this->digest($table);
                if ($found !== ($end[$name] ?? [0, ''])) {
                    throw new DomainError('not_the_same', \sprintf('The table "%s" did not come out the same, so nothing has been written. Please report this as a bug.', $name));
                }
                $rows[$name] = $found[0];
            }

            return $rows;
        });
    }

    /**
     * Counts rows and folds them into one digest. The order does not matter, because databases sort differently.
     *
     * @param (callable(array<string, mixed>): void)|null $see
     *
     * @return array{int, string}
     */
    private function digest(Table $table, ?callable $see = null): array
    {
        $count = 0;
        $digest = str_repeat("\0", 32);
        foreach ($this->connection->iterateAssociative('SELECT * FROM '.$table->getName()) as $raw) {
            $row = [];
            foreach ($table->getColumns() as $column) {
                $row[$column->getName()] = $this->plain($column->getType()::class, $raw[$column->getName()]);
            }
            ksort($row);
            ++$count;
            $digest ^= hash('sha256', json_encode($row, self::FLAGS), true);
            if (null !== $see) {
                $see($row);
            }
        }

        return [$count, 0 === $count ? '' : bin2hex($digest)];
    }

    /** SQLite says 1 where PostgreSQL says true, and numbers may come as texts. */
    private function plain(string $type, mixed $value): mixed
    {
        return null === $value ? null : match ($type) {
            BooleanType::class => (bool) $value,
            IntegerType::class, BigIntType::class, SmallIntType::class => (int) $value,
            FloatType::class => (float) $value,
            default => (string) $value,
        };
    }

    /**
     * @param array<string, mixed>                                    $row
     * @param list<array{string, string, array<string, string|null>}> $later
     */
    private function insert(Table $table, array $row, array &$later): void
    {
        $links = [];
        foreach ($table->getForeignKeys() as $key) {
            $column = $key->getLocalColumns()[0];
            if ($key->getForeignTableName() === $table->getName() && null !== ($row[$column] ?? null)) {
                $links[$column] = $row[$column];
                $row[$column] = null;
            }
        }
        if ([] !== $links) {
            $later[] = [$table->getName(), $row['id'], $links];
        }
        $this->connection->insert($table->getName(), $row, array_map(static fn (mixed $v): ParameterType|string => match (true) {
            \is_bool($v) => ParameterType::BOOLEAN,
            \is_int($v) => ParameterType::INTEGER,
            \is_float($v) => Types::FLOAT,
            null === $v => ParameterType::NULL,
            default => ParameterType::STRING,
        }, $row));
    }

    /** @return array<string, Table> in such an order that a row comes after those it refers to */
    private function tables(): array
    {
        $left = [];
        foreach ($this->connection->createSchemaManager()->introspectSchema()->getTables() as $table) {
            if (self::VERSIONS !== $table->getName()) {
                $left[$table->getName()] = $table;
            }
        }
        $ordered = [];
        while ([] !== $left) {
            $before = \count($left);
            foreach ($left as $name => $table) {
                foreach ($table->getForeignKeys() as $key) {
                    if ($key->getForeignTableName() !== $name && isset($left[$key->getForeignTableName()])) {
                        continue 2;
                    }
                }
                $ordered[$name] = $table;
                unset($left[$name]);
            }
            if ($before === \count($left)) {
                throw new \LogicException('Tables refer to each other in a circle: '.implode(', ', array_keys($left)));
            }
        }

        return $ordered;
    }

    private function version(): string
    {
        return (string) $this->connection->fetchOne('SELECT MAX(version) FROM '.self::VERSIONS);
    }

    /**
     * @param callable(string): void $write
     *
     * @return list<string>
     */
    private function exportFiles(callable $write): array
    {
        $lost = [];
        foreach ($this->connection->iterateKeyValue('SELECT id, name FROM task_attachment ORDER BY id') as $id => $name) {
            $file = $this->files->open(Uuid::fromString($id));
            if (null === $file) {
                $lost[] = $name;
                continue;
            }
            do {
                $piece = (string) stream_get_contents($file, self::PIECE);
                $isLast = feof($file) || '' === $piece;
                $write(json_encode(['file' => $id, 'data' => base64_encode($piece)] + ($isLast ? ['last' => true] : []), self::FLAGS));
            } while (!$isLast);
            fclose($file);
        }

        return $lost;
    }

    /**
     * @param resource   $file
     * @param list<Uuid> $saved
     */
    private function importFile(Uuid $id, $file, array &$saved): void
    {
        $expected = $this->connection->fetchOne('SELECT sha256 FROM task_attachment WHERE id = ?', [$id->value]);
        rewind($file);
        $saved[] = $id;
        [, $sha256] = $this->files->save($id, $file, \PHP_INT_MAX);
        if ($expected !== $sha256) {
            throw new DomainError('not_the_same', 'A file of a task did not come out the same, so nothing has been written. Export again.');
        }
    }
}
