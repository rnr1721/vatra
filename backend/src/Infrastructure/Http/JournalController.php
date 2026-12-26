<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Journal\ReadJournal;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Journal\Event;
use App\Domain\Shared\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** The journal can only be read. There is no route to change it. */
#[Route('/api/v1')]
final readonly class JournalController
{
    public function __construct(private ReadJournal $journal, private ActorRepository $actors)
    {
    }

    /** Remember the last number and ask for what came after it. */
    #[Route('/projects/{project}/events', methods: ['GET'], options: [IndexController::SUMMARY => 'The journal of a project: who did what, when, by which permission and why. Continue with after=<last number>.'])]
    public function ofProject(Uuid $project, Request $request, Actor $actor): ApiResponse
    {
        return $this->page($request, fn (int $after, int $limit): array => $this->journal->ofProject($actor->id(), $project, $after, $limit));
    }

    #[Route('/tasks/{task}/events', methods: ['GET'], options: [IndexController::SUMMARY => 'The journal of one task: everything that has happened to it.'])]
    public function ofTask(Uuid $task, Request $request, Actor $actor): ApiResponse
    {
        return $this->page($request, fn (int $after, int $limit): array => $this->journal->ofTask($actor->id(), $task, $after, $limit));
    }

    /** @param callable(int, int): list<Event> $read */
    private function page(Request $request, callable $read): ApiResponse
    {
        $query = Query::of($request, ['limit', 'after']);
        $limit = $query->limit();
        $events = $read($query->int('after', 0) ?? 0, $limit + 1);
        $actors = $this->actors->findMany(array_map(static fn (Event $e): Uuid => $e->actorId(), $events));

        return new ApiResponse(View::page(
            $events,
            $limit,
            static fn (Event $e): array => View::event($e, $actors[$e->actorId()->value]),
            static fn (Event $e): int => $e->number(),
        ));
    }
}
