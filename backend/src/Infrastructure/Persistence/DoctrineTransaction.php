<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Shared\Transaction;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineTransaction implements Transaction
{
    public function __construct(private EntityManagerInterface $em, private ManagerRegistry $registry)
    {
    }

    public function flush(): void
    {
        $this->em->flush();
    }

    public function run(callable $work): mixed
    {
        try {
            return $this->em->wrapInTransaction(static fn (): mixed => $work());
        } catch (\Throwable $error) {
            // Doctrine closes the manager after a failure. In a long-running process the next request needs a working one.
            $this->registry->resetManager();

            throw $error;
        }
    }
}
