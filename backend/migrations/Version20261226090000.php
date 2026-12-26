<?php

declare(strict_types=1);

namespace App\Migrations;

use App\Domain\Shared\Uuid;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226090000 extends AbstractMigration
{
    /** As they were when this migration was written. Later changes of the standard set must not reach old projects. */
    private const array STANDARD = [
        ['type', 'Type', 'choice', null, ['Task', 'Bug', 'Feature']],
        ['priority', 'Priority', 'choice', null, ['Low', 'Normal', 'High', 'Urgent']],
        ['estimate', 'Estimate', 'number', 'In hours.', []],
        ['due_date', 'Due date', 'date', null, []],
        ['tags', 'Tags', 'tags', null, []],
    ];

    public function getDescription(): string
    {
        return 'Task fields set by the project';
    }

    public function up(Schema $schema): void
    {
        $field = $schema->createTable('project_field');
        $field->addColumn('id', 'domain_uuid');
        $field->addColumn('project_id', 'domain_uuid');
        $field->addColumn('field_key', 'string', ['length' => 40]);
        $field->addColumn('name', 'string', ['length' => 60]);
        $field->addColumn('field_type', 'string', ['length' => 20]);
        $field->addColumn('description', 'string', ['length' => 500, 'notnull' => false]);
        $field->addColumn('options', 'json');
        $field->addColumn('sort_order', 'integer');
        $field->setPrimaryKey(['id']);
        $field->addUniqueIndex(['project_id', 'field_key'], 'project_field_key_uniq');
        $field->addForeignKeyConstraint('project', ['project_id'], ['id'], [], 'project_field_project_fk');

        $value = $schema->createTable('task_field_value');
        $value->addColumn('task_id', 'domain_uuid');
        $value->addColumn('field_id', 'domain_uuid');
        $value->addColumn('sort_order', 'integer');
        $value->addColumn('text_value', 'string', ['length' => 500, 'notnull' => false]);
        $value->addColumn('number_value', 'float', ['notnull' => false]);
        $value->setPrimaryKey(['task_id', 'field_id', 'sort_order']);
        $value->addIndex(['field_id', 'text_value', 'task_id'], 'task_field_value_text_idx');
        $value->addIndex(['field_id', 'number_value', 'task_id'], 'task_field_value_number_idx');
        $value->addForeignKeyConstraint('task', ['task_id'], ['id'], [], 'task_field_value_task_fk');
        $value->addForeignKeyConstraint('project_field', ['field_id'], ['id'], [], 'task_field_value_field_fk');
    }

    public function postUp(Schema $schema): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM project') as $project) {
            foreach (self::STANDARD as $position => [$key, $name, $type, $description, $options]) {
                $this->connection->insert('project_field', [
                    'id' => Uuid::generate($now)->value,
                    'project_id' => $project,
                    'field_key' => $key,
                    'name' => $name,
                    'field_type' => $type,
                    'description' => $description,
                    'options' => json_encode($options, \JSON_THROW_ON_ERROR),
                    'sort_order' => $position,
                ]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('task_field_value');
        $schema->dropTable('project_field');
    }
}
