<?php

declare(strict_types=1);

namespace App\Domain\Project;

use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;

/** A named set of permissions. Roles are data of the project, the core knows none by name. */
class Role
{
    private string $name;

    /** @var list<string> */
    private array $permissions;

    public function __construct(
        private Uuid $id,
        private Uuid $projectId,
        string $name,
        PermissionSet $permissions,
    ) {
        $this->change($name, $permissions);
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

    public function permissions(): PermissionSet
    {
        return PermissionSet::of($this->permissions);
    }

    public function change(string $name, PermissionSet $permissions): void
    {
        $this->name = Text::required($name, 60, 'invalid_role_name', 'The role name');
        $this->permissions = $permissions->values;
    }
}
