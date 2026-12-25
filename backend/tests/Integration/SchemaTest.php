<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\SchemaValidator;

final class SchemaTest extends ApiTestCase
{
    /** Migrations and entity mapping must not drift apart. */
    public function testMigrationsMatchMapping(): void
    {
        $em = $this->service(EntityManagerInterface::class);
        self::assertSame([], (new SchemaValidator($em))->validateMapping());

        // The mapping deliberately knows nothing about foreign keys and the migrations table.
        $expected = (new SchemaTool($em))->getSchemaFromMetadata($em->getMetadataFactory()->getAllMetadata());
        $actual = $em->getConnection()->createSchemaManager()->introspectSchema();
        foreach ($expected->getTables() as $table) {
            $name = $table->getObjectName()->toString();
            self::assertTrue($actual->hasTable($name), $name);
            $real = $actual->getTable($name);
            self::assertCount(\count($table->getColumns()), $real->getColumns(), $name);
            foreach ($table->getColumns() as $column) {
                $field = $column->getObjectName()->toString();
                self::assertTrue($real->hasColumn($field), $name.'.'.$field);
                self::assertSame($column->getNotnull(), $real->getColumn($field)->getNotnull(), $name.'.'.$field);
                if (null !== $column->getLength()) {
                    self::assertSame($column->getLength(), $real->getColumn($field)->getLength(), $name.'.'.$field);
                }
            }
        }
    }

    public function testForeignKeysAreEnforced(): void
    {
        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->service(Connection::class)->insert('credential', [
            'id' => '01900000-0000-7000-8000-000000000001',
            'actor_id' => '01900000-0000-7000-8000-000000000002',
            'token_hash' => str_repeat('a', 64),
            'title' => 'x',
            'created_at' => '2026-01-01 00:00:00',
        ]);
    }
}
