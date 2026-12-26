<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Inbox: events that concern an actor and are not read yet';
    }

    public function up(Schema $schema): void
    {
        $inbox = $schema->createTable('inbox');
        $inbox->addColumn('id', 'domain_uuid');
        $inbox->addColumn('actor_id', 'domain_uuid');
        $inbox->addColumn('project_id', 'domain_uuid');
        $inbox->addColumn('event_id', 'domain_uuid');
        $inbox->addColumn('subject_id', 'domain_uuid');
        $inbox->addColumn('reason', 'string', ['length' => 30]);
        $inbox->addColumn('created_at', 'datetime_immutable');
        $inbox->setPrimaryKey(['id']);
        $inbox->addIndex(['actor_id', 'id'], 'inbox_actor_idx');
        $inbox->addIndex(['subject_id'], 'inbox_subject_idx');
        $inbox->addForeignKeyConstraint('actor', ['actor_id'], ['id'], [], 'inbox_actor_fk');
        $inbox->addForeignKeyConstraint('project', ['project_id'], ['id'], [], 'inbox_project_fk');
        $inbox->addForeignKeyConstraint('event', ['event_id'], ['id'], [], 'inbox_event_fk');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('inbox');
    }
}
