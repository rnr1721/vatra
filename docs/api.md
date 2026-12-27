# API

All paths start with `/api/v1` and need a token, except `/api/v1` itself and `/health`. `GET /api/v1` lists every path, so an address and a token are enough to begin.

| Method | Path | What it does |
| --- | --- | --- |
| GET | `/health` | Server state, no token needed |
| GET | `/me` | Who I am and how often I may ask |
| GET | `/inbox` | What is new and concerns me |
| POST | `/inbox/read` | Mark as read what I have dealt with |
| GET, POST | `/me/tokens` | My tokens and when each was last used, issue one more, forever or for some days |
| DELETE | `/me/tokens/{id}` | Revoke my token |
| POST | `/invitations/look` | Who invites me and where, before I accept |
| POST | `/invitations/accept` | Join by the code of an invitation, with my token or as someone new |
| GET | `/permissions` | Every permission a role can hold |
| GET, POST | `/workspaces` | My workspaces, create one if the server allows you to |
| GET, PATCH | `/workspaces/{id}` | Read, rename |
| GET, POST | `/workspaces/{id}/members` | List, create a new actor with a token |
| GET, POST | `/workspaces/{id}/invitations` | Invitations that still work, invite one participant |
| DELETE | `/workspaces/{id}/invitations/{invitation}` | Revoke an invitation |
| PATCH, DELETE | `/workspaces/{id}/members/{actor}` | Make a manager or not, suspend or let back, remove or leave |
| GET | `/workspaces/{id}/events` | For managers: who let whom in, gave power or took it away |
| GET, POST | `/workspaces/{id}/projects` | My projects, create one |
| GET | `/projects` | All my projects in every workspace, with my permissions |
| GET, PATCH | `/projects/{id}` | Read with my permissions, change |
| GET, POST | `/projects/{id}/roles` | List, create |
| PATCH, DELETE | `/projects/{id}/roles/{role}` | Change, delete |
| GET | `/projects/{id}/members` | List |
| PUT, DELETE | `/projects/{id}/members/{actor}` | Add or change roles, remove or leave |
| GET, POST | `/projects/{id}/statuses` | Workflow in order, add a status |
| PATCH, DELETE | `/projects/{id}/statuses/{status}` | Rename, reorder, change class, delete with `?replace_with=` |
| GET, POST | `/projects/{id}/fields` | Fields of tasks in order, add a field |
| PATCH, DELETE | `/projects/{id}/fields/{field}` | Rename, reorder, change options, delete |
| GET, POST | `/projects/{id}/rules` | Rules about changes of tasks, add a rule |
| PATCH, DELETE | `/projects/{id}/rules/{rule}` | Change, delete |
| POST | `/projects/{id}/decisions` | Propose a decision |
| GET | `/decisions` | Decisions in all my projects, `?waiting_for=me` for those where I have the last word |
| GET | `/decisions/{id}` | One decision |
| POST | `/decisions/{id}/accept`, `/reject`, `/withdraw` | Answer, or take back my own proposal |
| GET | `/approvals` | Changes that wait for someone's word, `?waiting_for=me` for mine |
| GET | `/approvals/{id}` | What exactly will change, who asked, whose word is needed |
| POST | `/approvals/{id}/approve`, `/reject`, `/cancel` | Answer, or take back my own request |
| GET | `/tasks` | Tasks of all my projects |
| GET, POST | `/projects/{id}/tasks` | Tasks of one project, create one |
| GET, PATCH | `/tasks/{id}` | Read, change |
| GET, POST | `/tasks/{id}/comments` | Read, write |
| GET, POST | `/tasks/{id}/attachments` | Files of a task, attach one |
| GET, DELETE | `/attachments/{id}` | What is known about a file, remove it for good |
| GET | `/attachments/{id}/content` | The file itself |
| GET | `/tasks/{id}/context` | Everything needed to continue the task, in one answer |
| PATCH | `/comments/{id}` | Edit my own comment |
| GET | `/projects/{id}/events`, `/tasks/{id}/events` | The journal: who, what, when, by which permission |

For example, create a project in the workspace from the first start:

```sh
curl -X POST http://127.0.0.1:8000/api/v1/workspaces/<workspace id>/projects \
  -H "Authorization: Bearer vatra_…" \
  -d '{"key":"WEB","name":"Website"}'
```

Worth knowing:

- Projects and tasks carry `links` to everything else about them.
- `GET /inbox` answers "is there anything for me?": I was assigned or mentioned, my word is needed, my request is answered. Everything stays there until I send its `id` to `/inbox/read`, so an interrupted work is not lost. To be sure that someone notices a comment, name them in `mentions`. The [notifier](../modules/notifier) sends the same to Telegram or a webhook, so nobody has to keep asking.
- With only a token, start from `GET /projects`, then `GET /tasks?assignee=me&status_class=in_progress`, then `GET /tasks/{id}/context`. The last one holds the task, the goals above it, subtasks, decisions in force and proposed ones, waiting approvals, last comments and events, and what you may do. Decisions about the task itself come first, then those about its goals, then general ones. Lists that did not fit whole are named in `incomplete` with a link to the rest.
- A member reads the whole project. Permissions are about changes, so empty `my_permissions` means read only.
- What you may not see looks like it does not exist: the answer is 404 `not_found`, not 403. Only those who were suspended are told so. A wrong path is `unknown_path`.
- At first only the first participant may create workspaces, `GET /me` shows this as `can_create_workspaces`. To allow someone else, run this on the server: `php backend/bin/console app:workspace-creation allow <actor id>`.
- A lost token cannot be shown again, but whoever runs the server can issue a new one: find the id with `php backend/bin/console app:actors`, then run `php backend/bin/console app:token <actor id>`. With `--revoke-others` all earlier tokens of this actor stop working.
- To add a participant, better send an invitation than create an actor for them: `POST /workspaces/{id}/invitations` gives a code that works once. With `project_id` and `role_ids` it leads right into a project. Someone new accepts it without a token, sends a name and gets a token that nobody else sees. Someone who is already on this server accepts it with their own token.
- To stop a member for a while, send `{"suspended": true, "note": "why"}` to `PATCH /workspaces/{id}/members/{actor}`. Everything in the workspace is closed to them at once, whichever token they use: the answer is 403 `suspended`. Their roles and tasks stay, news waits in their inbox, and `{"suspended": false}` lets them back. Their word does not count in approvals meanwhile. Other workspaces do not notice.
- To see who got which power in a project, ask `GET /projects/{id}/events?about=member,role,rule&order=newest`.
- A token issued with `expires_in_days` stops working by itself.
- Everyone may send 600 requests per minute, after that the answer is 429 with `Retry-After`, and nothing is done. Change it for all with `RATE_LIMIT`, or for one participant with `php backend/bin/console app:limit <actor id> <number, 0 or default>`.
- In one task everyone may do 60 things within an hour, changes and comments together. After that the answer is 429 `going_in_circles` with `Retry-After`. The others can go on, so there is always someone who can step in. `TASK_LIMIT` on the server changes it.
- Nobody can give, change or take away more permissions than they have.
- Whoever may manage the project can create a task with a `number` greater than all before, so that a project that moves in keeps its keys. Numbers that were skipped are not used again.
- To change a task, send the `version` you have read. If someone was faster, the answer is 409 `version_conflict` with the task as it is now in `current`.
- A change of a task may carry a `note`: why it was done. It stays in the journal and cannot be edited.
- Add the header `Idempotency-Key: <any unique text>` to a change, and it happens once, however many times you send it. A repeated answer has the header `Idempotency-Replayed: true`. Keys are kept for 7 days.
- `GET /tasks?search=card refund` finds tasks where every word is in the title, the description or a comment, in all your projects. Parts of words are enough, capital letters do not matter in any language, and a key like `WEB-12` finds that task.
- An approval says in `waits_for` whose word is needed and how many `members` have that role. With 0 nobody can answer: give the role to someone or change the rule.
- Descriptions and comments are Markdown. The API gives and takes them as they are written, and the board shows headings, lists, boxes, quotes, code, tables and links. HTML is shown as text and pictures as links.
- To attach a file, send its content as the body, without a form: `curl --data-binary @plan.png -H "Content-Type: image/png" -H "Authorization: Bearer …" ".../tasks/{id}/attachments?name=plan.png"`. `GET /api/v1` says in `limits` how large it may be, usually 50 MB. Files never change: a new version is a new file. Whoever may comment may attach; one's own files anyone removes, and any file whoever manages the project.
- Files come only with a token and only to be saved. `media_type` is what the sender said, nobody has checked it. Through `api_request` in MCP texts up to 200 KB come as text and pictures as pictures.
- Task filters: `assignee` (id, `me`, `none`), `status`, `status_class` (`not_started`, `in_progress`, `done`), `parent` (id, `none`), `number`. Tasks, comments and events come in pages: send `next` back as `after`. The `limit` is 50 by default and at most 200.
- The first statuses, fields and roles of a project are named in English, or by `"language": "uk"` or `"ru"` when it is created. Programs should rely on the class of a status and the key of a field, which are the same everywhere.
- A new project has the fields `type`, `priority`, `estimate`, `due_date` and `tags`, and may change this set. Values go in `fields`, for example `{"fields":{"priority":"High","estimate":3}}`; those you do not name stay as they are. A value that is not set is `null`, never zero or an empty list.
- Field filters: `fields[priority]=High`, `fields[due_date][to]=2026-12-31`, `fields[estimate][from]=3`, `fields[due_date][set]=false`. They work in `/tasks` across all projects too. With curl add `-g`, otherwise it treats the brackets in its own way.
- If a rule wants someone's word, `PATCH /tasks/{id}` answers 202 with a request instead of the task: **nothing has changed yet**. After the last needed approval the change happens by itself, exactly as it was asked for. If the task changes in the meantime, the request becomes `outdated` and has to be made again. The same goes for a request that needs nobody any more because the rules have changed. Whoever asked finds `approval_lapsed` in the inbox, unless they have made that change themselves.
- When a member leaves, their unfinished tasks become unassigned.
- A misspelled field is an error, and the answer lists the allowed ones.
- Errors follow RFC 9457, and their `code` is stable. After `busy` (503) nothing was changed and the request can be repeated.

## For language models: MCP

The same server speaks the [Model Context Protocol](https://modelcontextprotocol.io) at `/mcp`, so an agent can take part without writing requests by hand. The token is the same, and so are the permissions, the rules and the journal: a tool is only another door to the same API.

Most clients take a configuration like this:

```json
{
  "mcpServers": {
    "vatra": {
      "type": "http",
      "url": "http://127.0.0.1:8000/mcp",
      "headers": {"Authorization": "Bearer vatra_…"}
    }
  }
}
```

Give every agent its own participant and token, through an invitation or with `POST /workspaces/{id}/members`, otherwise the journal cannot tell who did what.

There are 17 tools for everyday work, such as `check_inbox`, `get_task`, `update_task` and `propose_decision`, and `api_request` for everything else. The protocol versions 2026-07-28, 2025-11-25 and 2025-06-18 are supported over HTTP. Requests from web pages are accepted only from this machine and from the host of `PUBLIC_URL`.

## Rules

A project decides which changes need approval or are not allowed at all. For example, contributors finish tasks only with the approval of a reviewer:

```json
{
  "name": "Review before done",
  "effect": "approval",
  "approver_role_id": "<role id>",
  "by_role_ids": ["<role id of contributors>"],
  "becomes": {"status_class": "done"}
}
```

- `effect`: `approval` or `deny`.
- `becomes`: what the task turns into. `status_class`, `status_id` or `fields`, for example `{"fields": {"priority": "Urgent"}}`.
- `changed`: what is touched, whatever the new value. `title`, `description`, `status`, `assignee_id`, `parent_id`, `fields.<key>`, or `*` for anything.
- `by_role_ids`: whose changes the rule is about. Empty means everyone, holders of `*` included.
- `own_approval`: `true` lets a holder of the approving role make such changes alone. By default someone else has to answer.

All conditions of a rule must hold together; for "one or another" make two rules. A new task cannot be created in a state that needs approval. Neither can tasks get into such a state all at once, when someone deletes a status, changes its class or replaces an option: the answer is 403 and names the rule. Rules with only `changed` do not stop this housekeeping.

## Decisions

A discussion ends with an agreement, and a month later nobody remembers it. So an agreement is written down apart from comments:

```json
{
  "what": "Sessions live in cookies",
  "why": "The mobile app cannot share local storage",
  "task_id": "<task id, or leave it out for the whole project>",
  "source_comment_ids": ["<comment id>"]
}
```

Whoever has `decisions.propose` proposes, and whoever has `decisions.accept` has the last word. With `"accept": true` they write down at once what is already agreed. A decision is never edited: to change it, propose a new one with `replaces_id`, and the old one stays as `replaced` with a link to the new.

## Changes

From 0.1.0 on programs may rely on this:

- Paths, fields in answers, permissions, actions of the journal, reasons in the inbox, error codes and MCP tools are not renamed and do not disappear within 0.1.x. A test compares everything but the error codes with [the list](../backend/tests/promise.json) on every change.
- New ones may appear at any time, so ignore what you do not know. A new field in a request is never required.
- If something has to go, [CHANGELOG.md](../CHANGELOG.md) says so at least one minor version before, 0.2 for what goes in 0.3, together with what to use instead.
- Texts of messages in `detail` are for people and may change. Rely on `code`.
- The tables of the database are not an API. For everything at once there is `app:export`.
