<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'An invitation may lead right into a project';
    }

    public function up(Schema $schema): void
    {
        $invitation = $schema->getTable('invitation');
        $invitation->addColumn('project_id', 'domain_uuid', ['notnull' => false]);
        $invitation->addColumn('role_ids', 'json', ['default' => '[]']);
        $invitation->addForeignKeyConstraint('project', ['project_id'], ['id'], [], 'invitation_project_fk');
    }

    public function down(Schema $schema): void
    {
        $invitation = $schema->getTable('invitation');
        $invitation->removeForeignKey('invitation_project_fk');
        $invitation->dropColumn('project_id');
        $invitation->dropColumn('role_ids');
    }
}
