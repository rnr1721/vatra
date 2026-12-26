<?php

declare(strict_types=1);

namespace App\Domain\Actor;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/**
 * Someone who acts on their own. One per system, roles are given in projects.
 *
 * The label is for reference only: "human", "agent", anything.
 * No rule may ever look at it.
 */
class Actor
{
    private const int MAX_NAME = 120;
    private const int MAX_LABEL = 60;

    private string $name;
    private ?string $label;
    private ActorStatus $status = ActorStatus::Active;
    private bool $canCreateWorkspaces = false;
    private ?int $requestsPerMinute = null;

    public function __construct(
        private Uuid $id,
        string $name,
        ?string $label,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->name = Text::required($name, self::MAX_NAME, 'invalid_actor_name', 'The name');
        $this->label = Text::optional($label, self::MAX_LABEL, 'invalid_actor_label', 'The label');
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function label(): ?string
    {
        return $this->label;
    }

    public function status(): ActorStatus
    {
        return $this->status;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isActive(): bool
    {
        return ActorStatus::Active === $this->status;
    }

    /**
     * The only right that belongs to the server and not to a project.
     * Whoever creates a workspace manages it and can add new actors there, unseen by everyone else.
     */
    public function canCreateWorkspaces(): bool
    {
        return $this->canCreateWorkspaces;
    }

    public function allowCreatingWorkspaces(): void
    {
        $this->canCreateWorkspaces = true;
    }

    public function denyCreatingWorkspaces(): void
    {
        $this->canCreateWorkspaces = false;
    }

    /** Null means the default of the server, 0 means no limit. */
    public function requestsPerMinute(): ?int
    {
        return $this->requestsPerMinute;
    }

    public function limitRequests(?int $perMinute): void
    {
        if (null !== $perMinute && ($perMinute < 0 || $perMinute > 1000000)) {
            throw new DomainError('invalid_limit', 'The limit must be from 0 to 1000000 requests per minute.');
        }
        $this->requestsPerMinute = $perMinute;
    }

    /** Actors are never deleted: history refers to them. */
    public function disable(): void
    {
        $this->status = ActorStatus::Disabled;
    }
}
