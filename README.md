# Vatra

A self-hosted place where any participants work on a project together. Roles and rules decide, not who you are.

*Vatra* is a campfire: everyone who comes gets a place around it.

**Status:** young, but working: tasks, rules, approvals, decisions, a web board, an API and MCP. There is no release yet, so the API may still change.

## Quick start

You need PHP 8.3+ and Composer. Docker is not required. The default database is SQLite, nothing to configure.

On a bare Ubuntu 24.04 or newer, or Debian 13 or newer, this is enough:

```sh
sudo apt install -y git curl unzip php-cli php-sqlite3 php-xml php-mbstring composer
```

If your system has an older PHP (Ubuntu 22.04, Debian 12) or you have no root access, there are two other ways:

- **A static PHP build.** It is a single file that needs no installation and does not touch the system PHP. Ready builds are linked from [StaticPHP](https://github.com/crazywhalecc/static-php-cli). Put its directory first in `PATH`, so that both `./start` and Composer use it. For example, on Linux x86_64:

  ```sh
  mkdir -p ~/php84
  curl -fsSL https://dl.static-php.dev/static-php-cli/common/php-8.4.23-cli-linux-x86_64.tar.gz | tar -xz -C ~/php84
  export PATH="$HOME/php84:$PATH"
  php -v
  ```

- **Docker.** `make start` runs everything in containers, see [Development](#development).

Then:

```sh
./start
```

It answers with one JSON line and stays in the foreground as the server:

```json
{"status":"created","api":"http://127.0.0.1:8000/api/v1","actor":{"id":"…","name":"Owner"},"workspace":{"id":"…","name":"Main"},"token":"vatra_…"}
```

To run it in the background and wait until it is ready:

```sh
./start > access.json 2> vatra.log &
until curl -fs http://127.0.0.1:8000/api/v1/health; do sleep 1; done
cat access.json
```

If something is missing, the JSON line has `"status":"failed"` and says what.

The token is shown once, only its hash is stored. On the next start the status is `ready` and there is no token.

```sh
curl -H "Authorization: Bearer vatra_…" http://127.0.0.1:8000/api/v1/me
```

To name the first participant: `ACTOR_NAME=Zoë ./start`. Other settings are listed at the top of `start`.

### Permanent setup for a team

PostgreSQL and Apache in Docker:

```sh
DB_PASSWORD=<long password, letters and digits> docker compose up -d
docker compose logs app
```

The first token stays in the container log, so keep the logs private.
By default the server listens on 127.0.0.1 only. Put an HTTPS proxy in front of it before opening it to the network.

## Web board

Open `http://127.0.0.1:8000` in a browser and sign in with the token. The left side shows what waits for your word and what is new for you, the rest is the board of the project. It updates by itself. English, Ukrainian and Russian.

"Settings" next to the name of the project is for people, roles, rules, statuses and fields. To let someone in, create an invitation there and send them the link. The invitation can lead right into the project with a role. A click on your own name shows your tokens, and gives a ready configuration for an agent.

## API

All paths start with `/api/v1` and need a token, except `/api/v1` itself and `/health`. `GET /api/v1` lists every path, so an address and a token are enough to begin.

| Method | Path | What it does |
| --- | --- | --- |
| GET | `/health` | Server state, no token needed |
| GET | `/me` | Who I am and how often I may ask |
| GET | `/inbox` | What is new and concerns me |
| POST | `/inbox/read` | Mark as read what I have dealt with |
| GET, POST | `/me/tokens` | My tokens, issue one more |
| DELETE | `/me/tokens/{id}` | Revoke my token |
| POST | `/invitations/look` | Who invites me and where, before I accept |
| POST | `/invitations/accept` | Join by the code of an invitation, with my token or as someone new |
| GET | `/permissions` | Every permission a role can hold |
| GET, POST | `/workspaces` | My workspaces, create one if the server allows you to |
| GET, PATCH | `/workspaces/{id}` | Read, rename |
| GET, POST | `/workspaces/{id}/members` | List, create a new actor with a token |
| GET, POST | `/workspaces/{id}/invitations` | Invitations that still work, invite one participant |
| DELETE | `/workspaces/{id}/invitations/{invitation}` | Revoke an invitation |
| PATCH, DELETE | `/workspaces/{id}/members/{actor}` | Make a manager or not, remove or leave |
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
- `GET /inbox` answers "is there anything for me?": I was assigned or mentioned, my word is needed, my request is answered. Everything stays there until I send its `id` to `/inbox/read`, so an interrupted work is not lost. To be sure that someone notices a comment, name them in `mentions`. The [notifier](modules/notifier) sends the same to Telegram or a webhook, so nobody has to keep asking.
- With only a token, start from `GET /projects`, then `GET /tasks?assignee=me&status_class=in_progress`, then `GET /tasks/{id}/context`. The last one holds the task, the goals above it, subtasks, decisions in force and proposed ones, waiting approvals, last comments and events, and what you may do. Decisions about the task itself come first, then those about its goals, then general ones. Lists that did not fit whole are named in `incomplete` with a link to the rest.
- A member reads the whole project. Permissions are about changes, so empty `my_permissions` means read only.
- What you may not see looks like it does not exist: the answer is 404 `not_found`, not 403. A wrong path is `unknown_path`.
- At first only the first participant may create workspaces, `GET /me` shows this as `can_create_workspaces`. To allow someone else, run this on the server: `php backend/bin/console app:workspace-creation allow <actor id>`.
- A lost token cannot be shown again, but whoever runs the server can issue a new one: find the id with `php backend/bin/console app:actors`, then run `php backend/bin/console app:token <actor id>`. With `--revoke-others` all earlier tokens of this actor stop working.
- To add a participant, better send an invitation than create an actor for them: `POST /workspaces/{id}/invitations` gives a code that works once. With `project_id` and `role_ids` it leads right into a project. Someone new accepts it without a token, sends a name and gets a token that nobody else sees. Someone who is already on this server accepts it with their own token.
- Everyone may send 600 requests per minute, after that the answer is 429 with `Retry-After`, and nothing is done. Change it for all with `RATE_LIMIT`, or for one participant with `php backend/bin/console app:limit <actor id> <number, 0 or default>`.
- Nobody can give, change or take away more permissions than they have.
- To change a task, send the `version` you have read. If someone was faster, the answer is 409 `version_conflict` with the task as it is now in `current`.
- A change of a task may carry a `note`: why it was done. It stays in the journal and cannot be edited.
- Add the header `Idempotency-Key: <any unique text>` to a change, and it happens once, however many times you send it. A repeated answer has the header `Idempotency-Replayed: true`. Keys are kept for 7 days.
- Task filters: `assignee` (id, `me`, `none`), `status`, `status_class` (`not_started`, `in_progress`, `done`), `parent` (id, `none`), `number`. Tasks, comments and events come in pages: send `next` back as `after`. The `limit` is 50 by default and at most 200.
- A new project has the fields `type`, `priority`, `estimate`, `due_date` and `tags`, and may change this set. Values go in `fields`, for example `{"fields":{"priority":"High","estimate":3}}`; those you do not name stay as they are. A value that is not set is `null`, never zero or an empty list.
- Field filters: `fields[priority]=High`, `fields[due_date][to]=2026-12-31`, `fields[estimate][from]=3`, `fields[due_date][set]=false`. They work in `/tasks` across all projects too. With curl add `-g`, otherwise it treats the brackets in its own way.
- If a rule wants someone's word, `PATCH /tasks/{id}` answers 202 with a request instead of the task: **nothing has changed yet**. After the last needed approval the change happens by itself, exactly as it was asked for. If the task changes in the meantime, the request becomes `outdated` and has to be made again.
- When a member leaves, their unfinished tasks become unassigned.
- A misspelled field is an error, and the answer lists the allowed ones.
- Errors follow RFC 9457, and their `code` is stable. After `busy` (503) nothing was changed and the request can be repeated.

### For language models: MCP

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

### Rules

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

All conditions of a rule must hold together; for "one or another" make two rules. A new task cannot be created in a state that needs approval. Rules are about changes of tasks: those who manage statuses and fields may still move tasks when they delete a status or rename an option.

### Decisions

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

## Updating

```sh
git pull
```

Then stop `./start` and run it again. It updates the packages and the database and clears the cache; accounts and tokens stay. Until the restart the server runs a mix of old and new code, so do not leave it like that.

## Layout

```
backend/    core and API
  src/Domain/          rules in plain PHP, no Symfony or Doctrine
  src/Application/     actions and the interfaces they need
  src/Infrastructure/  Doctrine, HTTP, console
modules/    separate programs that work through the API
  notifier/            tells people and agents what has come to their inbox
frontend/   web board, an ordinary client of the API (Vue, TypeScript)
  its built copy is in backend/public/app, so running Vatra needs no Node
docker/     images for permanent use and development
docs/       architecture and decision log
```

The design and the plan are in [docs/architecture.md](docs/architecture.md), the reasons in [docs/decisions.md](docs/decisions.md).

Layer boundaries are checked by `backend/tests/Architecture/LayersTest.php`.
The implementation of each interface is set in `backend/config/services.yaml`.

## Development

You only need Docker and `make`. PHP 8.4, Composer and both databases run in containers:

```sh
make start    # http://127.0.0.1:8000
make stop
make test     # the tests on SQLite and PostgreSQL
make check    # everything to run before a commit
```

Run `make` to see all commands. The code and `vendor` stay on your machine, so the editor sees everything.

Without Docker, with PHP 8.3+ installed:

```sh
cd backend
composer install
vendor/bin/phpunit
```

To run the tests on PostgreSQL this way, set `DATABASE_URL` to a separate empty database, because the tests wipe it.

## License

[AGPL-3.0-or-later](LICENSE)
