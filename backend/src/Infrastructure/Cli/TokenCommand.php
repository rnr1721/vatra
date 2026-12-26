<?php

declare(strict_types=1);

namespace App\Infrastructure\Cli;

use App\Application\Access\RecoverAccess;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Works only from the server itself: whoever can run it already has the whole database. */
#[AsCommand('app:token', 'Issues a new token for an actor who has lost theirs')]
final class TokenCommand extends Command
{
    public function __construct(private readonly RecoverAccess $access)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('actor', InputArgument::REQUIRED, 'Id of the actor, see app:actors')
            ->addOption('revoke-others', null, InputOption::VALUE_NONE, 'Make all earlier tokens of this actor stop working');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $token = $this->access->newToken(Uuid::fromString($input->getArgument('actor')), $input->getOption('revoke-others'));
        } catch (DomainError $error) {
            $output->writeln(Json::line(['status' => 'failed', 'code' => $error->errorCode, 'detail' => $error->getMessage()]));

            return Command::FAILURE;
        }
        // Shown only here and only once.
        $output->writeln(Json::line(['status' => 'ok', 'token' => $token->plain]));

        return Command::SUCCESS;
    }
}
