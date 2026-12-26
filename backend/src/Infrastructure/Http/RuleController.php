<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Rule\Rules;
use App\Domain\Actor\Actor;
use App\Domain\Rule\RuleEffect;
use App\Domain\Shared\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/projects/{project}/rules')]
final readonly class RuleController
{
    private const array FIELDS = ['name', 'effect', 'approver_role_id', 'own_approval', 'by_role_ids', 'becomes', 'changed'];

    public function __construct(private Rules $rules)
    {
    }

    #[Route('', methods: ['GET'], options: [IndexController::SUMMARY => 'Rules of a project: which changes of tasks are denied or need approval, and whose.'])]
    public function list(Uuid $project, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::items(array_map(View::rule(...), $this->rules->list($actor->id(), $project))));
    }

    #[Route('', methods: ['POST'], options: [IndexController::SUMMARY => 'Add a rule: effect (approval, deny), approver_role_id, own_approval, by_role_ids, becomes (status_id, status_class, fields), changed.'])]
    public function add(Uuid $project, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, self::FIELDS);

        return new ApiResponse(View::rule($this->rules->add(
            $actor->id(),
            $project,
            $input->string('name'),
            $input->enum('effect', RuleEffect::class),
            $input->optionalUuid('approver_role_id'),
            $input->bool('own_approval', false),
            $input->has('by_role_ids') ? $input->uuids('by_role_ids') : [],
            $input->object('becomes'),
            $input->has('changed') ? $input->strings('changed') : [],
        )), 201);
    }

    /** What is not sent stays as it is. */
    #[Route('/{rule}', methods: ['PATCH'], options: [IndexController::SUMMARY => 'Change a rule. It applies at once, to waiting requests too.'])]
    public function change(Uuid $project, Uuid $rule, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, self::FIELDS);
        $change = [];
        if ($input->has('name')) {
            $change['name'] = $input->string('name');
        }
        if ($input->has('effect')) {
            $change['effect'] = $input->enum('effect', RuleEffect::class);
        }
        if ($input->has('approver_role_id')) {
            $change['approver_role'] = $input->optionalUuid('approver_role_id');
        }
        if ($input->has('own_approval')) {
            $change['own_approval'] = $input->bool('own_approval');
        }
        if ($input->has('by_role_ids')) {
            $change['by_roles'] = $input->uuids('by_role_ids');
        }
        if ($input->has('becomes')) {
            $change['becomes'] = $input->object('becomes');
        }
        if ($input->has('changed')) {
            $change['changed'] = $input->strings('changed');
        }

        return new ApiResponse(View::rule($this->rules->change($actor->id(), $project, $rule, $change)));
    }

    #[Route('/{rule}', methods: ['DELETE'], options: [IndexController::SUMMARY => 'Delete a rule.'])]
    public function remove(Uuid $project, Uuid $rule, Actor $actor): Response
    {
        $this->rules->remove($actor->id(), $project, $rule);

        return new Response(status: 204);
    }
}
