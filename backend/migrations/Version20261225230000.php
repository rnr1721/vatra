<?php

declare(strict_types=1);

namespace App\Migrations;

use App\Domain\Shared\Uuid;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Statuses, tasks, comments, the journal and idempotency keys';
    }

    public function up(Schema $schema): void
    {
        $project = $schema->getTable('project');
        $project->addColumn('last_task_number', 'integer', ['default' => 0]);
        $project->addColumn('last_event_number', 'integer', ['default' => 0]);

        $status = $schema->createTable('project_status');
        $status->addColumn('id', 'domain_uuid');
        $status->addColumn('project_id', 'domain_uuid');
        $status->addColumn('name', 'string', ['length' => 60]);
        $status->addColumn('status_class', 'string', ['length' => 20]);
        $status->addColumn('sort_order', 'integer');
        $status->setPrimaryKey(['id']);
        $status->addUniqueIndex(['project_id', 'name'], 'project_status_name_uniq');
        $status->addForeignKeyConstraint('project', ['project_id'], ['id'], [], 'project_status_project_fk');

        $task = $schema->createTable('task');
        $task->addColumn('id', 'domain_uuid');
        $task->addColumn('project_id', 'domain_uuid');
        $task->addColumn('number', 'integer');
        $task->addColumn('title', 'string', ['length' => 255]);
        $task->addColumn('description', 'text', ['notnull' => false]);
        $task->addColumn('status_id', 'domain_uuid');
        $task->addColumn('assignee_id', 'domain_uuid', ['notnull' => false]);
        $task->addColumn('parent_id', 'domain_uuid', ['notnull' => false]);
        $task->addColumn('version', 'integer');
        $task->addColumn('created_by', 'domain_uuid');
        $task->addColumn('created_at', 'datetime_immutable');
        $task->addColumn('updated_at', 'datetime_immutable');
        $task->setPrimaryKey(['id']);
        $task->addUniqueIndex(['project_id', 'number'], 'task_number_uniq');
        $task->addIndex(['status_id'], 'task_status_idx');
        $task->addIndex(['assignee_id'], 'task_assignee_idx');
        $task->addIndex(['parent_id'], 'task_parent_idx');
        $task->addForeignKeyConstraint('project', ['project_id'], ['id'], [], 'task_project_fk');
        $task->addForeignKeyConstraint('project_status', ['status_id'], ['id'], [], 'task_status_fk');
        $task->addForeignKeyConstraint('actor', ['assignee_id'], ['id'], [], 'task_assignee_fk');
        $task->addForeignKeyConstraint('actor', ['created_by'], ['id'], [], 'task_created_by_fk');
        $task->addForeignKeyConstraint('task', ['parent_id'], ['id'], [], 'task_parent_fk');

        $comment = $schema->createTable('task_comment');
        $comment->addColumn('id', 'domain_uuid');
        $comment->addColumn('task_id', 'domain_uuid');
        $comment->addColumn('author_id', 'domain_uuid');
        $comment->addColumn('body', 'text');
        $comment->addColumn('created_at', 'datetime_immutable');
        $comment->addColumn('edited_at', 'datetime_immutable', ['notnull' => false]);
        $comment->setPrimaryKey(['id']);
        $comment->addIndex(['task_id', 'id'], 'task_comment_task_idx');
        $comment->addForeignKeyConstraint('task', ['task_id'], ['id'], [], 'task_comment_task_fk');
        $comment->addForeignKeyConstraint('actor', ['author_id'], ['id'], [], 'task_comment_author_fk');

        $event = $schema->createTable('event');
        $event->addColumn('id', 'domain_uuid');
        $event->addColumn('project_id', 'domain_uuid');
        $event->addColumn('number', 'integer');
        $event->addColumn('action', 'string', ['length' => 60]);
        $event->addColumn('actor_id', 'domain_uuid');
        $event->addColumn('permission', 'string', ['length' => 60, 'notnull' => false]);
        $event->addColumn('subject_id', 'domain_uuid');
        $event->addColumn('task_id', 'domain_uuid', ['notnull' => false]);
        $event->addColumn('changes', 'json');
        $event->addColumn('note', 'text', ['notnull' => false]);
        $event->addColumn('created_at', 'datetime_immutable');
        $event->setPrimaryKey(['id']);
        $event->addUniqueIndex(['project_id', 'number'], 'event_number_uniq');
        $event->addIndex(['task_id', 'number'], 'event_task_idx');
        $event->addForeignKeyConstraint('project', ['project_id'], ['id'], [], 'event_project_fk');
        $event->addForeignKeyConstraint('actor', ['actor_id'], ['id'], [], 'event_actor_fk');
        $event->addForeignKeyConstraint('task', ['task_id'], ['id'], [], 'event_task_fk');

        $key = $schema->createTable('idempotency_key');
        $key->addColumn('actor_id', 'domain_uuid');
        $key->addColumn('request_key', 'string', ['length' => 200]);
        $key->addColumn('request_hash', 'string', ['length' => 64]);
        $key->addColumn('status', 'integer', ['notnull' => false]);
        $key->addColumn('body', 'text', ['notnull' => false]);
        $key->addColumn('created_at', 'datetime_immutable');
        $key->setPrimaryKey(['actor_id', 'request_key']);
        $key->addIndex(['actor_id', 'created_at'], 'idempotency_key_age_idx');
        $key->addForeignKeyConstraint('actor', ['actor_id'], ['id'], [], 'idempotency_key_actor_fk');
    }

    /** Projects made before tasks existed get the standard workflow. Their journal starts from now. */
    public function postUp(Schema $schema): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM project') as $project) {
            foreach (['To do' => 'not_started', 'In progress' => 'in_progress', 'Done' => 'done'] as $name => $class) {
                $this->connection->insert('project_status', [
                    'id' => Uuid::generate($now)->value,
                    'project_id' => $project,
                    'name' => $name,
                    'status_class' => $class,
                    'sort_order' => ['not_started' => 0, 'in_progress' => 1, 'done' => 2][$class],
                ]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['idempotency_key', 'event', 'task_comment', 'task', 'project_status'] as $table) {
            $schema->dropTable($table);
        }
        $schema->getTable('project')->dropColumn('last_task_number')->dropColumn('last_event_number');
    }
}
