<?php

declare(strict_types=1);

namespace App\Domain\Decision;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/**
 * What was agreed and why. The text never changes: whoever thinks otherwise proposes a new decision in its place,
 * so a month later it is clear what was really decided and when it stopped being true.
 */
class Decision
{
    private const int MAX_SOURCES = 50;

    private string $what;
    private string $why;
    private DecisionState $state = DecisionState::Proposed;
    private ?Uuid $answeredBy = null;
    private ?\DateTimeImmutable $answeredAt = null;
    private ?string $answerNote = null;
    private ?Uuid $replacedBy = null;

    /** @var list<string> */
    private array $sourceIds;

    /**
     * @param Uuid|null  $taskId   null when the decision is about the whole project
     * @param list<Uuid> $sources  comments it grew from
     * @param Uuid|null  $replaces the decision it takes the place of once accepted
     */
    public function __construct(
        private Uuid $id,
        private Uuid $projectId,
        private int $number,
        private ?Uuid $taskId,
        string $what,
        string $why,
        array $sources,
        private ?Uuid $replaces,
        private Uuid $proposedBy,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->what = Text::required($what, 2000, 'invalid_decision', 'What was decided');
        $this->why = Text::required($why, 10000, 'invalid_decision', 'The reason');
        $this->sourceIds = array_values(array_unique(array_map(strval(...), $sources)));
        if (\count($this->sourceIds) > self::MAX_SOURCES) {
            throw new DomainError('invalid_decision', \sprintf('A decision can refer to at most %d comments.', self::MAX_SOURCES));
        }
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function projectId(): Uuid
    {
        return $this->projectId;
    }

    /** Unique inside the project. Together with the project key it reads like WEB-D3. */
    public function number(): int
    {
        return $this->number;
    }

    public function taskId(): ?Uuid
    {
        return $this->taskId;
    }

    public function what(): string
    {
        return $this->what;
    }

    public function why(): string
    {
        return $this->why;
    }

    /** @return list<Uuid> */
    public function sources(): array
    {
        return array_map(Uuid::fromString(...), $this->sourceIds);
    }

    public function state(): DecisionState
    {
        return $this->state;
    }

    public function replaces(): ?Uuid
    {
        return $this->replaces;
    }

    public function replacedBy(): ?Uuid
    {
        return $this->replacedBy;
    }

    public function proposedBy(): Uuid
    {
        return $this->proposedBy;
    }

    public function answeredBy(): ?Uuid
    {
        return $this->answeredBy;
    }

    public function answeredAt(): ?\DateTimeImmutable
    {
        return $this->answeredAt;
    }

    public function answerNote(): ?string
    {
        return $this->answerNote;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @param self|null $previous the decision named in replaces() */
    public function accept(Uuid $by, ?string $note, ?self $previous, \DateTimeImmutable $now): void
    {
        $this->answer(DecisionState::Accepted, $by, $note, $now);
        $previous?->giveWayTo($this);
    }

    public function reject(Uuid $by, string $note, \DateTimeImmutable $now): void
    {
        $this->answer(DecisionState::Rejected, $by, Text::required($note, 5000, 'invalid_note', 'The reason'), $now);
    }

    public function withdraw(Uuid $by, \DateTimeImmutable $now): void
    {
        if (!$by->equals($this->proposedBy)) {
            throw DomainError::forbidden('not_the_proposer', 'Only whoever proposed a decision can withdraw it.');
        }
        $this->answer(DecisionState::Withdrawn, $by, null, $now);
    }

    public function assertInForce(): void
    {
        if (DecisionState::Accepted !== $this->state) {
            throw DomainError::conflict('decision_not_in_force', \sprintf('Only a decision in force can be replaced, and this one is %s.', $this->state->value));
        }
    }

    private function giveWayTo(self $next): void
    {
        $this->assertInForce();
        $this->state = DecisionState::Replaced;
        $this->replacedBy = $next->id;
    }

    private function answer(DecisionState $state, Uuid $by, ?string $note, \DateTimeImmutable $now): void
    {
        if (DecisionState::Proposed !== $this->state) {
            throw DomainError::conflict('decision_closed', \sprintf('This decision is already %s. To change it, propose a new one that replaces it.', $this->state->value));
        }
        $this->state = $state;
        $this->answeredBy = $by;
        $this->answeredAt = $now;
        $this->answerNote = Text::optional($note, 5000, 'invalid_note', 'The note');
    }
}
