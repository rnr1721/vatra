<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Application\Decision\Decisions;
use App\Application\Rule\Approvals;
use App\Domain\Actor\ActorRepository;
use App\Domain\Decision\DecisionState;
use App\Domain\Journal\Event;
use App\Domain\Journal\EventRepository;
use App\Domain\Project\ProjectRepository;
use App\Domain\Rule\ApprovalFilter;
use App\Domain\Rule\ApprovalState;
use App\Domain\Rule\RuleRepository;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use App\Domain\Task\Attachment;
use App\Domain\Task\AttachmentRepository;
use App\Domain\Task\Comment;
use App\Domain\Task\TaskFilter;
use App\Domain\Task\TaskRepository;

final readonly class ReadContext
{
    /** Enough to continue almost any task, and never so much that it does not fit in a head. */
    private const int LAST = 50;
    private const int SUBTASKS = 200;

    public function __construct(
        private Tasks $tasks,
        private Decisions $decisions,
        private Approvals $approvals,
        private VisibleTask $visibleTask,
        private TaskRepository $repository,
        private ProjectRepository $projects,
        private AttachmentRepository $attachments,
        private RuleRepository $rules,
        private EventRepository $events,
        private ActorRepository $actors,
    ) {
    }

    public function __invoke(Uuid $by, Uuid $id): TaskContext
    {
        $team = $this->visibleTask->team($by, $id);
        $task = $this->tasks->get($by, $id);
        $project = $team->projectId();

        $aboveIds = [];
        for ($next = $task->task->parentId(); null !== $next; $next = $this->repository->parentOf($next)) {
            $aboveIds[] = $next;
        }
        $cut = [];
        // One more than needed tells whether there is something left.
        $last = static function (string $name, array $mostImportantFirst, int $limit) use (&$cut): array {
            if (\count($mostImportantFirst) > $limit) {
                $cut[] = $name;
            }

            return \array_slice($mostImportantFirst, 0, $limit);
        };
        $subtasks = $last('subtasks', $this->tasks->matching(new TaskFilter($by, self::SUBTASKS + 1, $project, parent: $id)), self::SUBTASKS);
        // Two lists, so that neither many proposals nor many decisions push the others out.
        $about = fn (DecisionState $state): array => $this->decisions->about($id, $aboveIds, $project, $state, self::LAST + 1);
        $decisions = $last('decisions', $about(DecisionState::Accepted), self::LAST);
        $proposed = $last('proposed_decisions', $about(DecisionState::Proposed), self::LAST);
        $approvals = $last('waiting_approvals', $this->approvals->matching(new ApprovalFilter($by, task: $id, state: ApprovalState::Pending), self::LAST + 1, null, false), self::LAST);
        $files = $this->attachments->ofTask($id);
        $comments = array_reverse($last('comments', $this->repository->lastComments($id, self::LAST + 1), self::LAST));
        $events = array_reverse($last('events', $this->events->lastOfTask($id, self::LAST + 1), self::LAST));

        return new TaskContext(
            $task,
            $this->projects->find($project) ?? throw DomainError::notFound('Task'),
            $team->permissionsOf($by),
            array_map(fn (Uuid $above): TaskDetails => $this->tasks->get($by, $above), $aboveIds),
            $subtasks,
            $decisions,
            $proposed,
            $approvals,
            $files,
            $comments,
            $events,
            $this->repository->workflow($project)->statuses(),
            $this->repository->fieldSet($project)->fields(),
            $this->rules->ofProject($project)->rules(),
            $this->actors->findMany([
                ...array_map(static fn (Attachment $a): Uuid => $a->addedBy(), $files),
                ...array_map(static fn (Comment $c): Uuid => $c->authorId(), $comments),
                ...array_map(static fn (Event $e): Uuid => $e->actorId(), $events),
            ]),
            $cut,
        );
    }
}
