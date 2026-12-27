<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Journal\ReadJournal;
use App\Domain\Actor\Actor;
use App\Domain\Actor\ActorRepository;
use App\Domain\Journal\Event;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Workspace\WorkspaceEvent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** The journal can only be read. There is no route to change it. */
#[Route('/api/v1')]
final readonly class JournalController
{
    private const array ABOUT = ['task', 'comment', 'attachment', 'approval', 'decision', 'member', 'role', 'rule', 'status', 'field', 'project'];

    public function __construct(private ReadJournal $journal, private ActorRepository $actors)
    {
    }

    /** Remember the last number and ask for what came after it. */
    #[Route('/projects/{project}/events', methods: ['GET'], options: [IndexController::SUMMARY => 'The journal of a project: who did what, when, by which permission and why. Continue with after=<last number>. about=member,role,rule shows only who got which power; order=newest starts from the end.'])]
    public function ofProject(Uuid $project, Request $request, Actor $actor): ApiResponse
    {
        $query = Query::of($request, ['limit', 'after', 'order', 'about']);
        $about = null === $query->string('about') ? [] : explode(',', $query->string('about'));
        if ([] !== array_diff($about, self::ABOUT)) {
            throw new DomainError('invalid_parameter', 'The parameter "about" must be one or more of: '.implode(',', self::ABOUT).'.');
        }

        return $this->page($query, View::event(...), fn (int $limit): array => $this->journal->ofProject($actor->id(), $project, $query->int('after', 0), $limit, self::newestFirst($query), $about));
    }

    #[Route('/workspaces/{workspace}/events', methods: ['GET'], options: [IndexController::SUMMARY => 'The journal of a workspace, for its managers: who let whom in, made whom a manager, suspended or removed whom. after and order work as in a project.'])]
    public function ofWorkspace(Uuid $workspace, Request $request, Actor $actor): ApiResponse
    {
        $query = Query::of($request, ['limit', 'after', 'order']);

        return $this->page($query, View::workspaceEvent(...), fn (int $limit): array => $this->journal->ofWorkspace($actor->id(), $workspace, $query->int('after', 0), $limit, self::newestFirst($query)));
    }

    #[Route('/tasks/{task}/events', methods: ['GET'], options: [IndexController::SUMMARY => 'The journal of one task: everything that has happened to it.'])]
    public function ofTask(Uuid $task, Request $request, Actor $actor): ApiResponse
    {
        $query = Query::of($request, ['limit', 'after']);

        return $this->page($query, View::event(...), fn (int $limit): array => $this->journal->ofTask($actor->id(), $task, $query->int('after', 0) ?? 0, $limit));
    }

    /**
     * @template T of Event|WorkspaceEvent
     *
     * @param callable(T, Actor): array<string, mixed> $view
     * @param callable(int): list<T>                   $read
     */
    private function page(Query $query, callable $view, callable $read): ApiResponse
    {
        $limit = $query->limit();
        $events = $read($limit + 1);
        $actors = $this->actors->findMany(array_merge(...array_map(static fn (Event|WorkspaceEvent $e): array => [$e->actorId(), $e->subjectId()], $events)));

        return new ApiResponse(View::page(
            $events,
            $limit,
            static fn (Event|WorkspaceEvent $e): array => $view($e, $actors[$e->actorId()->value]) + View::eventMember($e->action()->value, $actors[$e->subjectId()->value] ?? null),
            static fn (Event|WorkspaceEvent $e): int => $e->number(),
        ));
    }

    private static function newestFirst(Query $query): bool
    {
        return match ($query->string('order')) {
            null, 'oldest' => false,
            'newest' => true,
            default => throw new DomainError('invalid_parameter', 'The parameter "order" must be "oldest" or "newest".'),
        };
    }
}
