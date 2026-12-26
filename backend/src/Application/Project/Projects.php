<?php

declare(strict_types=1);

namespace App\Application\Project;

use App\Application\Journal\Journal;
use App\Application\Shared\Clock;
use App\Application\Shared\Transaction;
use App\Application\Task\Departure;
use App\Domain\Inbox\Reason;
use App\Domain\Journal\Action;
use App\Domain\Project\Membership;
use App\Domain\Project\Permission;
use App\Domain\Project\PermissionSet;
use App\Domain\Project\Project;
use App\Domain\Project\ProjectAccess;
use App\Domain\Project\ProjectRepository;
use App\Domain\Project\ProjectTeam;
use App\Domain\Project\Role;
use App\Domain\Rule\RuleRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\FieldSet;
use App\Domain\Task\TaskRepository;
use App\Domain\Task\Workflow;
use App\Domain\Workspace\WorkspaceRepository;

final readonly class Projects
{
    /** A new project is ready to use. After that the roles belong to the project. */
    private const array STANDARD_ROLES = [
        'Owner' => [PermissionSet::ALL],
        'Contributor' => ['tasks.create', 'tasks.change', 'tasks.comment', 'decisions.propose'],
    ];

    public function __construct(
        private ProjectRepository $projects,
        private WorkspaceRepository $workspaces,
        private TaskRepository $tasks,
        private RuleRepository $rules,
        private Journal $journal,
        private Departure $departure,
        private Transaction $transaction,
        private Clock $clock,
    ) {
    }

    public function create(Uuid $by, Uuid $workspace, string $key, string $name, ?string $description, ?string $responsible): Project
    {
        return $this->transaction->run(function () use ($by, $workspace, $key, $name, $description, $responsible): Project {
            $this->workspaces->lock($workspace);
            $this->workspaces->team($workspace)->requireManager($by);

            $now = $this->clock->now();
            $project = new Project(Uuid::generate($now), $workspace, $key, $name, $description, $responsible, $now);
            if ($this->projects->keyExists($workspace, $key)) {
                throw DomainError::conflict('project_key_taken', \sprintf('The workspace already has a project with the key %s.', $key));
            }
            $this->projects->add($project);

            $roles = [];
            foreach (self::STANDARD_ROLES as $role => $permissions) {
                $roles[$role] = new Role(Uuid::generate($now), $project->id(), $role, PermissionSet::of($permissions));
                $this->projects->addRole($roles[$role]);
            }
            $this->projects->addMember(new Membership($project->id(), $by, [$roles['Owner']->id()], $now));
            foreach (Workflow::standard($project->id(), $now)->statuses() as $status) {
                $this->tasks->addStatus($status);
            }
            foreach (FieldSet::standard($project->id(), $now)->fields() as $field) {
                $this->tasks->addField($field);
            }
            $this->journal->record($project, $by, Action::ProjectCreated, null, $project->id(), Journal::diff([], self::state($project)));

            return $project;
        });
    }

    /** @return list<ProjectAccess> every project the actor belongs to, whatever the workspace */
    public function mine(Uuid $by): array
    {
        return $this->projects->ofActor($by);
    }

    /** @return list<ProjectAccess> only the projects the actor belongs to */
    public function list(Uuid $by, Uuid $workspace): array
    {
        $this->workspaces->team($workspace)->requireMember($by);

        return $this->projects->ofActor($by, $workspace);
    }

    public function get(Uuid $by, Uuid $id): Project
    {
        $this->projects->team($id)->permissionsOf($by);

        return $this->projects->find($id) ?? throw DomainError::notFound('Project');
    }

    /** @param callable(Project): void $change */
    public function change(Uuid $by, Uuid $id, callable $change): Project
    {
        return $this->transaction->run(function () use ($by, $id, $change): Project {
            $this->lockedTeam($id)->require($by, Permission::ManageProject);
            $project = $this->project($id);
            $before = self::state($project);
            $change($project);
            $this->recordChange($project, $by, Action::ProjectChanged, Permission::ManageProject, $id, $before, self::state($project));

            return $project;
        });
    }

    public function team(Uuid $by, Uuid $id): ProjectTeam
    {
        $team = $this->projects->team($id);
        $team->permissionsOf($by);

        return $team;
    }

    /** @param list<string> $permissions */
    public function addRole(Uuid $by, Uuid $id, string $name, array $permissions): Role
    {
        return $this->transaction->run(function () use ($by, $id, $name, $permissions): Role {
            $role = $this->lockedTeam($id)->addRole($by, Uuid::generate($this->clock->now()), $name, PermissionSet::of($permissions));
            $this->projects->addRole($role);
            $this->recordChange($this->project($id), $by, Action::RoleCreated, Permission::ManageRoles, $role->id(), [], self::roleState($role));

            return $role;
        });
    }

    /** @param list<string>|null $permissions null keeps the current value */
    public function changeRole(Uuid $by, Uuid $id, Uuid $role, ?string $name, ?array $permissions): Role
    {
        return $this->transaction->run(function () use ($by, $id, $role, $name, $permissions): Role {
            $team = $this->lockedTeam($id);
            $before = [];
            foreach ($team->roles() as $existing) {
                if ($existing->id()->equals($role)) {
                    $before = self::roleState($existing);
                }
            }
            $changed = $team->changeRole($by, $role, $name, null === $permissions ? null : PermissionSet::of($permissions));
            $this->recordChange($this->project($id), $by, Action::RoleChanged, Permission::ManageRoles, $role, $before, self::roleState($changed));

            return $changed;
        });
    }

    public function removeRole(Uuid $by, Uuid $id, Uuid $role): void
    {
        $this->transaction->run(function () use ($by, $id, $role): void {
            $removed = $this->lockedTeam($id)->removeRole($by, $role);
            $this->rules->ofProject($id)->assertRoleIsFree($role);
            $this->projects->removeRole($removed);
            $this->recordChange($this->project($id), $by, Action::RoleDeleted, Permission::ManageRoles, $role, self::roleState($removed), []);
        });
    }

    /** @param list<Uuid> $roles */
    public function assign(Uuid $by, Uuid $id, Uuid $target, array $roles): Membership
    {
        $workspace = $this->get($by, $id)->workspaceId();

        return $this->transaction->run(function () use ($by, $id, $target, $roles, $workspace): Membership {
            // The workspace first, like everywhere: the target must not leave it meanwhile.
            $this->workspaces->lock($workspace);
            $team = $this->lockedTeam($id);
            $current = $team->find($target);
            $before = null === $current ? [] : ['roles' => $team->roleNames($current)];
            $this->assertMayAppoint($team, $by, $target, $roles);
            $member = $team->assign($by, $target, $roles, $this->clock->now());
            $this->workspaces->team($workspace)->find($target);
            if (null === $current) {
                $this->projects->addMember($member);
            }
            $action = null === $current ? Action::MemberAdded : Action::MemberChanged;
            $this->recordChange($this->project($id), $by, $action, Permission::ManageMembers, $target, $before, ['roles' => $team->roleNames($member)], [$target->value => Reason::Membership]);

            return $member;
        });
    }

    public function removeMember(Uuid $by, Uuid $id, Uuid $target): void
    {
        $this->transaction->run(function () use ($by, $id, $target): void {
            $team = $this->lockedTeam($id);
            $member = $team->remove($by, $target);
            $this->departure->complete($this->project($id), $team, $member, $by, $by->equals($target) ? null : Permission::ManageMembers);
        });
    }

    /**
     * A role that approves changes gives power that permissions do not show. So it is given only by those
     * who already have it or who decide about the rules anyway.
     *
     * @param list<Uuid> $roles
     */
    private function assertMayAppoint(ProjectTeam $team, Uuid $by, Uuid $target, array $roles): void
    {
        if ($team->permissionsOf($by)->has(Permission::ManageRules)) {
            return;
        }
        $rules = $this->rules->ofProject($team->projectId());
        foreach ($roles as $role) {
            if (!$team->hasRole($target, $role) && !$team->hasRole($by, $role) && $rules->isApprover($role)) {
                throw DomainError::forbidden('approver_role', 'This role approves changes. Only those who have it themselves or manage the rules can give it.');
            }
        }
    }

    private function lockedTeam(Uuid $id): ProjectTeam
    {
        $this->projects->lock($id);

        return $this->projects->team($id);
    }

    private function project(Uuid $id): Project
    {
        return $this->projects->find($id) ?? throw DomainError::notFound('Project');
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<string, Reason> $tell
     */
    private function recordChange(Project $project, Uuid $by, Action $action, Permission $permission, Uuid $subject, array $before, array $after, array $tell = []): void
    {
        $changes = Journal::diff($before, $after);
        if ([] !== $changes) {
            $this->journal->record($project, $by, $action, $permission, $subject, $changes, tell: $tell);
        }
    }

    /** @return array<string, mixed> */
    private static function state(Project $project): array
    {
        return [
            'key' => $project->key(),
            'name' => $project->name(),
            'description' => $project->description(),
            'responsible' => $project->responsible(),
        ];
    }

    /** @return array<string, mixed> */
    private static function roleState(Role $role): array
    {
        return ['name' => $role->name(), 'permissions' => $role->permissions()->values];
    }
}
