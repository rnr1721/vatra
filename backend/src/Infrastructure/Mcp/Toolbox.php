<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

/**
 * What a language model gets. A short list for everyday work, because every tool takes a place in its attention,
 * and api_request for everything else, so nothing the API can do is out of reach.
 */
final class Toolbox
{
    public const string INSTRUCTIONS = <<<'TEXT'
        Vatra is a project tracker where people and programs take part on equal terms. You act as the participant whose token you use.
        Start with check_inbox: it shows what is new and concerns you. Then list_tasks with assignee "me", or list_projects. Before working on a task call get_task: it returns everything needed to continue it.
        To change a task send the version you have read. If the answer says that approval is needed, the change has not happened yet.
        Write down what you do: a comment for the discussion, a note in update_task for the reason, propose_decision for an agreement.
        A value that is not set is null, and null is not zero.
        TEXT;

    private const array LIMIT = ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => '50 if not given.'];
    private const array FIELDS = ['type' => 'object', 'description' => 'Values by field key, for example {"priority": "High", "estimate": 3}. null removes a value. What a project has: get_project_settings with "fields".'];

    /** @var array<string, Tool> */
    private array $tools = [];

    public function __construct()
    {
        $id = static fn (string $what): array => ['type' => 'string', 'format' => 'uuid', 'description' => $what];
        $project = static fn (string $what): array => ['type' => 'string', 'description' => $what.' Id or key: WEB.'];
        $task = static fn (string $what): array => ['type' => 'string', 'description' => $what.' Id or key: WEB-12.'];
        $text = static fn (string $what): array => ['type' => 'string', 'description' => $what];
        $choice = static fn (string $what, string ...$options): array => ['type' => 'string', 'enum' => $options, 'description' => $what];
        $after = $text('To get the next page, send "next" from the previous answer.');
        $statusClass = $choice('What the status means.', 'not_started', 'in_progress', 'done');

        $this->add(new Tool('who_am_i', 'Which participant you are.', 'GET', '/api/v1/me'));
        $this->add(new Tool('check_inbox', 'What is new and concerns you: you were assigned or mentioned, your word is needed, your request is answered. Things stay here until you mark them as read.', 'GET', '/api/v1/inbox', [
            'project' => $project('Only one project.'),
            'limit' => self::LIMIT,
            'after' => $after,
        ]));
        $this->add(new Tool('mark_as_read', 'Remove from the inbox what you have dealt with. Do it after the work, not before: if you are interrupted, it will still be there.', 'POST', '/api/v1/inbox/read', [
            'ids' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uuid'], 'description' => 'Ids from check_inbox.'],
        ], ['ids']));
        $this->add(new Tool('list_projects', 'Projects you take part in and your permissions in each.', 'GET', '/api/v1/projects'));
        $this->add(new Tool('get_project_settings', 'What a project has: statuses and fields for tasks, members to assign, roles, rules that ask for approval.', 'GET', '/api/v1/projects/{project_id}/{what}', [
            'project_id' => $project('The project.'),
            'what' => $choice('Which part.', 'statuses', 'fields', 'members', 'roles', 'rules'),
        ], ['project_id', 'what']));

        $this->add(new Tool('list_tasks', 'Tasks of one project or of all your projects. All filters must hold together.', 'GET', '/api/v1/projects/{project_id}/tasks', [
            'project_id' => $project('Leave it out for all your projects.'),
            'assignee' => $text('Id of a member, "me" or "none".'),
            'status_class' => $statusClass,
            'status' => $id('One exact status.'),
            'parent' => $text('Id or key of the parent task, or "none".'),
            'search' => $text('Words that must all be in the title, the description or the comments. Beginnings of words are enough, capital letters do not matter.'),
            'number' => ['type' => 'integer', 'description' => 'For WEB-12 it is 12, together with the project.'],
            'fields' => ['type' => 'object', 'description' => 'By field key: a value, or {"from", "to"} for numbers and dates, or {"set": false}. For example {"priority": "High", "due_date": {"to": "2026-12-31"}}.'],
            'order' => $choice('Oldest first if not given.', 'oldest', 'newest'),
            'limit' => self::LIMIT,
            'after' => $after,
        ], [], '/api/v1/tasks'));
        $this->add(new Tool('get_task', 'Everything needed to continue a task: the task, goals above it, subtasks, decisions in force and proposed ones, waiting approvals, last comments and events, what you may do and which values are allowed.', 'GET', '/api/v1/tasks/{task_id}/context', [
            'task_id' => $task('The task.'),
        ], ['task_id']));
        $this->add(new Tool('create_task', 'Create a task.', 'POST', '/api/v1/projects/{project_id}/tasks', [
            'project_id' => $project('The project.'),
            'title' => $text('Short and clear.'),
            'description' => $text('What has to be done and how to know that it is done.'),
            'status_id' => $id('The first status of the workflow if not given.'),
            'assignee_id' => $id('A member of the project.'),
            'parent_id' => $task('The task this one is a part of.'),
            'fields' => self::FIELDS,
        ], ['project_id', 'title']));
        $this->add(new Tool('update_task', 'Change a task. Only what you send changes. A rule of the project may ask for approval first: then the task stays as it is until someone approves.', 'PATCH', '/api/v1/tasks/{task_id}', [
            'task_id' => $task('The task.'),
            'version' => ['type' => 'integer', 'description' => 'The version you have read. If someone was faster, you get the current task and nothing changes.'],
            'title' => $text('New title.'),
            'description' => ['type' => ['string', 'null'], 'description' => 'New description.'],
            'status_id' => $id('New status.'),
            'assignee_id' => ['type' => ['string', 'null'], 'description' => 'Id of a member, null frees the task.'],
            'parent_id' => ['type' => ['string', 'null'], 'description' => 'Id or key of the parent task, null makes it independent.'],
            'fields' => self::FIELDS,
            'note' => $text('Why. It stays in the journal forever. When you finish a task, sum up the result here.'),
        ], ['task_id', 'version']));

        $this->add(new Tool('add_comment', 'Write a comment on a task.', 'POST', '/api/v1/tasks/{task_id}/comments', [
            'task_id' => $task('The task.'),
            'body' => $text('The comment.'),
            'mentions' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uuid'], 'description' => 'Ids of members who should notice it for sure.'],
        ], ['task_id', 'body']));
        $this->add(new Tool('list_comments', 'All comments on a task, oldest first. get_task already returns the last 50.', 'GET', '/api/v1/tasks/{task_id}/comments', [
            'task_id' => $task('The task.'),
            'limit' => self::LIMIT,
            'after' => $after,
        ], ['task_id']));
        $this->add(new Tool('read_journal', 'What has happened in a project: who, what, when, by which permission and why. Remember the last number and continue from it.', 'GET', '/api/v1/projects/{project_id}/events', [
            'project_id' => $project('The project.'),
            'after' => ['type' => 'integer', 'description' => 'Only events with a greater number.'],
            'limit' => self::LIMIT,
        ], ['project_id']));

        $this->add(new Tool('list_approvals', 'Changes that wait or waited for approval.', 'GET', '/api/v1/approvals', [
            'waiting_for' => $choice('Only those where your word is needed now.', 'me'),
            'project' => $project('Only one project.'),
            'task' => $task('Only one task.'),
            'requested_by' => $text('Id of a member or "me".'),
            'state' => $choice('Not together with waiting_for.', 'pending', 'approved', 'rejected', 'cancelled', 'outdated'),
            'limit' => self::LIMIT,
            'after' => $after,
        ]));
        $this->add(new Tool('answer_approval', 'Give your word about a change that waits for it, or take back your own request. After the last needed approval the change happens at once.', 'POST', '/api/v1/approvals/{approval_id}/{answer}', [
            'approval_id' => $id('The request.'),
            'answer' => $choice('"cancel" is for your own request.', 'approve', 'reject', 'cancel'),
            'note' => $text('Required for "reject": why.'),
        ], ['approval_id', 'answer']));

        $this->add(new Tool('list_decisions', 'What has been agreed or proposed.', 'GET', '/api/v1/decisions', [
            'waiting_for' => $choice('Only proposed ones where you have the last word.', 'me'),
            'project' => $project('Only one project.'),
            'task' => $text('Id or key of a task, or "none" for decisions about a whole project.'),
            'state' => $choice('Not together with waiting_for.', 'proposed', 'accepted', 'rejected', 'withdrawn', 'replaced'),
            'limit' => self::LIMIT,
            'after' => $after,
        ]));
        $this->add(new Tool('propose_decision', 'Write down an agreement, so that it is not lost in comments. A decision is never edited: to change it, propose a new one that replaces it.', 'POST', '/api/v1/projects/{project_id}/decisions', [
            'project_id' => $project('The project.'),
            'what' => $text('What is decided, in one or two sentences.'),
            'why' => $text('The reason. A month later it matters more than the decision.'),
            'task_id' => $task('Leave it out if the decision is about the whole project.'),
            'source_comment_ids' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uuid'], 'description' => 'Comments it grew from.'],
            'replaces_id' => $id('The decision in force that this one takes the place of.'),
            'accept' => ['type' => 'boolean', 'description' => 'true writes down what is already agreed. Needs the permission decisions.accept.'],
        ], ['project_id', 'what', 'why']));
        $this->add(new Tool('answer_decision', 'Accept or reject a proposed decision, or take back your own.', 'POST', '/api/v1/decisions/{decision_id}/{answer}', [
            'decision_id' => $id('The decision.'),
            'answer' => $choice('"withdraw" is for your own proposal.', 'accept', 'reject', 'withdraw'),
            'note' => $text('Required for "reject": why.'),
        ], ['decision_id', 'answer']));
    }

    /** @return list<array<string, mixed>> always in the same order */
    public function definitions(): array
    {
        return [...array_map(static fn (Tool $t): array => $t->definition(), array_values($this->tools)), ApiRequest::definition()];
    }

    public function find(string $name): ?Tool
    {
        return $this->tools[$name] ?? null;
    }

    private function add(Tool $tool): void
    {
        $this->tools[$tool->name] = $tool;
    }
}
