<?php

declare(strict_types=1);

namespace App\Infrastructure\Cli;

use App\Application\Access\Limits;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Works only from the server itself: whoever runs it decides how to share it. */
#[AsCommand('app:limit', 'Sets how many requests per minute an actor may send')]
final class LimitCommand extends Command
{
    public function __construct(private readonly Limits $limits)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('actor', InputArgument::REQUIRED, 'Id of the actor, see app:actors')
            ->addArgument('requests', InputArgument::REQUIRED, 'A number, 0 for no limit, or "default"');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $requests = $input->getArgument('requests');
            if ('default' !== $requests && !ctype_digit($requests)) {
                throw new DomainError('invalid_limit', 'The limit must be a whole number or "default".');
            }
            $actor = $this->limits->set(Uuid::fromString($input->getArgument('actor')), 'default' === $requests ? null : (int) $requests);
            $result = [
                'status' => 'ok',
                'actor' => ['id' => $actor->id()->value, 'name' => $actor->name()],
                'requests_per_minute' => $this->limits->perMinute($actor),
            ];
        } catch (DomainError $error) {
            $result = ['status' => 'failed', 'code' => $error->errorCode, 'detail' => $error->getMessage()];
        }
        $output->writeln(Json::line($result));

        return 'ok' === $result['status'] ? Command::SUCCESS : Command::FAILURE;
    }
}
