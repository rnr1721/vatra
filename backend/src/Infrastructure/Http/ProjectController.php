<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Project\Projects;
use App\Domain\Actor\Actor;
use App\Domain\Project\Language;
use App\Domain\Project\Permission;
use App\Domain\Project\PermissionSet;
use App\Domain\Project\Project;
use App\Domain\Shared\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1')]
final readonly class ProjectController
{
    public function __construct(private Projects $projects)
    {
    }

    /** Everything the core can check, so a client does not have to guess. */
    #[Route('/permissions', methods: ['GET'], options: [IndexController::SUMMARY => 'Every permission a role can hold.'])]
    public function permissions(): ApiResponse
    {
        return new ApiResponse(View::items([
            ['name' => PermissionSet::ALL, 'description' => 'Every permission, including those added in later versions.'],
            ...array_map(
                static fn (Permission $p): array => ['name' => $p->value, 'description' => $p->description()],
                Permission::cases(),
            ),
        ]));
    }

    /** Where a participant starts when all they have is a token. */
    #[Route('/projects', methods: ['GET'], options: [IndexController::SUMMARY => 'All my projects with my permissions in each.'])]
    public function mine(Actor $actor): ApiResponse
    {
        return new ApiResponse(View::items(array_map(View::projectAccess(...), $this->projects->mine($actor->id()))));
    }

    #[Route('/workspaces/{workspace}/projects', methods: ['GET'], options: [IndexController::SUMMARY => 'My projects in one workspace.'])]
    public function list(Uuid $workspace, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::items(array_map(View::projectAccess(...), $this->projects->list($actor->id(), $workspace))));
    }

    #[Route('/workspaces/{workspace}/projects', methods: ['POST'], options: [IndexController::SUMMARY => 'Create a project: key, name, description, responsible, and language (en, uk, ru) for the names of its first statuses, fields and roles.'])]
    public function create(Uuid $workspace, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['key', 'name', 'description', 'responsible', 'language']);
        $project = $this->projects->create(
            $actor->id(),
            $workspace,
            $input->string('key'),
            $input->string('name'),
            $input->optionalString('description'),
            $input->optionalString('responsible'),
            $input->has('language') ? $input->enum('language', Language::class) : Language::English,
        );

        return new ApiResponse(View::project($project), 201);
    }

    /** Also tells the caller what they may do here. */
    #[Route('/projects/{project}', methods: ['GET'], options: [IndexController::SUMMARY => 'One project with my permissions.'])]
    public function get(Uuid $project, Actor $actor): ApiResponse
    {
        return new ApiResponse([
            ...View::project($this->projects->get($actor->id(), $project)),
            'my_permissions' => $this->projects->team($actor->id(), $project)->permissionsOf($actor->id())->values,
        ]);
    }

    /** Fields that are not sent stay as they are. */
    #[Route('/projects/{project}', methods: ['PATCH'], options: [IndexController::SUMMARY => 'Change a project.'])]
    public function change(Uuid $project, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['name', 'description', 'responsible']);

        return new ApiResponse(View::project($this->projects->change(
            $actor->id(),
            $project,
            static fn (Project $p) => $p->change(
                $input->has('name') ? $input->string('name') : $p->name(),
                $input->has('description') ? $input->optionalString('description') : $p->description(),
                $input->has('responsible') ? $input->optionalString('responsible') : $p->responsible(),
            ),
        )));
    }
}
