<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Limits for actors and invitations';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('actor')->addColumn('requests_per_minute', 'integer', ['notnull' => false]);

        $invitation = $schema->createTable('invitation');
        $invitation->addColumn('id', 'domain_uuid');
        $invitation->addColumn('workspace_id', 'domain_uuid');
        $invitation->addColumn('code_hash', 'string', ['length' => 64]);
        $invitation->addColumn('is_manager', 'boolean');
        $invitation->addColumn('note', 'string', ['length' => 200, 'notnull' => false]);
        $invitation->addColumn('invited_by', 'domain_uuid');
        $invitation->addColumn('created_at', 'datetime_immutable');
        $invitation->addColumn('expires_at', 'datetime_immutable');
        $invitation->addColumn('closed_at', 'datetime_immutable', ['notnull' => false]);
        $invitation->addColumn('used_by', 'domain_uuid', ['notnull' => false]);
        $invitation->setPrimaryKey(['id']);
        $invitation->addUniqueIndex(['code_hash'], 'invitation_code_uniq');
        $invitation->addIndex(['workspace_id'], 'invitation_workspace_idx');
        $invitation->addForeignKeyConstraint('workspace', ['workspace_id'], ['id'], [], 'invitation_workspace_fk');
        $invitation->addForeignKeyConstraint('actor', ['invited_by'], ['id'], [], 'invitation_invited_by_fk');
        $invitation->addForeignKeyConstraint('actor', ['used_by'], ['id'], [], 'invitation_used_by_fk');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('invitation');
        $schema->getTable('actor')->dropColumn('requests_per_minute');
    }
}
