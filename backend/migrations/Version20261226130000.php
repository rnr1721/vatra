<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Decisions';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('project')->addColumn('last_decision_number', 'integer', ['default' => 0]);

        $decision = $schema->createTable('decision');
        $decision->addColumn('id', 'domain_uuid');
        $decision->addColumn('project_id', 'domain_uuid');
        $decision->addColumn('number', 'integer');
        $decision->addColumn('task_id', 'domain_uuid', ['notnull' => false]);
        $decision->addColumn('what', 'text');
        $decision->addColumn('why', 'text');
        $decision->addColumn('source_ids', 'json');
        $decision->addColumn('state', 'string', ['length' => 20]);
        $decision->addColumn('replaces_id', 'domain_uuid', ['notnull' => false]);
        $decision->addColumn('replaced_by_id', 'domain_uuid', ['notnull' => false]);
        $decision->addColumn('proposed_by', 'domain_uuid');
        $decision->addColumn('answered_by', 'domain_uuid', ['notnull' => false]);
        $decision->addColumn('answered_at', 'datetime_immutable', ['notnull' => false]);
        $decision->addColumn('answer_note', 'text', ['notnull' => false]);
        $decision->addColumn('created_at', 'datetime_immutable');
        $decision->setPrimaryKey(['id']);
        $decision->addUniqueIndex(['project_id', 'number'], 'decision_number_uniq');
        $decision->addIndex(['task_id'], 'decision_task_idx');
        $decision->addForeignKeyConstraint('project', ['project_id'], ['id'], [], 'decision_project_fk');
        $decision->addForeignKeyConstraint('task', ['task_id'], ['id'], [], 'decision_task_fk');
        $decision->addForeignKeyConstraint('decision', ['replaces_id'], ['id'], [], 'decision_replaces_fk');
        $decision->addForeignKeyConstraint('decision', ['replaced_by_id'], ['id'], [], 'decision_replaced_by_fk');
        $decision->addForeignKeyConstraint('actor', ['proposed_by'], ['id'], [], 'decision_proposed_by_fk');
        $decision->addForeignKeyConstraint('actor', ['answered_by'], ['id'], [], 'decision_answered_by_fk');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('decision');
        $schema->getTable('project')->dropColumn('last_decision_number');
    }
}
