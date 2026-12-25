<?php

declare(strict_types=1);

namespace App\Infrastructure\Cli;

use App\Application\Setup\WorkspaceCreation;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Works only from the server itself: the API has no way to give this right. */
#[AsCommand('app:workspace-creation', 'Allows or denies an actor to create workspaces')]
final class WorkspaceCreationCommand extends Command
{
    public function __construct(private readonly WorkspaceCreation $workspaceCreation)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('decision', InputArgument::REQUIRED, 'allow or deny')
            ->addArgument('actor', InputArgument::REQUIRED, 'Id of the actor');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $allowed = match ($input->getArgument('decision')) {
                'allow' => true,
                'deny' => false,
                default => throw new DomainError('unknown_decision', 'The decision is "allow" or "deny".'),
            };
            $actor = $this->workspaceCreation->set(Uuid::fromString($input->getArgument('actor')), $allowed);
            $result = [
                'status' => 'ok',
                'actor' => ['id' => $actor->id()->value, 'name' => $actor->name()],
                'can_create_workspaces' => $actor->canCreateWorkspaces(),
            ];
        } catch (DomainError $error) {
            $result = ['status' => 'failed', 'code' => $error->errorCode, 'detail' => $error->getMessage()];
        }
        $output->writeln(json_encode($result, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));

        return 'ok' === $result['status'] ? Command::SUCCESS : Command::FAILURE;
    }
}
