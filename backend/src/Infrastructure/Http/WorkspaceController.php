<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Workspace\Workspaces;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Shared\Uuid;
use App\Domain\Workspace\Workspace;
use App\Domain\Workspace\WorkspaceMember;
use App\Domain\Workspace\WorkspaceRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/workspaces')]
final readonly class WorkspaceController
{
    public function __construct(
        private Workspaces $workspaces,
        private WorkspaceRepository $repository,
        private ActorRepository $actors,
    ) {
    }

    #[Route('', methods: ['GET'], options: [IndexController::SUMMARY => 'My workspaces, and whether I manage them: managers create projects and invite.'])]
    public function list(Actor $actor): ApiResponse
    {
        // Only managers create projects and invite, so everyone sees at once whether it is worth trying.
        return new ApiResponse(View::items(array_map(
            fn (Workspace $w): array => [...View::workspace($w), 'manager' => $this->repository->team($w->id())->isManager($actor->id())],
            $this->repository->ofActor($actor->id()),
        )));
    }

    #[Route('', methods: ['POST'], options: [IndexController::SUMMARY => 'Create a workspace, if the server allows me to.'])]
    public function create(Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['name']);

        return new ApiResponse(View::workspace($this->workspaces->create($actor, $input->string('name'))), 201);
    }

    #[Route('/{workspace}', methods: ['GET'], options: [IndexController::SUMMARY => 'One workspace.'])]
    public function get(Uuid $workspace, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::workspace($this->workspaces->get($actor->id(), $workspace)));
    }

    #[Route('/{workspace}', methods: ['PATCH'], options: [IndexController::SUMMARY => 'Rename a workspace.'])]
    public function rename(Uuid $workspace, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['name']);

        return new ApiResponse(View::workspace($this->workspaces->rename($actor->id(), $workspace, $input->string('name'))));
    }

    #[Route('/{workspace}/members', methods: ['GET'], options: [IndexController::SUMMARY => 'Members of a workspace.'])]
    public function members(Uuid $workspace, Actor $actor): ApiResponse
    {
        $members = $this->workspaces->members($actor->id(), $workspace);
        $actors = $this->actors->findMany(array_map(static fn (WorkspaceMember $m): Uuid => $m->actorId(), $members));

        return new ApiResponse(View::items(array_map(
            static fn (WorkspaceMember $m): array => View::workspaceMember($m, $actors[$m->actorId()->value]),
            $members,
        )));
    }

    #[Route('/{workspace}/members', defaults: [IdempotencyListener::SECRET => 'token'], methods: ['POST'], options: [IndexController::SUMMARY => 'Create a new actor. The token is shown only in this answer.'])]
    public function addMember(Uuid $workspace, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['name', 'label', 'manager']);
        $new = $this->workspaces->addMember(
            $actor->id(),
            $workspace,
            $input->string('name'),
            $input->optionalString('label'),
            $input->bool('manager', false),
        );

        // The token is shown only here and only once.
        return new ApiResponse([...View::workspaceMember($new->member, $new->actor), 'token' => $new->token->plain], 201);
    }

    #[Route('/{workspace}/members/{member}', methods: ['PATCH'], options: [IndexController::SUMMARY => 'Make a member a manager or not.'])]
    public function changeMember(Uuid $workspace, Uuid $member, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['manager']);
        $changed = $this->workspaces->setManager($actor->id(), $workspace, $member, $input->bool('manager'));

        return new ApiResponse(View::workspaceMember($changed, $this->actors->findMany([$member])[$member->value]));
    }

    #[Route('/{workspace}/members/{member}', methods: ['DELETE'], options: [IndexController::SUMMARY => 'Remove a member or leave.'])]
    public function removeMember(Uuid $workspace, Uuid $member, Actor $actor): Response
    {
        $this->workspaces->removeMember($actor->id(), $workspace, $member);

        return new Response(status: 204);
    }
}
