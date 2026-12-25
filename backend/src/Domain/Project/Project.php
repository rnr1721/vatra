<?php

declare(strict_types=1);

namespace App\Domain\Project;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

class Project
{
    private string $key;
    private string $name;
    private ?string $description;
    private ?string $responsible;

    public function __construct(
        private Uuid $id,
        private Uuid $workspaceId,
        string $key,
        string $name,
        ?string $description,
        ?string $responsible,
        private \DateTimeImmutable $createdAt,
    ) {
        if (1 !== preg_match('/^[A-Z][A-Z0-9]{1,9}$/D', $key)) {
            throw new DomainError('invalid_project_key', 'The key must be 2 to 10 capital letters and digits and start with a letter, for example WEB.');
        }
        $this->key = $key;
        $this->change($name, $description, $responsible);
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function workspaceId(): Uuid
    {
        return $this->workspaceId;
    }

    /** Never changes: task numbers will be built on it. */
    public function key(): string
    {
        return $this->key;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    /** Who answers for the project to the outside world: a person or a company. Gives no permissions. */
    public function responsible(): ?string
    {
        return $this->responsible;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function change(string $name, ?string $description, ?string $responsible): void
    {
        $this->name = Text::required($name, 120, 'invalid_project_name', 'The project name');
        $this->description = Text::optional($description, 10000, 'invalid_project_description', 'The description');
        $this->responsible = Text::optional($responsible, 200, 'invalid_project_responsible', 'The responsible party');
    }
}
