<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Decision\DecisionDetails;
use App\Application\Inbox\InboxItem;
use App\Application\Rule\ApprovalDetails;
use App\Application\Task\TaskContext;
use App\Application\Task\TaskDetails;
use App\Application\Workspace\InvitationDetails;
use App\Domain\Access\Credential;
use App\Domain\Actor\Actor;
use App\Domain\Journal\Event;
use App\Domain\Project\Membership;
use App\Domain\Project\Project;
use App\Domain\Project\ProjectAccess;
use App\Domain\Project\Role;
use App\Domain\Rule\Rule;
use App\Domain\Task\Attachment;
use App\Domain\Task\Comment;
use App\Domain\Task\Field;
use App\Domain\Task\FieldType;
use App\Domain\Task\Status;
use App\Domain\Workspace\Invitation;
use App\Domain\Workspace\Workspace;
use App\Domain\Workspace\WorkspaceEvent;
use App\Domain\Workspace\WorkspaceMember;

/** How the core looks from the outside. One place, so the same thing is always described the same way. */
final class View
{
    public const string API = '/api/v1';

    /** @return array<string, mixed> */
    public static function actor(Actor $actor): array
    {
        return [
            'id' => $actor->id()->value,
            'name' => $actor->name(),
            'label' => $actor->label(),
            'created_at' => self::time($actor->createdAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function workspace(Workspace $workspace): array
    {
        return [
            'id' => $workspace->id()->value,
            'name' => $workspace->name(),
            'created_at' => self::time($workspace->createdAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function invitation(Invitation $invitation): array
    {
        return [
            'id' => $invitation->id()->value,
            'manager' => $invitation->manager(),
            'note' => $invitation->note(),
            'project_id' => $invitation->projectId()?->value,
            'role_ids' => array_map(strval(...), $invitation->roleIds()),
            'invited_by' => $invitation->invitedBy()->value,
            'created_at' => self::time($invitation->createdAt()),
            'expires_at' => self::time($invitation->expiresAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function token(Credential $credential, bool $isCurrent): array
    {
        return [
            'id' => $credential->id()->value,
            'title' => $credential->title(),
            'current' => $isCurrent,
            'expires_at' => null === $credential->expiresAt() ? null : self::time($credential->expiresAt()),
            'last_used_at' => null === $credential->lastUsedAt() ? null : self::time($credential->lastUsedAt()),
            'created_at' => self::time($credential->createdAt()),
        ];
    }

    /** @return array<string, mixed> what someone sees before they come in, so without ids and people */
    public static function invited(InvitationDetails $found): array
    {
        return [
            'invited_by' => ['name' => $found->invitedBy->name(), 'label' => $found->invitedBy->label()],
            'workspace' => ['name' => $found->workspace->name()],
            'project' => null === $found->project ? null : ['key' => $found->project->key(), 'name' => $found->project->name(), 'description' => $found->project->description()],
            'roles' => $found->roles,
            'manager' => $found->invitation->manager(),
            'expires_at' => self::time($found->invitation->expiresAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function workspaceMember(WorkspaceMember $member, Actor $actor): array
    {
        return [
            'actor' => self::shortActor($actor),
            'manager' => $member->isManager(),
            'suspended_at' => null === $member->suspendedAt() ? null : self::time($member->suspendedAt()),
            'joined_at' => self::time($member->createdAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function project(Project $project): array
    {
        return [
            'id' => $project->id()->value,
            'workspace_id' => $project->workspaceId()->value,
            'key' => $project->key(),
            'name' => $project->name(),
            'description' => $project->description(),
            'responsible' => $project->responsible(),
            'last_event' => $project->lastEventNumber(),
            'created_at' => self::time($project->createdAt()),
            'links' => self::links('/projects/'.$project->id(), ['tasks', 'events', 'statuses', 'fields', 'rules', 'members', 'roles']) + ['decisions' => self::API.'/decisions?project='.$project->id()],
        ];
    }

    /** @return array<string, mixed> */
    public static function projectAccess(ProjectAccess $access): array
    {
        return [...self::project($access->project), 'my_permissions' => $access->permissions->values];
    }

    /** @return array<string, mixed> */
    public static function role(Role $role): array
    {
        return [
            'id' => $role->id()->value,
            'name' => $role->name(),
            'permissions' => $role->permissions()->values,
        ];
    }

    /** @return array<string, mixed> */
    public static function projectMember(Membership $member, Actor $actor): array
    {
        return [
            'actor' => self::shortActor($actor),
            'role_ids' => array_map(strval(...), $member->roleIds()),
            'suspended' => $member->isSuspended(),
            'joined_at' => self::time($member->createdAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function status(Status $status): array
    {
        return [
            'id' => $status->id()->value,
            'name' => $status->name(),
            'class' => $status->class()->value,
            'position' => $status->position(),
        ];
    }

    /** @return array<string, mixed> */
    public static function field(Field $field): array
    {
        return [
            'id' => $field->id()->value,
            'key' => $field->key(),
            'name' => $field->name(),
            'type' => $field->type()->value,
            'description' => $field->description(),
            'options' => FieldType::Choice === $field->type() ? $field->options() : null,
            'position' => $field->position(),
        ];
    }

    /** @return array<string, mixed> */
    public static function task(TaskDetails $details): array
    {
        $task = $details->task;

        return [
            'id' => $task->id()->value,
            'key' => $details->projectKey.'-'.$task->number(),
            'project_id' => $task->projectId()->value,
            'number' => $task->number(),
            'title' => $task->title(),
            'description' => $task->description(),
            'status' => ['id' => $details->status->id()->value, 'name' => $details->status->name(), 'class' => $details->status->class()->value],
            'assignee' => null === $details->assignee ? null : self::shortActor($details->assignee),
            'parent_id' => $task->parentId()?->value,
            'fields' => (object) $details->fields,
            'version' => $task->version(),
            'created_by' => self::shortActor($details->createdBy),
            'created_at' => self::time($task->createdAt()),
            'updated_at' => self::time($task->updatedAt()),
            'links' => self::links('/tasks/'.$task->id(), ['context', 'comments', 'attachments', 'events']) + [
                'decisions' => self::API.'/decisions?task='.$task->id(),
                'approvals' => self::API.'/approvals?task='.$task->id(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function inboxItem(InboxItem $item): array
    {
        return [
            'id' => $item->notice->id()->value,
            'reason' => $item->notice->reason()->value,
            'project' => ['id' => $item->notice->projectId()->value, 'key' => $item->projectKey],
            'task' => $item->task,
            'event' => self::event($item->event, $item->actor),
        ];
    }

    /** @return array<string, mixed> */
    public static function rule(Rule $rule): array
    {
        return [
            'id' => $rule->id()->value,
            'name' => $rule->name(),
            'effect' => $rule->effect()->value,
            'approver_role_id' => $rule->approverRoleId()?->value,
            'own_approval' => $rule->ownApproval(),
            'by_role_ids' => array_map(strval(...), $rule->byRoleIds()),
            'becomes' => (object) $rule->becomes(),
            'changed' => $rule->changed(),
            'created_at' => self::time($rule->createdAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function approval(ApprovalDetails $details): array
    {
        $approval = $details->approval;
        $task = $approval->taskId()->value;

        return [
            'id' => $approval->id()->value,
            'state' => $details->state->value,
            'project_id' => $approval->projectId()->value,
            'task' => ['id' => $task, 'key' => $details->taskKey, 'title' => $details->taskTitle],
            'task_version' => $approval->taskVersion(),
            'requested_by' => self::shortActor($details->actors[$approval->requestedBy()->value]),
            'changes' => (object) $approval->changes(),
            'note' => $approval->note(),
            'waits_for' => $details->waitsFor,
            'answers' => array_map(static fn (array $a): array => [
                'rule_id' => $a['rule_id'],
                'rule' => $a['rule'],
                'actor' => self::shortActor($details->actors[$a['actor_id']]),
                'approved' => $a['approved'],
                'note' => $a['note'],
                'at' => $a['at'],
            ], $approval->answers()),
            'created_at' => self::time($approval->createdAt()),
            'closed_at' => null === $approval->closedAt() ? null : self::time($approval->closedAt()),
            'links' => self::links('/approvals/'.$approval->id(), ['approve', 'reject', 'cancel']) + ['task' => self::API.'/tasks/'.$task],
        ];
    }

    /** @return array<string, mixed> */
    public static function decision(DecisionDetails $details): array
    {
        $decision = $details->decision;

        return [
            'id' => $decision->id()->value,
            'key' => $details->projectKey.'-D'.$decision->number(),
            'project_id' => $decision->projectId()->value,
            'task' => $details->task,
            'state' => $decision->state()->value,
            'what' => $decision->what(),
            'why' => $decision->why(),
            'source_comment_ids' => array_map(strval(...), $decision->sources()),
            'replaces_id' => $decision->replaces()?->value,
            'replaced_by_id' => $decision->replacedBy()?->value,
            'proposed_by' => self::shortActor($details->proposedBy),
            'created_at' => self::time($decision->createdAt()),
            'answered_by' => null === $details->answeredBy ? null : self::shortActor($details->answeredBy),
            'answered_at' => null === $decision->answeredAt() ? null : self::time($decision->answeredAt()),
            'answer_note' => $decision->answerNote(),
        ];
    }

    /** @return array<string, mixed> */
    public static function context(TaskContext $context): array
    {
        $task = $context->task->task->id()->value;
        $project = $context->project->id()->value;
        $rest = [
            'subtasks' => '/projects/'.$project.'/tasks?parent='.$task,
            'decisions' => '/decisions?project='.$project.'&state=accepted',
            'proposed_decisions' => '/decisions?project='.$project.'&state=proposed',
            'waiting_approvals' => '/approvals?task='.$task.'&state=pending',
            'comments' => '/tasks/'.$task.'/comments',
            'events' => '/tasks/'.$task.'/events',
        ];

        return [
            'task' => self::task($context->task),
            'project' => self::project($context->project),
            'my_permissions' => $context->permissions->values,
            'above' => array_map(self::task(...), $context->above),
            'subtasks' => array_map(self::shortTask(...), $context->subtasks),
            'decisions' => array_map(self::decision(...), $context->decisions),
            'proposed_decisions' => array_map(self::decision(...), $context->proposed),
            'waiting_approvals' => array_map(self::approval(...), $context->approvals),
            'attachments' => array_map(static fn (Attachment $a): array => self::attachment($a, $context->actors[$a->addedBy()->value]), $context->attachments),
            'comments' => array_map(static fn (Comment $c): array => self::comment($c, $context->actors[$c->authorId()->value]), $context->comments),
            'events' => array_map(static fn (Event $e): array => self::event($e, $context->actors[$e->actorId()->value]), $context->events),
            'statuses' => array_map(self::status(...), $context->statuses),
            'fields' => array_map(self::field(...), $context->fields),
            'rules' => array_map(self::rule(...), $context->rules),
            // Lists that are too long to be here whole, and where to read the rest.
            'incomplete' => (object) array_map(static fn (string $path): string => self::API.$path, array_intersect_key($rest, array_flip($context->cut))),
        ];
    }

    /** @return array<string, mixed> */
    private static function shortTask(TaskDetails $details): array
    {
        return array_intersect_key(self::task($details), array_flip(['id', 'key', 'title', 'status', 'assignee']));
    }

    /** @return array<string, mixed> */
    public static function comment(Comment $comment, Actor $author): array
    {
        return [
            'id' => $comment->id()->value,
            'task_id' => $comment->taskId()->value,
            'author' => self::shortActor($author),
            'body' => $comment->body(),
            'created_at' => self::time($comment->createdAt()),
            'edited_at' => null === $comment->editedAt() ? null : self::time($comment->editedAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function attachment(Attachment $attachment, Actor $addedBy): array
    {
        return [
            'id' => $attachment->id()->value,
            'task_id' => $attachment->taskId()->value,
            'name' => $attachment->name(),
            'media_type' => $attachment->mediaType(),
            'size' => $attachment->size(),
            'sha256' => $attachment->sha256(),
            'added_by' => self::shortActor($addedBy),
            'created_at' => self::time($attachment->createdAt()),
            'links' => self::links('/attachments/'.$attachment->id(), ['content']),
        ];
    }

    /** @return array<string, mixed> */
    public static function event(Event $event, Actor $actor): array
    {
        return [
            'number' => $event->number(),
            'action' => $event->action()->value,
            'actor' => self::shortActor($actor),
            'permission' => $event->permission(),
            'subject_id' => $event->subjectId()->value,
            'task_id' => $event->taskId()?->value,
            'changes' => (object) $event->changes(),
            'note' => $event->note(),
            'approval_id' => $event->approvalId()?->value,
            'created_at' => self::time($event->createdAt()),
        ];
    }

    /** @return array<string, mixed> */
    public static function workspaceEvent(WorkspaceEvent $event, Actor $actor): array
    {
        return [
            'number' => $event->number(),
            'action' => $event->action()->value,
            'actor' => self::shortActor($actor),
            'subject_id' => $event->subjectId()->value,
            'changes' => (object) $event->changes(),
            'note' => $event->note(),
            'created_at' => self::time($event->createdAt()),
        ];
    }

    /** @return array{member?: array<string, mixed>} about whom an event is, if it is about a member: they may be gone from every list by now */
    public static function eventMember(string $action, ?Actor $subject): array
    {
        return str_starts_with($action, 'member.') && null !== $subject ? ['member' => self::shortActor($subject)] : [];
    }

    /**
     * What else there is about this object, so that nobody has to guess the path.
     *
     * @param list<string> $names
     *
     * @return array<string, string>
     */
    private static function links(string $path, array $names): array
    {
        return array_combine($names, array_map(static fn (string $name): string => self::API.$path.'/'.$name, $names));
    }

    /**
     * One page of a long list. To get the next one, send "next" back as "after". Null means the end.
     *
     * @template T
     *
     * @param list<T>                         $found one more than the limit, if there is more
     * @param callable(T): array<string, mixed> $view
     * @param callable(T): (string|int)         $cursor
     *
     * @return array{items: list<array<string, mixed>>, next: string|int|null}
     */
    public static function page(array $found, int $limit, callable $view, callable $cursor): array
    {
        $page = \array_slice($found, 0, $limit);

        return ['items' => array_map($view, $page), 'next' => \count($found) > $limit ? $cursor($page[$limit - 1]) : null];
    }

    /**
     * Lists are wrapped in an object, so paging can be added later without breaking clients.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return array{items: list<array<string, mixed>>}
     */
    public static function items(array $items): array
    {
        return ['items' => $items];
    }

    /** @return array<string, mixed> */
    private static function shortActor(Actor $actor): array
    {
        return ['id' => $actor->id()->value, 'name' => $actor->name(), 'label' => $actor->label()];
    }

    private static function time(\DateTimeImmutable $time): string
    {
        return $time->format(\DATE_ATOM);
    }
}
