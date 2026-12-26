<?php

declare(strict_types=1);

namespace App\Domain\Rule;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/**
 * A change that waits for someone's word. It holds the exact change and the version of the task it was made for,
 * so what is approved is what happens, once and nothing else.
 */
class Approval
{
    private ApprovalState $state = ApprovalState::Pending;
    private ?string $note;
    private ?\DateTimeImmutable $closedAt = null;

    /** @var list<array{rule_id: string, rule: string, actor_id: string, approved: bool, note: ?string, at: string}> */
    private array $answers = [];

    /**
     * @param array<string, mixed>                         $change  what was asked for, enough to do it later
     * @param array<string, array{from: mixed, to: mixed}> $changes the same as it will look in the journal
     */
    public function __construct(
        private Uuid $id,
        private Uuid $projectId,
        private Uuid $taskId,
        private int $taskVersion,
        private Uuid $requestedBy,
        private array $change,
        private array $changes,
        ?string $note,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->note = Text::optional($note, 5000, 'invalid_note', 'The note');
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function projectId(): Uuid
    {
        return $this->projectId;
    }

    public function taskId(): Uuid
    {
        return $this->taskId;
    }

    public function taskVersion(): int
    {
        return $this->taskVersion;
    }

    public function requestedBy(): Uuid
    {
        return $this->requestedBy;
    }

    /** @return array<string, mixed> */
    public function change(): array
    {
        return $this->change;
    }

    /** @return array<string, array{from: mixed, to: mixed}> */
    public function changes(): array
    {
        return $this->changes;
    }

    public function note(): ?string
    {
        return $this->note;
    }

    /** @return list<array{rule_id: string, rule: string, actor_id: string, approved: bool, note: ?string, at: string}> */
    public function answers(): array
    {
        return $this->answers;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function closedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function state(int $currentTaskVersion): ApprovalState
    {
        return ApprovalState::Pending === $this->state && $currentTaskVersion !== $this->taskVersion ? ApprovalState::Outdated : $this->state;
    }

    public function assertOpen(int $currentTaskVersion): void
    {
        $state = $this->state($currentTaskVersion);
        if (ApprovalState::Outdated === $state) {
            throw DomainError::conflict('approval_outdated', 'The task has changed since this was asked for. The change has to be made again.');
        }
        if (ApprovalState::Pending !== $state) {
            throw DomainError::conflict('approval_closed', \sprintf('This request is already %s.', $state->value));
        }
    }

    /** @param list<Rule> $rules */
    public function answer(array $rules, Uuid $by, bool $approved, ?string $note, \DateTimeImmutable $now): void
    {
        $note = Text::optional($note, 5000, 'invalid_note', 'The note');
        foreach ($rules as $rule) {
            $this->answers[] = [
                'rule_id' => $rule->id()->value,
                'rule' => $rule->name(),
                'actor_id' => $by->value,
                'approved' => $approved,
                'note' => $note,
                'at' => $now->format(\DateTimeInterface::ATOM),
            ];
        }
    }

    public function close(ApprovalState $state, \DateTimeImmutable $now): void
    {
        $this->state = $state;
        $this->closedAt = $now;
    }
}
