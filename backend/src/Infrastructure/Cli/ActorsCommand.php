<?php

declare(strict_types=1);

namespace App\Infrastructure\Cli;

use App\Application\Access\RecoverAccess;
use App\Domain\Actor\Actor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Works only from the server itself: through the API an actor sees only those they work with. */
#[AsCommand('app:actors', 'Lists every actor on this server')]
final class ActorsCommand extends Command
{
    public function __construct(private readonly RecoverAccess $access)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(Json::line(['items' => array_map(static fn (Actor $a): array => [
            'id' => $a->id()->value,
            'name' => $a->name(),
            'label' => $a->label(),
            'status' => $a->status()->value,
            'can_create_workspaces' => $a->canCreateWorkspaces(),
        ], $this->access->actors())]));

        return Command::SUCCESS;
    }
}
