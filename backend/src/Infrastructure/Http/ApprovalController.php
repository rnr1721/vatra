<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Rule\ApprovalDetails;
use App\Application\Rule\Approvals;
use App\Domain\Actor\Actor;
use App\Domain\Rule\ApprovalFilter;
use App\Domain\Rule\ApprovalState;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/approvals')]
final readonly class ApprovalController
{
    public function __construct(private Approvals $approvals)
    {
    }

    #[Route('', methods: ['GET'], options: [IndexController::SUMMARY => 'Changes that wait or waited for approval, in all my projects. With waiting_for=me only those where my word is needed. Filters: project, task, requested_by (id, me), state (pending, approved, rejected, cancelled, outdated). Pages: limit, after.'])]
    public function list(Request $request, Actor $actor): ApiResponse
    {
        $query = Query::of($request, ['waiting_for', 'project', 'task', 'requested_by', 'state', 'limit', 'after']);
        $waitingForMe = null !== $query->string('waiting_for');
        if ($waitingForMe && 'me' !== $query->string('waiting_for')) {
            throw new DomainError('invalid_parameter', 'The parameter "waiting_for" can only be "me".');
        }
        if ($waitingForMe && null !== $query->string('state')) {
            throw new DomainError('invalid_parameter', 'Only pending requests wait for someone, so "waiting_for" goes without "state".');
        }
        $limit = $query->limit();
        $found = $this->approvals->matching(new ApprovalFilter(
            visibleTo: $actor->id(),
            project: $query->uuid('project'),
            task: $query->uuid('task'),
            requestedBy: 'me' === $query->string('requested_by') ? $actor->id() : $query->uuid('requested_by'),
            state: $waitingForMe ? ApprovalState::Pending : $query->enum('state', ApprovalState::class),
        ), $limit + 1, $query->uuid('after'), $waitingForMe);

        return new ApiResponse(View::page($found, $limit, View::approval(...), static fn (ApprovalDetails $d): string => $d->approval->id()->value));
    }

    #[Route('/{approval}', methods: ['GET'], options: [IndexController::SUMMARY => 'One request: what exactly will change, who asked, whose word it waits for.'])]
    public function get(Uuid $approval, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::approval($this->approvals->get($actor->id(), $approval)));
    }

    #[Route('/{approval}/approve', methods: ['POST'], options: [IndexController::SUMMARY => 'Approve. After the last needed word the change happens at once. May carry a note.'])]
    public function approve(Uuid $approval, Request $request, Actor $actor): ApiResponse
    {
        $note = '' === $request->getContent() ? null : Input::of($request, ['note'])->optionalString('note');

        return new ApiResponse(View::approval($this->approvals->approve($actor->id(), $approval, $note)));
    }

    #[Route('/{approval}/reject', methods: ['POST'], options: [IndexController::SUMMARY => 'Reject. The note with the reason is required.'])]
    public function reject(Uuid $approval, Request $request, Actor $actor): ApiResponse
    {
        $note = trim(Input::of($request, ['note'])->string('note'));
        if ('' === $note) {
            throw new DomainError('field_required', 'Say why in "note", so that whoever asked knows what to do next.');
        }

        return new ApiResponse(View::approval($this->approvals->reject($actor->id(), $approval, $note)));
    }

    #[Route('/{approval}/cancel', methods: ['POST'], options: [IndexController::SUMMARY => 'Take back my own request.'])]
    public function cancel(Uuid $approval, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::approval($this->approvals->cancel($actor->id(), $approval)));
    }
}
