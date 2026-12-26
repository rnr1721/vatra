<?php

declare(strict_types=1);

namespace App\Infrastructure\Cli;

use App\Infrastructure\Persistence\Transfer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('app:export', 'Writes everything as lines of JSON: app:export > vatra.jsonl')]
final class ExportCommand extends Command
{
    public function __construct(private readonly Transfer $transfer)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $problem = Migrate::run($this->getApplication());
        if (null !== $problem) {
            fwrite(\STDERR, Json::line(['status' => 'failed', 'code' => 'migration_failed', 'detail' => $problem])."\n");

            return Command::FAILURE;
        }
        $lines = 0;
        $this->transfer->export(static function (string $line) use ($output, &$lines): void {
            $output->writeln($line, OutputInterface::OUTPUT_RAW);
            ++$lines;
        });
        fwrite(\STDERR, Json::line(['status' => 'ok', 'rows' => $lines - 2])."\n");

        return Command::SUCCESS;
    }
}
