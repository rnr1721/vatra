<?php

declare(strict_types=1);

namespace App\Domain\Rule;

use App\Domain\Project\ProjectTeam;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;

/** Rules of one project. */
final readonly class RuleSet
{
    /** @param list<Rule> $rules */
    public function __construct(private array $rules)
    {
    }

    /** @return list<Rule> */
    public function rules(): array
    {
        return $this->rules;
    }

    public function get(Uuid $id): Rule
    {
        foreach ($this->rules as $rule) {
            if ($rule->id()->equals($id)) {
                return $rule;
            }
        }

        throw DomainError::notFound('Rule');
    }

    /** Only rules about what a task becomes. They guard a state, whichever way a task gets there. */
    public function guards(): self
    {
        return new self(array_values(array_filter($this->rules, static fn (Rule $r): bool => [] !== $r->becomes())));
    }

    /**
     * For ways where nobody can be asked: the change either needs no one's word or is not possible.
     *
     * @param array<string, array{from: mixed, to: mixed}> $changes
     */
    public function assertOpenTo(array $changes, ProjectTeam $team, Uuid $by, string $advice): void
    {
        $this->assertNotDenied($changes, $team, $by);
        foreach ($this->waiting($changes, $team, $by) as $rule) {
            throw DomainError::forbidden('approval_needed', \sprintf('The rule "%s" asks for approval. %s', $rule->name(), $advice));
        }
    }

    /** @param array<string, array{from: mixed, to: mixed}> $changes */
    public function assertNotDenied(array $changes, ProjectTeam $team, Uuid $by): void
    {
        foreach ($this->applying($changes, $team, $by) as $rule) {
            if (RuleEffect::Deny === $rule->effect()) {
                throw DomainError::forbidden('denied_by_rule', \sprintf('The rule "%s" does not allow this change.', $rule->name()));
            }
        }
    }

    /**
     * Rules that still wait for someone's word. Always worked out from the current rules and roles,
     * so an answer of someone who has lost the role does not count.
     *
     * @param array<string, array{from: mixed, to: mixed}> $changes
     * @param list<array{rule_id: string, actor_id: string}> $answers
     *
     * @return list<Rule>
     */
    public function waiting(array $changes, ProjectTeam $team, Uuid $by, array $answers = []): array
    {
        $waiting = [];
        foreach ($this->applying($changes, $team, $by) as $rule) {
            if (RuleEffect::Approval !== $rule->effect() || ($rule->ownApproval() && $team->hasRole($by, $rule->approverRoleId()))) {
                continue;
            }
            foreach ($answers as $answer) {
                if ($answer['rule_id'] === $rule->id()->value && $team->hasRole(Uuid::fromString($answer['actor_id']), $rule->approverRoleId())) {
                    continue 2;
                }
            }
            $waiting[] = $rule;
        }

        return $waiting;
    }

    public function isApprover(Uuid $role): bool
    {
        foreach ($this->rules as $rule) {
            if ($rule->approverRoleId()?->equals($role)) {
                return true;
            }
        }

        return false;
    }

    /** A rule must never point to something that is gone, otherwise it would silently stop working. */
    public function assertRoleIsFree(Uuid $role): void
    {
        $this->assertNone(static fn (Rule $r): bool => $r->approverRoleId()?->equals($role) || \in_array($role->value, array_map(strval(...), $r->byRoleIds()), true));
    }

    public function assertStatusIsFree(Uuid $status): void
    {
        $this->assertNone(static fn (Rule $r): bool => $status->value === ($r->becomes()['status_id'] ?? null));
    }

    public function assertFieldIsFree(string $key): void
    {
        $this->assertNone(static fn (Rule $r): bool => isset($r->becomes()['fields'][$key]) || \in_array('fields.'.$key, $r->changed(), true));
    }

    public function assertOptionIsFree(string $key, string $option): void
    {
        $this->assertNone(static fn (Rule $r): bool => $option === ($r->becomes()['fields'][$key] ?? null));
    }

    /** @param callable(Rule): bool $uses */
    private function assertNone(callable $uses): void
    {
        foreach ($this->rules as $rule) {
            if ($uses($rule)) {
                throw DomainError::conflict('used_in_rule', \sprintf('The rule "%s" refers to it. Change or delete the rule first.', $rule->name()));
            }
        }
    }

    /**
     * @param array<string, array{from: mixed, to: mixed}> $changes
     *
     * @return list<Rule>
     */
    private function applying(array $changes, ProjectTeam $team, Uuid $by): array
    {
        $roles = $team->find($by)?->roleIds() ?? [];

        return array_values(array_filter($this->rules, static fn (Rule $r): bool => $r->appliesTo($changes, $roles)));
    }
}
