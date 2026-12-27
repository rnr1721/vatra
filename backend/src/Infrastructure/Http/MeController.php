<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Access\Limits;
use App\Application\Access\MyTokens;
use App\Domain\Access\Credential;
use App\Domain\Actor\Actor;
use App\Domain\Shared\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/me')]
final readonly class MeController
{
    public function __construct(private Limits $limits, private MyTokens $tokens, private RequestStack $requests)
    {
    }

    #[Route('', methods: ['GET'], options: [IndexController::SUMMARY => 'Who I am, and how many requests per minute I may send (0 means no limit).'])]
    public function me(Actor $actor): ApiResponse
    {
        return new ApiResponse([
            ...View::actor($actor),
            'status' => $actor->status()->value,
            'can_create_workspaces' => $actor->canCreateWorkspaces(),
            'requests_per_minute' => $this->limits->perMinute($actor),
        ]);
    }

    #[Route('/tokens', methods: ['GET'], options: [IndexController::SUMMARY => 'My tokens that work, until when, and when each was last used, give or take an hour. The tokens themselves cannot be seen again.'])]
    public function tokens(Actor $actor): ApiResponse
    {
        // Tools of MCP come here by an inner request, and the token is on the outer one.
        $hash = (string) $this->requests->getMainRequest()?->attributes->get(AuthenticationListener::TOKEN_HASH);

        return new ApiResponse(View::items(array_map(
            static fn (Credential $c): array => View::token($c, $c->has($hash)),
            $this->tokens->list($actor->id()),
        )));
    }

    #[Route('/tokens', defaults: [IdempotencyListener::SECRET => 'token'], methods: ['POST'], options: [IndexController::SUMMARY => 'One more token for me, with a title. With expires_in_days it stops working by itself. It is shown only in this answer.'])]
    public function issue(Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['title', 'expires_in_days']);

        return new ApiResponse(['token' => $this->tokens->issue($actor->id(), $input->string('title'), $input->optionalInt('expires_in_days'))->plain], 201);
    }

    #[Route('/tokens/{token}', methods: ['DELETE'], options: [IndexController::SUMMARY => 'Revoke one of my tokens.'])]
    public function revoke(Uuid $token, Actor $actor): Response
    {
        $this->tokens->revoke($actor->id(), $token);

        return new Response(status: 204);
    }
}
