<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Actor\Actor;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class MeController
{
    #[Route('/api/v1/me', methods: ['GET'])]
    public function __invoke(Request $request): ApiResponse
    {
        /** @var Actor $actor */
        $actor = $request->attributes->get(AuthenticationListener::ACTOR);

        return new ApiResponse([
            'id' => $actor->id()->value,
            'name' => $actor->name(),
            'label' => $actor->label(),
            'status' => $actor->status()->value,
            'created_at' => $actor->createdAt()->format(\DATE_ATOM),
        ]);
    }
}
