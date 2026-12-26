<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Workspace\Invitations;
use App\Domain\Actor\Actor;
use App\Domain\Shared\Uuid;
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

    #[Route('/workspaces/{workspace}/invitations', methods: ['GET'], options: [IndexController::SUMMARY => 'Invitations that still work.'])]
    public function list(Uuid $workspace, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::items(array_map(View::invitation(...), $this->invitations->open($actor->id(), $workspace))));
    }

    #[Route('/workspaces/{workspace}/invitations', defaults: [IdempotencyListener::SECRET => 'code'], methods: ['POST'], options: [IndexController::SUMMARY => 'Invite one participant: manager, note, expires_in_days. The code is shown only in this answer.'])]
    public function invite(Uuid $workspace, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['manager', 'note', 'expires_in_days']);
        [$invitation, $code] = $this->invitations->invite(
            $actor->id(),
            $workspace,
            $input->bool('manager', false),
            $input->optionalString('note'),
            $input->optionalInt('expires_in_days') ?? self::DAYS,
        );

        return new ApiResponse([...View::invitation($invitation), 'code' => $code], 201);
    }

    #[Route('/workspaces/{workspace}/invitations/{invitation}', methods: ['DELETE'], options: [IndexController::SUMMARY => 'Revoke an invitation.'])]
    public function revoke(Uuid $workspace, Uuid $invitation, Actor $actor): Response
    {
        $this->invitations->revoke($actor->id(), $workspace, $invitation);

        return new Response(status: 204);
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
            'token' => $joined->token?->plain,
        ], 201);
    }
}
