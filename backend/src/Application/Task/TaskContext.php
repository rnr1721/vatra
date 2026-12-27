<?php

declare(strict_types=1);

namespace App\Application\Task;

use App\Application\Decision\DecisionDetails;
use App\Application\Rule\ApprovalDetails;
use App\Domain\Actor\Actor;
use App\Domain\Journal\Event;
use App\Domain\Project\PermissionSet;
use App\Domain\Project\Project;
use App\Domain\Rule\Rule;
use App\Domain\Task\Attachment;
use App\Domain\Task\Comment;
use App\Domain\Task\Field;
use App\Domain\Task\Status;

/** Everything needed to continue a task by someone who sees it for the first time. */
final readonly class TaskContext
{
    /**
     * @param list<TaskDetails>     $above     from the nearest parent to the top
     * @param list<TaskDetails>     $subtasks
     * @param list<DecisionDetails> $decisions in force: about the task, then about what is above it, then about the project
     * @param list<DecisionDetails> $proposed  the same for decisions nobody has answered yet
     * @param list<ApprovalDetails> $approvals that wait now
     * @param list<Attachment>      $attachments
     * @param list<Comment>         $comments  the last ones, oldest first
     * @param list<Event>           $events    the last ones, oldest first, without comments
     * @param list<Status>          $statuses
     * @param list<Field>           $fields
     * @param list<Rule>            $rules
     * @param array<string, Actor>  $actors    authors of files, comments and events
     * @param list<string>          $cut       which lists are not complete
     */
    public function __construct(
        public TaskDetails $task,
        public Project $project,
        public PermissionSet $permissions,
        public array $above,
        public array $subtasks,
        public array $decisions,
        public array $proposed,
        public array $approvals,
        public array $attachments,
        public array $comments,
        public array $events,
        public array $statuses,
        public array $fields,
        public array $rules,
        public array $actors,
        public array $cut,
    ) {
    }
}
