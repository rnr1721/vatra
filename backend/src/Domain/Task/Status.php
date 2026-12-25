<?php

declare(strict_types=1);

namespace App\Domain\Task;

use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/** One step of the workflow. Statuses are data of the project, the core looks only at the class. */
class Status
{
    private string $name;
    private StatusClass $class;

    public function __construct(
        private Uuid $id,
        private Uuid $projectId,
        string $name,
        StatusClass $class,
        private int $position,
    ) {
        $this->change($name, $class);
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function projectId(): Uuid
    {
        return $this->projectId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function class(): StatusClass
    {
        return $this->class;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function change(string $name, StatusClass $class): void
    {
        $this->name = Text::required($name, 60, 'invalid_status_name', 'The status name');
        $this->class = $class;
    }

    public function moveTo(int $position): void
    {
        $this->position = $position;
    }
}
