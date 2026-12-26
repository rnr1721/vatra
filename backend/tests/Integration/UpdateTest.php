<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;

final class UpdateTest extends ProjectApiTestCase
{
    public function testNewFilesWithAnOldDatabaseSayWhatToDo(): void
    {
        $connection = $this->service(Connection::class);
        $connection->executeStatement('ALTER TABLE invitation RENAME COLUMN role_ids TO role_ids_later');
        try {
            $answer = $this->call(503, 'POST', $this->workspace.'/invitations', $this->owner, []);
        } finally {
            $this->service(Connection::class)->executeStatement('ALTER TABLE invitation RENAME COLUMN role_ids_later TO role_ids');
        }
        self::assertSame('update_not_finished', $answer['code']);
        self::assertStringContainsString('restart', $answer['detail']);
    }
}
