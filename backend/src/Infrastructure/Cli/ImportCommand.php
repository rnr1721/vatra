<?php

declare(strict_types=1);

namespace App\Infrastructure\Cli;

use App\Domain\Shared\DomainError;
use App\Infrastructure\Persistence\Transfer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('app:import', 'Reads into an empty database what app:export has written: app:import < vatra.jsonl')]
final class ImportCommand extends Command
{
    public function __construct(private readonly Transfer $transfer)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $problem = Migrate::run($this->getApplication());
        if (null !== $problem) {
            $output->writeln(Json::line(['status' => 'failed', 'code' => 'migration_failed', 'detail' => $problem]));

            return Command::FAILURE;
        }
        try {
            $rows = $this->transfer->import((static function (): \Generator {
                while (false !== $line = fgets(\STDIN)) {
                    yield $line;
                }
            })());
        } catch (DomainError $error) {
            $output->writeln(Json::line(['status' => 'failed', 'code' => $error->errorCode, 'detail' => $error->getMessage()]));

            return Command::FAILURE;
        }
        $output->writeln(Json::line(['status' => 'ok', 'rows' => array_sum($rows), 'tasks' => $rows['task'], 'projects' => $rows['project'], 'participants' => $rows['actor']]));

        return Command::SUCCESS;
    }
}
