# Vatra

A self-hosted place where any participants work on a project together. Roles and rules decide, not who you are.

*Vatra* is a campfire: everyone who comes gets a place around it.

**Status:** early skeleton. You can start it, get the first credentials and call the API. Projects and tasks come next.

## Quick start

You need PHP 8.3+ and Composer (or just Docker, see [Development](#development)). The default database is SQLite, nothing to configure.

```sh
./start
```

It answers with one JSON line:

```json
{"status":"created","api":"http://127.0.0.1:8000/api/v1","actor":{"id":"…","name":"Owner"},"token":"vatra_…"}
```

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

| Method | Path | Access |
| --- | --- | --- |
| GET | `/api/v1/health` | open |
| GET | `/api/v1/me` | token |

Every new route is closed until it is opened explicitly. Errors follow RFC 9457, and their `code` field is stable.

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
