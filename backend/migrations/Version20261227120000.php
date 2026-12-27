<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Files of tasks';
    }

    public function up(Schema $schema): void
    {
        $file = $schema->createTable('task_attachment');
        $file->addColumn('id', 'domain_uuid');
        $file->addColumn('task_id', 'domain_uuid');
        $file->addColumn('added_by', 'domain_uuid');
        $file->addColumn('name', 'string', ['length' => 255]);
        $file->addColumn('media_type', 'string', ['length' => 100]);
        $file->addColumn('size', 'integer');
        $file->addColumn('sha256', 'string', ['length' => 64]);
        $file->addColumn('created_at', 'datetime_immutable');
        $file->setPrimaryKey(['id']);
        $file->addIndex(['task_id'], 'task_attachment_task_idx');
        $file->addForeignKeyConstraint('task', ['task_id'], ['id'], [], 'task_attachment_task_fk');
        $file->addForeignKeyConstraint('actor', ['added_by'], ['id'], [], 'task_attachment_added_by_fk');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('task_attachment');
    }
}
