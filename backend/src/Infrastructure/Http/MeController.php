<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Actor\Actor;
use Symfony\Component\Routing\Attribute\Route;

final class MeController
{
    #[Route('/api/v1/me', methods: ['GET'], options: [IndexController::SUMMARY => 'Who I am.'])]
    public function __invoke(Actor $actor): ApiResponse
    {
        return new ApiResponse([...View::actor($actor), 'status' => $actor->status()->value, 'can_create_workspaces' => $actor->canCreateWorkspaces()]);
    }
}
