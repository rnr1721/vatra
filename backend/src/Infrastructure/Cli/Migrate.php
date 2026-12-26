<?php

declare(strict_types=1);

namespace App\Infrastructure\Cli;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/** Brings the database to the version of the code, without questions and without noise. */
final class Migrate
{
    /** @return string|null what went wrong */
    public static function run(?Application $application): ?string
    {
        $log = new BufferedOutput();
        $input = new ArrayInput(['command' => 'doctrine:migrations:migrate', '--allow-no-migration' => true]);
        $input->setInteractive(false);

        return Command::SUCCESS === $application?->doRun($input, $log) ? null : trim($log->fetch());
    }
}
