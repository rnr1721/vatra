<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Workspace\Workspaces;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Shared\Uuid;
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

    #[Route('', methods: ['GET'])]
    public function list(Actor $actor): ApiResponse
    {
        return new ApiResponse(View::items(array_map(View::workspace(...), $this->repository->ofActor($actor->id()))));
    }

    #[Route('', methods: ['POST'])]
    public function create(Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['name']);

        return new ApiResponse(View::workspace($this->workspaces->create($actor, $input->string('name'))), 201);
    }

    #[Route('/{workspace}', methods: ['GET'])]
    public function get(Uuid $workspace, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::workspace($this->workspaces->get($actor->id(), $workspace)));
    }

    #[Route('/{workspace}', methods: ['PATCH'])]
    public function rename(Uuid $workspace, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['name']);

        return new ApiResponse(View::workspace($this->workspaces->rename($actor->id(), $workspace, $input->string('name'))));
    }

    #[Route('/{workspace}/members', methods: ['GET'])]
    public function members(Uuid $workspace, Actor $actor): ApiResponse
    {
        $members = $this->workspaces->members($actor->id(), $workspace);
        $actors = $this->actors->findMany(array_map(static fn (WorkspaceMember $m): Uuid => $m->actorId(), $members));

        return new ApiResponse(View::items(array_map(
            static fn (WorkspaceMember $m): array => View::workspaceMember($m, $actors[$m->actorId()->value]),
            $members,
        )));
    }

    #[Route('/{workspace}/members', defaults: [IdempotencyListener::SECRET => 'token'], methods: ['POST'])]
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

    #[Route('/{workspace}/members/{member}', methods: ['PATCH'])]
    public function changeMember(Uuid $workspace, Uuid $member, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['manager']);
        $changed = $this->workspaces->setManager($actor->id(), $workspace, $member, $input->bool('manager'));

        return new ApiResponse(View::workspaceMember($changed, $this->actors->findMany([$member])[$member->value]));
    }

    #[Route('/{workspace}/members/{member}', methods: ['DELETE'])]
    public function removeMember(Uuid $workspace, Uuid $member, Actor $actor): Response
    {
        $this->workspaces->removeMember($actor->id(), $workspace, $member);

        return new Response(status: 204);
    }
}
