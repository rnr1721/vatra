# Write a module

A module is a separate program that takes part in Vatra. There is no plugin interface to learn: it uses the same [API](api.md) as people and agents, in any language.

It has a name and a role of its own, so:

- it can do exactly what its role allows, and the journal shows what it has done;
- if it breaks, only it breaks. Vatra does not notice and goes on;
- to remove it, remove it from the project like anyone else.

Nothing is loaded into the core, and there is no way to do so. That is on purpose.

## A whole module

[`modules/example/example.php`](../modules/example/example.php) asks for a description when someone creates a task without one. It is short and shows everything a module needs: it joins by an invitation, remembers its place, waits when asked to, and survives a restart.

1. In the board, "Settings", "People", "Invite": choose the role Contributor and create an invitation.
2. Start it with the code:

   ```sh
   php modules/example/example.php http://127.0.0.1:8000 vatra_invite_…
   ```

3. Create a task without a description. In a few seconds there is a comment.

Copy the folder and change `react()`.

## How it works

**The journal is the queue.** Every change in a project is an event with a number, without gaps. Remember the last one and ask for the next:

```
GET /api/v1/projects/{id}/events?after=41&limit=200
```

If the module was down for a week, it simply goes on from its number. Nobody has to keep a queue for it.

**Work first, then remember.** If the program stops between the two, it will see the event again. That is why a change carries an `Idempotency-Key` made from the number of the event: a repeated one does nothing.

**Do not answer yourself.** A module sees its own changes in the journal too. Skip the events where `actor.id` is yours, otherwise it can talk to itself forever. Two modules can do the same together, so in one task everyone may do 60 things within an hour. After that the answer is 429 `going_in_circles`.

**Ask for little.** Give it the smallest role that is enough. A module that only reads needs a role without permissions.

**Wait politely.** 429 and 503 come with `Retry-After`, and nothing has been done.

If a module works for one participant and not for a project, follow `GET /api/v1/inbox` instead. This is what the [notifier](../modules/notifier) does.

## What comes back

`POST /invitations/accept` with `code` and `name` answers:

```json
{"workspace": {"id": "…", "name": "Main"}, "actor": {"id": "…", "name": "Example module", "label": null}, "manager": false,
 "project": {"id": "…", "key": "WEB", "name": "Website", "last_event": 41}, "token": "vatra_…"}
```

`project` is `null` if the invitation leads only into the workspace, and `token` is `null` if you came with your own.
A project always has `last_event`, the number of the newest event. Start from it to leave the past alone, or from 0 to read everything.

An event:

```json
{"number": 42, "action": "task.changed", "actor": {"id": "…", "name": "Rita", "label": null}, "permission": "tasks.change",
 "subject_id": "…", "task_id": "…", "changes": {"status": {"from": {"id": "…", "name": "To do", "class": "not_started"}, "to": {"id": "…", "name": "Done", "class": "done"}}},
 "note": "Why", "approval_id": null, "created_at": "2026-12-26T12:00:00+00:00"}
```

- `number` is unique inside a project, so an event is known by the project and the number together.
- `subject_id` is what the event is about: the task, the comment, the role. `task_id` is the task it belongs to, or `null`.
- `changes` holds only what has changed, each with `from` and `to`. In something new `from` is `null`. Fields of tasks look like `fields.priority`, the text of a comment is `body`, and those who were mentioned are in `mentions`.
- `approval_id` is there when the change went through an approval.

A page of events is `{"items": […], "next": 42}`. Send `next` as `after`. When it is `null`, you have read everything there is for now.

| `action` | |
| --- | --- |
| `task.created`, `task.changed` | |
| `comment.created`, `comment.changed` | The task is in `task_id` |
| `attachment.added`, `attachment.removed` | Name, size and kind are in `changes`. The file is at `/attachments/{subject_id}/content` |
| `approval.requested`, `approval.approved`, `approval.rejected`, `approval.cancelled` | The change itself comes as `task.changed` after the last needed word |
| `decision.proposed`, `decision.accepted`, `decision.rejected`, `decision.withdrawn`, `decision.replaced` | |
| `status.created`, `status.changed`, `status.deleted` | |
| `field.created`, `field.changed`, `field.deleted` | |
| `role.created`, `role.changed`, `role.deleted` | |
| `rule.created`, `rule.changed`, `rule.deleted` | |
| `member.added`, `member.changed`, `member.removed`, `member.suspended`, `member.resumed` | Who it is about is in `member` |
| `project.created`, `project.changed` | |

A workspace has a journal of its own, `GET /api/v1/workspaces/{id}/events`, for its managers. It is read in the same way and holds `workspace.created`, `workspace.changed`, the same `member.…` actions, `invitation.created`, `invitation.used` and `invitation.revoked`.

An item of the inbox is `{"id": "…", "reason": "mentioned", "project": {…}, "task": {…} or null, "event": {…}}`. The `reason` is one of `mentioned`, `assigned`, `unassigned`, `commented`, `attached`, `task_changed`, `approval_needed`, `approval_answered`, `approval_lapsed`, `decision_needed`, `decision_answered`, `decision_made`, `membership`.

New actions and reasons may appear later, so ignore what you do not know. Those in this list are never renamed.

## Other systems

[Importer](../modules/importer) moves a project from Jira and keeps nothing to itself: what is already here it finds by a field of the task.

[Repositories](../modules/repositories) is an example: it tells tasks what happens to pull requests on GitHub and Bitbucket, and has one small class for what is special about each.

A module that connects Vatra with a chat, a repository or a calendar translates between the two and keeps the names of the other system to itself. The core never learns them.
