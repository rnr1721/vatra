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
        $rows = 0;
        $files = 0;
        $lost = $this->transfer->export(static function (string $line) use ($output, &$rows, &$files): void {
            $output->writeln($line, OutputInterface::OUTPUT_RAW);
            $rows += (int) str_starts_with($line, '[');
            $files += (int) (str_starts_with($line, '{"file"') && str_ends_with($line, ',"last":true}'));
        });
        fwrite(\STDERR, Json::line(['status' => 'ok', 'rows' => $rows, 'files' => $files] + ([] === $lost ? [] : ['lost_files' => $lost]))."\n");

        return Command::SUCCESS;
    }
}
