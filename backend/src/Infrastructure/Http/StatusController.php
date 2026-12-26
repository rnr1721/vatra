<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Task\Workflows;
use App\Domain\Actor\Actor;
use App\Domain\Shared\Uuid;
use App\Domain\Task\StatusClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/projects/{project}/statuses')]
final readonly class StatusController
{
    public function __construct(private Workflows $workflows)
    {
    }

    #[Route('', methods: ['GET'], options: [IndexController::SUMMARY => 'Statuses of a project in the order of its workflow.'])]
    public function list(Uuid $project, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::items(array_map(View::status(...), $this->workflows->statuses($actor->id(), $project))));
    }

    #[Route('', methods: ['POST'], options: [IndexController::SUMMARY => 'Add a status.'])]
    public function add(Uuid $project, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['name', 'class', 'position']);

        return new ApiResponse(View::status($this->workflows->add(
            $actor->id(),
            $project,
            $input->string('name'),
            $input->enum('class', StatusClass::class),
            $input->optionalInt('position'),
        )), 201);
    }

    /** Fields that are not sent stay as they are. */
    #[Route('/{status}', methods: ['PATCH'], options: [IndexController::SUMMARY => 'Rename, reorder or change the class of a status.'])]
    public function change(Uuid $project, Uuid $status, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['name', 'class', 'position']);

        return new ApiResponse(View::status($this->workflows->change(
            $actor->id(),
            $project,
            $status,
            $input->has('name') ? $input->string('name') : null,
            $input->has('class') ? $input->enum('class', StatusClass::class) : null,
            $input->optionalInt('position'),
        )));
    }

    #[Route('/{status}', methods: ['DELETE'], options: [IndexController::SUMMARY => 'Delete a status. Its tasks go to ?replace_with=<status id>.'])]
    public function remove(Uuid $project, Uuid $status, Request $request, Actor $actor): Response
    {
        $this->workflows->remove($actor->id(), $project, $status, Query::of($request, ['replace_with'])->uuid('replace_with'));

        return new Response(status: 204);
    }
}
