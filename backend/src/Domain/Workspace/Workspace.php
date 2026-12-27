<?php

declare(strict_types=1);

namespace App\Domain\Workspace;

use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/** Projects of one team or company. Data of different workspaces never mixes. */
class Workspace
{
    private string $name;
    private int $lastEventNumber = 0;

    public function __construct(
        private Uuid $id,
        string $name,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->rename($name);
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** Call only while the workspace is locked. */
    public function nextEventNumber(): int
    {
        return ++$this->lastEventNumber;
    }

    public function rename(string $name): void
    {
        $this->name = Text::required($name, 120, 'invalid_workspace_name', 'The workspace name');
    }
}
