<?php

declare(strict_types=1);

namespace App\Domain\Rule;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/**
 * Who has the last word about a change of a task. Rules are data of the project.
 *
 * A rule looks at the change itself and at the roles of whoever makes it, never at what kind of actor it is.
 * It applies to everyone, holders of every permission included: an exception must be written down in the rule.
 */
class Rule
{
    /** Any change at all. */
    public const string ANYTHING = '*';

    /** What a change may be about, next to fields of the project, which are written like fields.priority. */
    public const array SUBJECTS = [self::ANYTHING, 'title', 'description', 'status', 'assignee_id', 'parent_id'];

    private string $name;
    private RuleEffect $effect;
    private ?Uuid $approverRoleId;
    private bool $ownApproval;

    /** @var list<string> */
    private array $byRoleIds;

    /** @var array{status_id?: string, status_class?: string, fields?: array<string, string|int|float>} */
    private array $becomes;

    /** @var list<string> */
    private array $changed;

    /**
     * @param list<Uuid>                                                                                $byRoleIds empty means everyone
     * @param array{status_id?: string, status_class?: string, fields?: array<string, string|int|float>} $becomes
     * @param list<string>                                                                              $changed
     */
    public function __construct(
        private Uuid $id,
        private Uuid $projectId,
        string $name,
        RuleEffect $effect,
        ?Uuid $approverRoleId,
        bool $ownApproval,
        array $byRoleIds,
        array $becomes,
        array $changed,
        private \DateTimeImmutable $createdAt,
    ) {
        $this->change($name, $effect, $approverRoleId, $ownApproval, $byRoleIds, $becomes, $changed);
    }

    /**
     * @param list<Uuid>                                                                                $byRoleIds
     * @param array{status_id?: string, status_class?: string, fields?: array<string, string|int|float>} $becomes
     * @param list<string>                                                                              $changed
     */
    public function change(string $name, RuleEffect $effect, ?Uuid $approverRoleId, bool $ownApproval, array $byRoleIds, array $becomes, array $changed): void
    {
        $this->name = Text::required($name, 120, 'invalid_rule_name', 'The rule name');
        if ((RuleEffect::Approval === $effect) !== (null !== $approverRoleId)) {
            throw new DomainError('invalid_rule', 'A rule with the effect "approval" names the role that approves, and a rule with the effect "deny" does not.');
        }
        if ([] === $becomes && [] === $changed) {
            throw new DomainError('invalid_rule', 'A rule needs a condition: "becomes", "changed" or both.');
        }
        $this->effect = $effect;
        $this->approverRoleId = $approverRoleId;
        $this->ownApproval = $ownApproval && RuleEffect::Approval === $effect;
        $this->byRoleIds = array_values(array_unique(array_map(strval(...), $byRoleIds)));
        $this->becomes = $becomes;
        $this->changed = array_values(array_unique($changed));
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

    public function effect(): RuleEffect
    {
        return $this->effect;
    }

    public function approverRoleId(): ?Uuid
    {
        return $this->approverRoleId;
    }

    /** Whether a holder of the approving role may approve their own change. Then it simply goes through. */
    public function ownApproval(): bool
    {
        return $this->ownApproval;
    }

    /** @return list<Uuid> whose changes the rule is about, empty means everyone's */
    public function byRoleIds(): array
    {
        return array_map(Uuid::fromString(...), $this->byRoleIds);
    }

    /** @return array{status_id?: string, status_class?: string, fields?: array<string, string|int|float>} */
    public function becomes(): array
    {
        return $this->becomes;
    }

    /** @return list<string> */
    public function changed(): array
    {
        return $this->changed;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * All conditions of a rule must hold together. For "one or another" a project makes two rules.
     *
     * @param array<string, array{from: mixed, to: mixed}> $changes
     * @param list<Uuid>                                   $roles   roles of whoever makes the change
     */
    public function appliesTo(array $changes, array $roles): bool
    {
        if ([] === $changes || ([] !== $this->byRoleIds && [] === array_intersect($this->byRoleIds, array_map(strval(...), $roles)))) {
            return false;
        }
        if ([] !== $this->changed && !\in_array(self::ANYTHING, $this->changed, true) && [] === array_intersect($this->changed, array_keys($changes))) {
            return false;
        }

        $status = $changes['status'] ?? null;
        foreach (['status_id' => 'id', 'status_class' => 'class'] as $condition => $part) {
            if (isset($this->becomes[$condition]) && !self::turnsInto($status['from'][$part] ?? null, $status['to'][$part] ?? null, $this->becomes[$condition])) {
                return false;
            }
        }
        foreach ($this->becomes['fields'] ?? [] as $key => $value) {
            $change = $changes['fields.'.$key] ?? ['from' => null, 'to' => null];
            if (!self::turnsInto($change['from'], $change['to'], $value)) {
                return false;
            }
        }

        return true;
    }

    /** A value is reached only when it was not there before. For tags it is enough that the tag appears. */
    private static function turnsInto(mixed $from, mixed $to, string|int|float $wanted): bool
    {
        return \in_array($wanted, (array) $to, true) && !\in_array($wanted, (array) $from, true);
    }
}
