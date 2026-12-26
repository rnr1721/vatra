<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Project\Projects;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Project\Membership;
use App\Domain\Shared\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/projects/{project}')]
final readonly class ProjectTeamController
{
    public function __construct(private Projects $projects, private ActorRepository $actors)
    {
    }

    #[Route('/roles', methods: ['GET'], options: [IndexController::SUMMARY => 'Roles of a project and their permissions.'])]
    public function roles(Uuid $project, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::items(array_map(View::role(...), $this->projects->team($actor->id(), $project)->roles())));
    }

    #[Route('/roles', methods: ['POST'], options: [IndexController::SUMMARY => 'Create a role.'])]
    public function addRole(Uuid $project, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['name', 'permissions']);
        $role = $this->projects->addRole($actor->id(), $project, $input->string('name'), $input->strings('permissions'));

        return new ApiResponse(View::role($role), 201);
    }

    #[Route('/roles/{role}', methods: ['PATCH'], options: [IndexController::SUMMARY => 'Change a role.'])]
    public function changeRole(Uuid $project, Uuid $role, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['name', 'permissions']);

        return new ApiResponse(View::role($this->projects->changeRole(
            $actor->id(),
            $project,
            $role,
            $input->has('name') ? $input->string('name') : null,
            $input->has('permissions') ? $input->strings('permissions') : null,
        )));
    }

    #[Route('/roles/{role}', methods: ['DELETE'], options: [IndexController::SUMMARY => 'Delete a role that nobody has.'])]
    public function removeRole(Uuid $project, Uuid $role, Actor $actor): Response
    {
        $this->projects->removeRole($actor->id(), $project, $role);

        return new Response(status: 204);
    }

    #[Route('/members', methods: ['GET'], options: [IndexController::SUMMARY => 'Members of a project.'])]
    public function members(Uuid $project, Actor $actor): ApiResponse
    {
        $members = $this->projects->team($actor->id(), $project)->members();
        $actors = $this->actors->findMany(array_map(static fn (Membership $m): Uuid => $m->actorId(), $members));

        return new ApiResponse(View::items(array_map(
            static fn (Membership $m): array => View::projectMember($m, $actors[$m->actorId()->value]),
            $members,
        )));
    }

    /** Adds a member of the workspace to the project or replaces their roles. Safe to repeat. */
    #[Route('/members/{member}', methods: ['PUT'], options: [IndexController::SUMMARY => 'Add a member or replace their roles.'])]
    public function assign(Uuid $project, Uuid $member, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['role_ids']);
        $assigned = $this->projects->assign($actor->id(), $project, $member, $input->uuids('role_ids'));

        return new ApiResponse(View::projectMember($assigned, $this->actors->findMany([$member])[$member->value]));
    }

    #[Route('/members/{member}', methods: ['DELETE'], options: [IndexController::SUMMARY => 'Remove a member or leave.'])]
    public function removeMember(Uuid $project, Uuid $member, Actor $actor): Response
    {
        $this->projects->removeMember($actor->id(), $project, $member);

        return new Response(status: 204);
    }
}
