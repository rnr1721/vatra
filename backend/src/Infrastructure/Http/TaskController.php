<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Rule\ApprovalDetails;
use App\Application\Task\ReadContext;
use App\Application\Task\TaskDetails;
use App\Application\Task\Tasks;
use App\Domain\Actor\Actor;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Text;
use App\Domain\Shared\Uuid;
use App\Domain\Task\StatusClass;
use App\Domain\Task\TaskFilter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1')]
final readonly class TaskController
{
    private const array FILTERS = ['search', 'number', 'status', 'status_class', 'assignee', 'parent', Query::FIELDS, 'order', 'limit', 'after'];

    public function __construct(private Tasks $tasks, private ReadContext $readContext)
    {
    }

    /** Tasks of all my projects. With assignee=me this answers "what am I working on". */
    #[Route('/tasks', methods: ['GET'], options: [IndexController::SUMMARY => 'Tasks of all my projects. Filters: assignee (id, me, none), status, status_class, parent (id, none), number, search (words in the title, description and comments, or a key like WEB-12), fields[key]=value, fields[key][from], fields[key][to], fields[key][set]=false. order: oldest, newest. Pages: limit, after.'])]
    public function mine(Request $request, Actor $actor): ApiResponse
    {
        return $this->matching($request, $actor, null);
    }

    #[Route('/projects/{project}/tasks', methods: ['GET'], options: [IndexController::SUMMARY => 'Tasks of one project, with the same filters.'])]
    public function list(Uuid $project, Request $request, Actor $actor): ApiResponse
    {
        return $this->matching($request, $actor, $project);
    }

    #[Route('/projects/{project}/tasks', methods: ['POST'], options: [IndexController::SUMMARY => 'Create a task. Whoever may manage the project can give it a number greater than all before, to keep the keys of a project that moves in.'])]
    public function create(Uuid $project, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['title', 'description', 'status_id', 'assignee_id', 'parent_id', 'fields', 'number']);

        return new ApiResponse(View::task($this->tasks->create(
            $actor->id(),
            $project,
            $input->string('title'),
            $input->optionalString('description'),
            $input->optionalUuid('status_id'),
            $input->optionalUuid('assignee_id'),
            $input->optionalUuid('parent_id'),
            $input->object('fields'),
            $input->optionalInt('number'),
        )), 201);
    }

    #[Route('/tasks/{task}', methods: ['GET'], options: [IndexController::SUMMARY => 'One task.'])]
    public function get(Uuid $task, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::task($this->tasks->get($actor->id(), $task)));
    }

    #[Route('/tasks/{task}/context', methods: ['GET'], options: [IndexController::SUMMARY => 'Everything needed to continue a task: the task, what is above and under it, decisions in force and proposed ones, waiting approvals, last comments and events, what I may do and which values are allowed.'])]
    public function context(Uuid $task, Actor $actor): ApiResponse
    {
        return new ApiResponse(View::context(($this->readContext)($actor->id(), $task)));
    }

    /** Fields that are not sent stay as they are. The version is the one the caller has read. */
    #[Route('/tasks/{task}', methods: ['PATCH'], options: [IndexController::SUMMARY => 'Change a task. Send the version you have read, and a note to say why. The answer 202 means that a rule wants approval first: the task has not changed yet.'])]
    public function change(Uuid $task, Request $request, Actor $actor): ApiResponse
    {
        $input = Input::of($request, ['version', 'title', 'description', 'status_id', 'assignee_id', 'parent_id', 'fields', 'note']);
        $change = $input->has('fields') ? ['fields' => $input->object('fields')] : [];
        if ($input->has('title')) {
            $change['title'] = $input->string('title');
        }
        if ($input->has('description')) {
            $change['description'] = $input->optionalString('description');
        }
        if ($input->has('status_id')) {
            $change['status'] = $input->string('status_id');
        }
        if ($input->has('assignee_id')) {
            $change['assignee'] = $input->optionalString('assignee_id');
        }
        if ($input->has('parent_id')) {
            $change['parent'] = $input->optionalString('parent_id');
        }

        $result = $this->tasks->change(
            $actor->id(),
            $task,
            $input->int('version'),
            $change,
            $input->optionalString('note'),
        );

        // 202: understood, but not done yet. The answer says whose word is needed.
        return $result instanceof ApprovalDetails ? new ApiResponse(View::approval($result), 202) : new ApiResponse(View::task($result));
    }

    private function matching(Request $request, Actor $actor, ?Uuid $project): ApiResponse
    {
        $query = Query::of($request, self::FILTERS);
        $assignee = $query->string('assignee');
        $limit = $query->limit();
        $tasks = $this->tasks->matching(new TaskFilter(
            visibleTo: $actor->id(),
            limit: $limit + 1,
            project: $project,
            number: $query->int('number', 1),
            status: $query->uuid('status'),
            statusClass: $query->enum('status_class', StatusClass::class),
            assignee: match ($assignee) {
                null, 'none' => null,
                'me' => $actor->id(),
                default => $this->id('assignee', $assignee, 'an id, "me" or "none"'),
            },
            withoutAssignee: 'none' === $assignee,
            parent: \in_array($query->string('parent'), [null, 'none'], true) ? null : $this->id('parent', $query->string('parent'), 'an id or "none"'),
            withoutParent: 'none' === $query->string('parent'),
            newestFirst: match ($query->string('order')) {
                null, 'oldest' => false,
                'newest' => true,
                default => throw new DomainError('invalid_parameter', 'The parameter "order" must be "oldest" or "newest".'),
            },
            words: self::words($query->string('search')),
            after: $query->uuid('after'),
        ), $query->fields());

        return new ApiResponse(View::page($tasks, $limit, View::task(...), static fn (TaskDetails $d): string => $d->task->id()->value));
    }

    private function id(string $parameter, string $value, string $expected): Uuid
    {
        try {
            return Uuid::fromString($value);
        } catch (DomainError) {
            throw new DomainError('invalid_parameter', \sprintf('The parameter "%s" must be %s.', $parameter, $expected));
        }
    }

    /** @return list<string> */
    private static function words(?string $search): array
    {
        if (null === $search) {
            return [];
        }
        $words = array_values(array_unique(array_filter(explode(' ', Text::fold($search)), static fn (string $w): bool => '' !== $w)));
        if ([] === $words || \count($words) > 10 || mb_strlen($search) > 200) {
            throw new DomainError('invalid_parameter', 'The parameter "search" must have 1 to 10 words and at most 200 characters.');
        }

        return $words;
    }
}
