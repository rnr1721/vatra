<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Lists are read in the order of ids. Without this index the database sorted all tasks of a project to show the first fifty. */
final class Version20261226230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tasks of a project in order';
    }

    public function up(Schema $schema): void
    {
        // Not by the schema API: in SQLite it builds the whole table anew, and that fails as soon as comments refer to tasks.
        $this->addSql('CREATE INDEX task_project_order_idx ON task (project_id, id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX task_project_order_idx');
    }
}
