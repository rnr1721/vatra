<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Kernel;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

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

    /** An empty database takes any migration. The one that matters is full, and its rows refer to each other. */
    public function testLastUpdateWorksOnADatabaseInUse(): void
    {
        $task = $this->task('Parent', ['assignee_id' => $this->bobId, 'fields' => ['priority' => 'High']]);
        $this->task('Child', ['parent_id' => $task['id']]);
        $this->call(201, 'POST', '/tasks/'.$task['id'].'/comments', $this->bob, ['body' => 'Here']);
        $this->service(Connection::class)->close();

        try {
            $this->migrate('prev');
        } finally {
            $this->migrate('latest');
        }
        self::assertSame($task, $this->call(200, 'GET', '/tasks/'.$task['id'], $this->bob));
    }

    private function migrate(string $to): void
    {
        $kernel = new Kernel('test', false);
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        $code = $application->run(new ArrayInput(['command' => 'doctrine:migrations:migrate', 'version' => $to, '--no-interaction' => true]), $output);
        $kernel->shutdown();
        self::assertSame(0, $code, $output->fetch());
    }
}
