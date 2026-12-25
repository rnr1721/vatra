<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Uses Schema instead of raw SQL, so one migration works on both SQLite and PostgreSQL. */
final class Version20261225180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Actors and credentials';
    }

    public function up(Schema $schema): void
    {
        $actor = $schema->createTable('actor');
        $actor->addColumn('id', 'domain_uuid');
        $actor->addColumn('name', 'string', ['length' => 120]);
        $actor->addColumn('label', 'string', ['length' => 60, 'notnull' => false]);
        $actor->addColumn('status', 'string', ['length' => 20]);
        $actor->addColumn('created_at', 'datetime_immutable');
        $actor->setPrimaryKey(['id']);

        $credential = $schema->createTable('credential');
        $credential->addColumn('id', 'domain_uuid');
        $credential->addColumn('actor_id', 'domain_uuid');
        $credential->addColumn('token_hash', 'string', ['length' => 64]);
        $credential->addColumn('title', 'string', ['length' => 120]);
        $credential->addColumn('created_at', 'datetime_immutable');
        $credential->addColumn('revoked_at', 'datetime_immutable', ['notnull' => false]);
        $credential->setPrimaryKey(['id']);
        $credential->addUniqueIndex(['token_hash'], 'credential_token_uniq');
        $credential->addIndex(['actor_id'], 'credential_actor_idx');
        $credential->addForeignKeyConstraint('actor', ['actor_id'], ['id'], [], 'credential_actor_fk');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('credential');
        $schema->dropTable('actor');
    }
}
