# Vatra

A self-hosted place where any participants work on a project together. Roles and rules decide, not who you are.

*Vatra* is a campfire: everyone who comes gets a place around it.

**Status:** early development. Workspaces, projects, roles and members work through the API. Tasks come next.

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

## API

All paths start with `/api/v1` and need a token, except `/health`.

| Method | Path | What it does |
| --- | --- | --- |
| GET | `/health` | Server state, no token needed |
| GET | `/me` | Who I am |
| GET | `/permissions` | Every permission a role can hold |
| GET, POST | `/workspaces` | My workspaces, create one if the server allows you to |
| GET, PATCH | `/workspaces/{id}` | Read, rename |
| GET, POST | `/workspaces/{id}/members` | List, create a new actor with a token |
| PATCH, DELETE | `/workspaces/{id}/members/{actor}` | Make a manager or not, remove or leave |
| GET, POST | `/workspaces/{id}/projects` | My projects, create one |
| GET | `/projects` | All my projects in every workspace, with my permissions |
| GET, PATCH | `/projects/{id}` | Read with my permissions, change |
| GET, POST | `/projects/{id}/roles` | List, create |
| PATCH, DELETE | `/projects/{id}/roles/{role}` | Change, delete |
| GET | `/projects/{id}/members` | List |
| PUT, DELETE | `/projects/{id}/members/{actor}` | Add or change roles, remove or leave |

For example, create a project in the workspace from the first start:

```sh
curl -X POST http://127.0.0.1:8000/api/v1/workspaces/<workspace id>/projects \
  -H "Authorization: Bearer vatra_…" \
  -d '{"key":"WEB","name":"Website"}'
```

Worth knowing:

- With only a token, start from `GET /projects`.
- A member reads the whole project. Permissions are about changes, so empty `my_permissions` means read only.
- What you may not see looks like it does not exist: the answer is 404 `not_found`, not 403. A wrong path is `unknown_path`.
- At first only the first participant may create workspaces, `GET /me` shows this as `can_create_workspaces`. To allow someone else, run this on the server: `php backend/bin/console app:workspace-creation allow <actor id>`.
- Nobody can give, change or take away more permissions than they have.
- A misspelled field is an error, and the answer lists the allowed ones.
- Errors follow RFC 9457, and their `code` is stable. After `busy` (503) nothing was changed and the request can be repeated.

## Layout

```
backend/    core and API
  src/Domain/          rules in plain PHP, no Symfony or Doctrine
  src/Application/     actions and the interfaces they need
  src/Infrastructure/  Doctrine, HTTP, console
frontend/   web board, a separate API client (empty for now)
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
