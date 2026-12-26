<?php

declare(strict_types=1);

namespace App\Application\Rule;

use App\Application\Journal\Journal;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Domain\Journal\Action;
use App\Domain\Project\Permission;
use App\Domain\Project\Project;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Rule\Rule;
use App\Domain\Rule\RuleEffect;
use App\Domain\Rule\RuleRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\FieldType;
use App\Domain\Task\StatusClass;
use App\Domain\Task\TaskRepository;

final readonly class Rules
{
    public function __construct(
        private RuleRepository $rules,
        private ProjectRepository $projects,
        private TaskRepository $tasks,
        private OpenRequests $requests,
        private Journal $journal,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    /** @return list<Rule> */
    public function list(Uuid $by, Uuid $project): array
    {
        $this->projects->team($project)->permissionsOf($by);

        return $this->rules->ofProject($project)->rules();
    }

    /**
     * @param list<Uuid>           $byRoles
     * @param array<string, mixed> $becomes
     * @param list<string>         $changed
     */
    public function add(Uuid $by, Uuid $project, string $name, RuleEffect $effect, ?Uuid $approverRole, bool $ownApproval, array $byRoles, array $becomes, array $changed): Rule
    {
        return $this->transaction->run(function () use ($by, $project, $name, $effect, $approverRole, $ownApproval, $byRoles, $becomes, $changed): Rule {
            $team = $this->lockedTeam($by, $project);
            $now = $this->clock->now();
            $this->assertRolesExist($team, $approverRole, $byRoles);
            $rule = new Rule(Uuid::generate($now), $project, $name, $effect, $approverRole, $ownApproval, $byRoles, $this->becomes($project, $becomes), $this->changed($project, $changed), $now);
            $this->rules->add($rule);
            $this->journal->record($this->project($project), $by, Action::RuleCreated, Permission::ManageRules, $rule->id(), Journal::diff([], self::state($rule, $team)));

            return $rule;
        });
    }

    /**
     * What is not in $change stays as it is.
     *
     * @param array{name?: string, effect?: RuleEffect, approver_role?: ?Uuid, own_approval?: bool, by_roles?: list<Uuid>, becomes?: array<string, mixed>, changed?: list<string>} $change
     */
    public function change(Uuid $by, Uuid $project, Uuid $id, array $change): Rule
    {
        return $this->transaction->run(function () use ($by, $project, $id, $change): Rule {
            $team = $this->lockedTeam($by, $project);
            $rule = $this->rules->ofProject($project)->get($id);
            $before = self::state($rule, $team);
            $approver = \array_key_exists('approver_role', $change) ? $change['approver_role'] : $rule->approverRoleId();
            $byRoles = $change['by_roles'] ?? $rule->byRoleIds();
            $this->assertRolesExist($team, $approver, $byRoles);
            $waited = $this->requests->waiting($team);
            $rule->change(
                $change['name'] ?? $rule->name(),
                $change['effect'] ?? $rule->effect(),
                $approver,
                $change['own_approval'] ?? $rule->ownApproval(),
                $byRoles,
                isset($change['becomes']) ? $this->becomes($project, $change['becomes']) : $rule->becomes(),
                isset($change['changed']) ? $this->changed($project, $change['changed']) : $rule->changed(),
            );
            $changes = Journal::diff($before, self::state($rule, $team));
            if ([] !== $changes) {
                $this->transaction->flush();
                $this->journal->record($this->project($project), $by, Action::RuleChanged, Permission::ManageRules, $id, $changes, tell: $this->requests->freed($team, $waited));
            }

            return $rule;
        });
    }

    public function remove(Uuid $by, Uuid $project, Uuid $id): void
    {
        $this->transaction->run(function () use ($by, $project, $id): void {
            $team = $this->lockedTeam($by, $project);
            $rule = $this->rules->ofProject($project)->get($id);
            $waited = $this->requests->waiting($team);
            $before = self::state($rule, $team);
            $this->rules->remove($rule);
            $this->transaction->flush();
            $this->journal->record($this->project($project), $by, Action::RuleDeleted, Permission::ManageRules, $id, Journal::diff($before, []), tell: $this->requests->freed($team, $waited));
        });
    }

    /**
     * A rule with a mistake in it would silently protect nothing, so everything it names must exist.
     *
     * @param array<string, mixed> $wanted
     *
     * @return array{status_id?: string, status_class?: string, fields?: array<string, string|int|float>}
     */
    private function becomes(Uuid $project, array $wanted): array
    {
        $becomes = [];
        foreach ($wanted as $condition => $value) {
            $becomes[$condition] = match ($condition) {
                'status_id' => $this->tasks->workflow($project)->get(Uuid::fromString(\is_string($value) ? $value : ''))->id()->value,
                'status_class' => (\is_string($value) ? StatusClass::tryFrom($value) : null)->value ?? throw new DomainError('invalid_rule', '"status_class" must be one of: '.implode(', ', array_column(StatusClass::cases(), 'value')).'.'),
                'fields' => $this->fieldValues($project, $value),
                default => throw new DomainError('invalid_rule', \sprintf('"becomes" cannot have "%s". Allowed: status_id, status_class, fields.', $condition)),
            };
        }

        return $becomes;
    }

    /** @return array<string, string|int|float> */
    private function fieldValues(Uuid $project, mixed $wanted): array
    {
        if (!\is_array($wanted) || [] === $wanted || array_is_list($wanted)) {
            throw new DomainError('invalid_rule', '"fields" must be an object like {"priority": "Urgent"}.');
        }
        $set = $this->tasks->fieldSet($project);
        $values = [];
        foreach ($wanted as $key => $value) {
            $field = $set->byKey((string) $key);
            $accepted = $field->accept(FieldType::Tags === $field->type() ? [$value] : $value);
            $values[(string) $key] = (\is_array($accepted) ? $accepted[0] : $accepted)
                ?? throw new DomainError('invalid_rule', \sprintf('Say what "%s" must become. To react to any change, put "fields.%s" in "changed".', $key, $key));
        }

        return $values;
    }

    /**
     * @param list<string> $wanted
     *
     * @return list<string>
     */
    private function changed(Uuid $project, array $wanted): array
    {
        $fields = $this->tasks->fieldSet($project);
        foreach ($wanted as $subject) {
            if (str_starts_with($subject, 'fields.')) {
                $fields->byKey(substr($subject, 7));
            } elseif (!\in_array($subject, Rule::SUBJECTS, true)) {
                throw new DomainError('invalid_rule', \sprintf('"changed" cannot have "%s". Allowed: %s and fields.<key>.', $subject, implode(', ', Rule::SUBJECTS)));
            }
        }

        return $wanted;
    }

    /** @param list<Uuid> $byRoles */
    private function assertRolesExist(ProjectTeam $team, ?Uuid $approver, array $byRoles): void
    {
        foreach (null === $approver ? $byRoles : [$approver, ...$byRoles] as $role) {
            $team->role($role);
        }
    }

    private function lockedTeam(Uuid $by, Uuid $project): ProjectTeam
    {
        $this->projects->lock($project);
        $team = $this->projects->team($project);
        $team->require($by, Permission::ManageRules);

        return $team;
    }

    private function project(Uuid $id): Project
    {
        return $this->projects->find($id) ?? throw DomainError::notFound('Project');
    }

    /** @return array<string, mixed> */
    private static function state(Rule $rule, ProjectTeam $team): array
    {
        return [
            'name' => $rule->name(),
            'effect' => $rule->effect()->value,
            'approver_role' => null === $rule->approverRoleId() ? null : $team->role($rule->approverRoleId())->name(),
            'own_approval' => $rule->ownApproval(),
            'by_roles' => array_map(static fn (Uuid $id): string => $team->role($id)->name(), $rule->byRoleIds()),
            'becomes' => $rule->becomes(),
            'changed' => $rule->changed(),
        ];
    }
}
