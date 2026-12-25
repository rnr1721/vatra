<?php

declare(strict_types=1);

namespace App\Domain\Actor;

use App\Domain\Shared\DomainError;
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

    public function __construct(
        private Uuid $id,
        string $name,
        ?string $label,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->name = self::cleanName($name);
        $this->label = self::cleanLabel($label);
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

    /** Actors are never deleted: history refers to them. */
    public function disable(): void
    {
        $this->status = ActorStatus::Disabled;
    }

    private static function cleanName(string $name): string
    {
        $name = trim($name);
        if ('' === $name || mb_strlen($name) > self::MAX_NAME) {
            throw new DomainError('invalid_actor_name', \sprintf('The name must be 1 to %d characters long.', self::MAX_NAME));
        }

        return $name;
    }

    private static function cleanLabel(?string $label): ?string
    {
        $label = trim($label ?? '');
        if (mb_strlen($label) > self::MAX_LABEL) {
            throw new DomainError('invalid_actor_label', \sprintf('The label must be at most %d characters long.', self::MAX_LABEL));
        }

        return '' === $label ? null : $label;
    }
}
