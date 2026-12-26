<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Decision\DecisionDetails;
use App\Application\Decision\Decisions;
use App\Domain\Actor\Actor;
use App\Domain\Decision\DecisionFilter;
use App\Domain\Decision\DecisionState;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1')]
final readonly class DecisionController
{
    public function __construct(private Decisions $decisions)
    {
    }

    #[Route('/projects/{project}/decisions', methods: ['POST'], options: [IndexController::SUMMARY => 'Propose a decision: what, why, task_id, source_comment_ids, replaces_id. With accept=true write down what is already agreed.'])]
    public function propose(Uuid $project, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['what', 'why', 'task_id', 'source_comment_ids', 'replaces_id', 'accept']);

        return new ApiResponse(View::decision($this->decisions->propose(
            $actor->id(),
            $project,
            $input->string('what'),
            $input->string('why'),
            $input->optionalUuid('task_id'),
            $input->has('source_comment_ids') ? $input->uuids('source_comment_ids') : [],
            $input->optionalUuid('replaces_id'),
            $input->bool('accept', false),
        )), 201);
    }

    #[Route('/decisions', methods: ['GET'], options: [IndexController::SUMMARY => 'Decisions in all my projects. With waiting_for=me only proposed ones where I have the last word. Filters: project, task (id, none), state (proposed, accepted, rejected, withdrawn, replaced). Pages: limit, after.'])]
    public function list(Request $request, Actor $actor): ApiResponse
    {
        $query = Query::of($request, ['waiting_for', 'project', 'task', 'state', 'limit', 'after']);
        $waitingForMe = null !== $query->string('waiting_for');
        if ($waitingForMe && ('me' !== $query->string('waiting_for') || null !== $query->string('state'))) {
            throw new DomainError('invalid_parameter', 'The parameter "waiting_for" can only be "me" and goes without "state".');
        }
        $limit = $query->limit();
        $project = $query->uuid('project');
        $withoutTask = 'none' === $query->string('task');
        $found = $this->decisions->matching(new DecisionFilter(
            visibleTo: $actor->id(),
            projects: null === $project ? null : [$project],
            task: $withoutTask ? null : $query->uuid('task'),
            withoutTask: $withoutTask,
            state: $query->enum('state', DecisionState::class),
        ), $limit + 1, $query->uuid('after'), $waitingForMe);

        return new ApiResponse(View::page($found, $limit, View::decision(...), static fn (DecisionDetails $d): string => $d->decision->id()->value));
    }

    #[Route('/decisions/{decision}', methods: ['GET'], options: [IndexController::SUMMARY => 'One decision: what, why, by whom, and what has replaced it.'])]
    public function get(Uuid $decision, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::decision($this->decisions->get($actor->id(), $decision)));
    }

    #[Route('/decisions/{decision}/accept', methods: ['POST'], options: [IndexController::SUMMARY => 'Accept a proposed decision. The one it replaces stops being in force. May carry a note.'])]
    public function accept(Uuid $decision, Request $request, Actor $actor): ApiResponse
    {
        $note = '' === $request->getContent() ? null : Input::of($request, ['note'])->optionalString('note');

        return new ApiResponse(View::decision($this->decisions->accept($actor->id(), $decision, $note)));
    }

    #[Route('/decisions/{decision}/reject', methods: ['POST'], options: [IndexController::SUMMARY => 'Reject a proposed decision. The note with the reason is required.'])]
    public function reject(Uuid $decision, Request $request, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::decision($this->decisions->reject($actor->id(), $decision, Input::of($request, ['note'])->string('note'))));
    }

    #[Route('/decisions/{decision}/withdraw', methods: ['POST'], options: [IndexController::SUMMARY => 'Take back my own proposal.'])]
    public function withdraw(Uuid $decision, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::decision($this->decisions->withdraw($actor->id(), $decision)));
    }
}
