<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225223000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The right to create workspaces';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('actor')->addColumn('can_create_workspaces', 'boolean', ['default' => false]);
    }

    /** On a server that is already in use the right goes to its first actor. */
    public function postUp(Schema $schema): void
    {
        $this->connection->executeStatement(
            'UPDATE actor SET can_create_workspaces = TRUE WHERE id = (SELECT id FROM actor ORDER BY created_at, id LIMIT 1)',
        );
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('actor')->dropColumn('can_create_workspaces');
    }
}
