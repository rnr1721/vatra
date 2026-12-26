<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Workspace\Invitations;
use App\Domain\Actor\Actor;
use App\Domain\Shared\Uuid;
use App\Domain\Workspace\Invitation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1')]
final readonly class InvitationController
{
    private const int DAYS = 7;

    public function __construct(private Invitations $invitations)
    {
    }

    #[Route('/workspaces/{workspace}/invitations', methods: ['GET'], options: [IndexController::SUMMARY => 'Invitations nobody has used yet. With works=false whoever wrote it may not invite like this now.'])]
    public function list(Uuid $workspace, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::items(array_map(
            fn (Invitation $i): array => [...View::invitation($i), 'works' => $this->invitations->holds($i)],
            $this->invitations->open($actor->id(), $workspace),
        )));
    }

    #[Route('/workspaces/{workspace}/invitations', defaults: [IdempotencyListener::SECRET => 'code'], methods: ['POST'], options: [IndexController::SUMMARY => 'Invite one participant: note, expires_in_days, manager, and project_id with role_ids to lead them right into a project. The code is shown only in this answer.'])]
    public function invite(Uuid $workspace, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['manager', 'note', 'expires_in_days', 'project_id', 'role_ids']);
        [$invitation, $code] = $this->invitations->invite(
            $actor->id(),
            $workspace,
            $input->bool('manager', false),
            $input->optionalString('note'),
            $input->optionalInt('expires_in_days') ?? self::DAYS,
            $input->optionalUuid('project_id'),
            $input->has('role_ids') ? $input->uuids('role_ids') : [],
        );

        return new ApiResponse([...View::invitation($invitation), 'code' => $code], 201);
    }

    #[Route('/workspaces/{workspace}/invitations/{invitation}', methods: ['DELETE'], options: [IndexController::SUMMARY => 'Revoke an invitation.'])]
    public function revoke(Uuid $workspace, Uuid $invitation, Actor $actor): Response
    {
        $this->invitations->revoke($actor->id(), $workspace, $invitation);

        return new Response(status: 204);
    }

    /** POST, because the code must not stay in the logs together with the address. */
    #[Route('/invitations/look', defaults: ['_public' => true], methods: ['POST'], options: [IndexController::SUMMARY => 'Who invites me and where, by the code. Nothing is accepted yet. No token needed.'])]
    public function look(Request $request): ApiResponse
    {
        return new ApiResponse(View::invited($this->invitations->look(Input::of($request, ['code'])->string('code'))));
    }

    /** With a token whoever owns it joins. Without one a new participant appears and gets a token. */
    #[Route('/invitations/accept', defaults: ['_public' => AuthenticationListener::OPTIONAL, IdempotencyListener::SECRET => 'token'], methods: ['POST'], options: [IndexController::SUMMARY => 'Accept an invitation by its code. With my token I join as myself; without a token send a name and get a token, shown only in this answer.'])]
    public function accept(Request $request, ?Actor $actor): ApiResponse
    {
        $input = Input::of($request, null === $actor ? ['code', 'name', 'label'] : ['code']);
        $joined = $this->invitations->accept(
            $input->string('code'),
            $actor,
            null === $actor ? $input->string('name') : null,
            null === $actor ? $input->optionalString('label') : null,
        );

        return new ApiResponse([
            'workspace' => View::workspace($joined->workspace),
            ...View::workspaceMember($joined->member, $joined->actor),
            'project' => null === $joined->project ? null : View::project($joined->project),
            'token' => $joined->token?->plain,
        ], 201);
    }
}
