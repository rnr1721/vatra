<?php

declare(strict_types=1);

namespace App\Infrastructure\Cli;

use App\Application\Setup\SetUpInstance;
use App\Domain\Shared\DomainError;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

/** Prepares the system without questions and answers with one JSON line that anyone can read, person or program. */
#[AsCommand('app:setup', 'Updates the database and creates the first credentials')]
final class SetupCommand extends Command
{
    public function __construct(private readonly SetUpInstance $setUpInstance)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Name of the first actor', 'Owner')
            ->addOption('label', null, InputOption::VALUE_REQUIRED, 'Label for reference, does not affect permissions')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'Server address', 'http://127.0.0.1:8000');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            return $this->setUp($input, $output);
        } catch (DomainError $error) {
            $output->writeln($this->json(['status' => 'failed', 'code' => $error->errorCode, 'detail' => $error->getMessage()]));
        } catch (\Throwable $error) {
            $output->writeln($this->json(['status' => 'failed', 'code' => 'setup_failed', 'detail' => $error->getMessage()]));
        }

        return Command::FAILURE;
    }

    private function setUp(InputInterface $input, OutputInterface $output): int
    {
        $log = new BufferedOutput();
        $migrate = new ArrayInput(['command' => 'doctrine:migrations:migrate', '--allow-no-migration' => true]);
        $migrate->setInteractive(false);
        if (Command::SUCCESS !== $this->getApplication()?->doRun($migrate, $log)) {
            $output->writeln($this->json(['status' => 'failed', 'code' => 'migration_failed', 'detail' => trim($log->fetch())]));

            return Command::FAILURE;
        }

        $access = ($this->setUpInstance)($input->getOption('name'), $input->getOption('label'));
        $result = [
            'status' => null === $access ? 'ready' : 'created',
            'api' => rtrim($input->getOption('url'), '/').'/api/v1',
        ];
        if (null !== $access) {
            $result['actor'] = ['id' => $access->actor->id()->value, 'name' => $access->actor->name()];
            $result['workspace'] = ['id' => $access->workspace->id()->value, 'name' => $access->workspace->name()];
            $result['token'] = $access->token->plain;
        }
        $output->writeln($this->json($result));

        return Command::SUCCESS;
    }

    /** @param array<string, mixed> $data */
    private function json(array $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }
}
