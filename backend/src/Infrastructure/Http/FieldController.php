<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Task\Fields;
use App\Domain\Actor\Actor;
use App\Domain\Shared\Uuid;
use App\Domain\Task\FieldType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/projects/{project}/fields')]
final readonly class FieldController
{
    public function __construct(private Fields $fields)
    {
    }

    #[Route('', methods: ['GET'], options: [IndexController::SUMMARY => 'Fields that tasks of a project have, with their types and options.'])]
    public function list(Uuid $project, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::items(array_map(View::field(...), $this->fields->list($actor->id(), $project))));
    }

    #[Route('', methods: ['POST'], options: [IndexController::SUMMARY => 'Add a field. Types: text, number, date, choice (needs options), tags.'])]
    public function add(Uuid $project, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['key', 'name', 'type', 'description', 'options', 'position']);

        return new ApiResponse(View::field($this->fields->add(
            $actor->id(),
            $project,
            $input->string('key'),
            $input->string('name'),
            $input->enum('type', FieldType::class),
            $input->optionalString('description'),
            $input->has('options') ? $input->strings('options') : [],
            $input->optionalInt('position'),
        )), 201);
    }

    /** What is not sent stays as it is. The key and the type never change. */
    #[Route('/{field}', methods: ['PATCH'], options: [IndexController::SUMMARY => 'Change a field. To rename an option, send the new list in options and {"old": "new"} in replace_options.'])]
    public function change(Uuid $project, Uuid $field, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['name', 'description', 'options', 'replace_options', 'position']);
        $change = [];
        if ($input->has('name')) {
            $change['name'] = $input->string('name');
        }
        if ($input->has('description')) {
            $change['description'] = $input->optionalString('description');
        }
        if ($input->has('options')) {
            $change['options'] = $input->strings('options');
        }
        if ($input->has('position')) {
            $change['position'] = $input->int('position');
        }

        return new ApiResponse(View::field($this->fields->change($actor->id(), $project, $field, $change, $input->stringMap('replace_options'))));
    }

    #[Route('/{field}', methods: ['DELETE'], options: [IndexController::SUMMARY => 'Delete a field. If tasks have values in it, send with_values=true.'])]
    public function remove(Uuid $project, Uuid $field, Request $request, Actor $actor): Response
    {
        $this->fields->remove($actor->id(), $project, $field, Query::of($request, ['with_values'])->bool('with_values') ?? false);

        return new Response(status: 204);
    }
}
