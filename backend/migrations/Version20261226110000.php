<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rules and approvals';
    }

    public function up(Schema $schema): void
    {
        $rule = $schema->createTable('project_rule');
        $rule->addColumn('id', 'domain_uuid');
        $rule->addColumn('project_id', 'domain_uuid');
        $rule->addColumn('name', 'string', ['length' => 120]);
        $rule->addColumn('effect', 'string', ['length' => 20]);
        $rule->addColumn('approver_role_id', 'domain_uuid', ['notnull' => false]);
        $rule->addColumn('own_approval', 'boolean');
        $rule->addColumn('by_role_ids', 'json');
        $rule->addColumn('becomes', 'json');
        $rule->addColumn('changed', 'json');
        $rule->addColumn('created_at', 'datetime_immutable');
        $rule->setPrimaryKey(['id']);
        $rule->addIndex(['project_id'], 'project_rule_project_idx');
        $rule->addForeignKeyConstraint('project', ['project_id'], ['id'], [], 'project_rule_project_fk');
        $rule->addForeignKeyConstraint('project_role', ['approver_role_id'], ['id'], [], 'project_rule_role_fk');

        $approval = $schema->createTable('approval');
        $approval->addColumn('id', 'domain_uuid');
        $approval->addColumn('project_id', 'domain_uuid');
        $approval->addColumn('task_id', 'domain_uuid');
        $approval->addColumn('task_version', 'integer');
        $approval->addColumn('requested_by', 'domain_uuid');
        $approval->addColumn('requested_change', 'json');
        $approval->addColumn('changes', 'json');
        $approval->addColumn('note', 'text', ['notnull' => false]);
        $approval->addColumn('state', 'string', ['length' => 20]);
        $approval->addColumn('answers', 'json');
        $approval->addColumn('created_at', 'datetime_immutable');
        $approval->addColumn('closed_at', 'datetime_immutable', ['notnull' => false]);
        $approval->setPrimaryKey(['id']);
        $approval->addIndex(['project_id', 'state'], 'approval_project_idx');
        $approval->addIndex(['task_id'], 'approval_task_idx');
        $approval->addForeignKeyConstraint('project', ['project_id'], ['id'], [], 'approval_project_fk');
        $approval->addForeignKeyConstraint('task', ['task_id'], ['id'], [], 'approval_task_fk');
        $approval->addForeignKeyConstraint('actor', ['requested_by'], ['id'], [], 'approval_actor_fk');

        // Without a foreign key: for one SQLite would have to rebuild the whole journal.
        $schema->getTable('event')->addColumn('approval_id', 'domain_uuid', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('event')->dropColumn('approval_id');
        $schema->dropTable('approval');
        $schema->dropTable('project_rule');
    }
}
