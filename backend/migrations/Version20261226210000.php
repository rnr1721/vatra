<?php

declare(strict_types=1);

namespace App\Migrations;

use App\Domain\Shared\Text;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Texts of tasks and comments as they are searched';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('task')->addColumn('search_text', 'text', ['default' => '']);
        $schema->getTable('task_comment')->addColumn('search_text', 'text', ['default' => '']);
    }

    /** Whatever has been written before has to be found too. */
    public function postUp(Schema $schema): void
    {
        foreach (['task' => 'title, description', 'task_comment' => 'body'] as $table => $texts) {
            $after = '';
            // In parts, so that a large database does not have to fit into memory.
            while ([] !== $rows = $this->connection->fetchAllAssociative("SELECT id, $texts FROM $table".('' === $after ? '' : ' WHERE id > ?').' ORDER BY id LIMIT 500', '' === $after ? [] : [$after])) {
                foreach ($rows as $row) {
                    $after = $row['id'];
                    unset($row['id']);
                    $this->connection->update($table, ['search_text' => Text::fold(...array_map(strval(...), array_values($row)))], ['id' => $after]);
                }
            }
        }
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('task')->dropColumn('search_text');
        $schema->getTable('task_comment')->dropColumn('search_text');
    }
}
