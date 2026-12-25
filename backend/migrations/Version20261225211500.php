<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225211500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Workspaces, projects, roles and members';
    }

    public function up(Schema $schema): void
    {
        $workspace = $schema->createTable('workspace');
        $workspace->addColumn('id', 'domain_uuid');
        $workspace->addColumn('name', 'string', ['length' => 120]);
        $workspace->addColumn('created_at', 'datetime_immutable');
        $workspace->setPrimaryKey(['id']);

        $workspaceMember = $schema->createTable('workspace_member');
        $workspaceMember->addColumn('workspace_id', 'domain_uuid');
        $workspaceMember->addColumn('actor_id', 'domain_uuid');
        $workspaceMember->addColumn('is_manager', 'boolean');
        $workspaceMember->addColumn('created_at', 'datetime_immutable');
        $workspaceMember->setPrimaryKey(['workspace_id', 'actor_id']);
        $workspaceMember->addIndex(['actor_id'], 'workspace_member_actor_idx');
        $workspaceMember->addForeignKeyConstraint('workspace', ['workspace_id'], ['id'], [], 'workspace_member_workspace_fk');
        $workspaceMember->addForeignKeyConstraint('actor', ['actor_id'], ['id'], [], 'workspace_member_actor_fk');

        $project = $schema->createTable('project');
        $project->addColumn('id', 'domain_uuid');
        $project->addColumn('workspace_id', 'domain_uuid');
        $project->addColumn('project_key', 'string', ['length' => 10]);
        $project->addColumn('name', 'string', ['length' => 120]);
        $project->addColumn('description', 'text', ['notnull' => false]);
        $project->addColumn('responsible', 'string', ['length' => 200, 'notnull' => false]);
        $project->addColumn('created_at', 'datetime_immutable');
        $project->setPrimaryKey(['id']);
        $project->addUniqueIndex(['workspace_id', 'project_key'], 'project_key_uniq');
        $project->addForeignKeyConstraint('workspace', ['workspace_id'], ['id'], [], 'project_workspace_fk');

        $role = $schema->createTable('project_role');
        $role->addColumn('id', 'domain_uuid');
        $role->addColumn('project_id', 'domain_uuid');
        $role->addColumn('name', 'string', ['length' => 60]);
        $role->addColumn('permissions', 'json');
        $role->setPrimaryKey(['id']);
        $role->addUniqueIndex(['project_id', 'name'], 'project_role_name_uniq');
        $role->addForeignKeyConstraint('project', ['project_id'], ['id'], [], 'project_role_project_fk');

        $member = $schema->createTable('project_member');
        $member->addColumn('project_id', 'domain_uuid');
        $member->addColumn('actor_id', 'domain_uuid');
        $member->addColumn('role_ids', 'json');
        $member->addColumn('created_at', 'datetime_immutable');
        $member->setPrimaryKey(['project_id', 'actor_id']);
        $member->addIndex(['actor_id'], 'project_member_actor_idx');
        $member->addForeignKeyConstraint('project', ['project_id'], ['id'], [], 'project_member_project_fk');
        $member->addForeignKeyConstraint('actor', ['actor_id'], ['id'], [], 'project_member_actor_fk');
    }

    public function down(Schema $schema): void
    {
        foreach (['project_member', 'project_role', 'project', 'workspace_member', 'workspace'] as $table) {
            $schema->dropTable($table);
        }
    }
}
