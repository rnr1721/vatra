<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227090000 extends AbstractMigration
{
    /** Table => columns that appear in it. */
    private const array COLUMNS = [
        'workspace' => ['last_event_number'],
        'workspace_member' => ['suspended_at'],
        'project_member' => ['suspended'],
        'credential' => ['expires_at', 'last_used_at'],
    ];

    public function getDescription(): string
    {
        return 'The journal of a workspace, suspended members, tokens that expire';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('workspace')->addColumn('last_event_number', 'integer', ['default' => 0]);
        $schema->getTable('workspace_member')->addColumn('suspended_at', 'datetime_immutable', ['notnull' => false]);
        $schema->getTable('project_member')->addColumn('suspended', 'boolean', ['default' => false]);
        $credential = $schema->getTable('credential');
        $credential->addColumn('expires_at', 'datetime_immutable', ['notnull' => false]);
        $credential->addColumn('last_used_at', 'datetime_immutable', ['notnull' => false]);

        $event = $schema->createTable('workspace_event');
        $event->addColumn('id', 'domain_uuid');
        $event->addColumn('workspace_id', 'domain_uuid');
        $event->addColumn('number', 'integer');
        $event->addColumn('action', 'string', ['length' => 60]);
        $event->addColumn('actor_id', 'domain_uuid');
        $event->addColumn('subject_id', 'domain_uuid');
        $event->addColumn('changes', 'json');
        $event->addColumn('note', 'text', ['notnull' => false]);
        $event->addColumn('created_at', 'datetime_immutable');
        $event->setPrimaryKey(['id']);
        $event->addUniqueIndex(['workspace_id', 'number'], 'workspace_event_number_uniq');
        $event->addForeignKeyConstraint('workspace', ['workspace_id'], ['id'], [], 'workspace_event_workspace_fk');
        $event->addForeignKeyConstraint('actor', ['actor_id'], ['id'], [], 'workspace_event_actor_fk');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE workspace_event');
        // Not by the schema API: in SQLite it builds the whole table anew, and that fails as soon as others refer to it.
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $this->addSql(\sprintf('ALTER TABLE %s DROP COLUMN %s', $table, $column));
            }
        }
    }
}
