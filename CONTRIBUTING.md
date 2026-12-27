# Contributing

Thank you for coming to the fire. A bug report with the steps to repeat it is already a great help.

The rules of the house, the checks and a map of the code are in [AGENTS.md](AGENTS.md). They are the same for people and for agents. Before a big change, open an issue: it may already be decided, see [docs/decisions.md](docs/decisions.md).

## Layout

```
backend/    core and API
  src/Domain/          rules in plain PHP, no Symfony or Doctrine
  src/Application/     actions and the interfaces they need
  src/Infrastructure/  Doctrine, HTTP, console
modules/    separate programs that work through the API
  example/             the smallest module, to copy and change
  assistant/           sets up a project by words, after a yes
  notifier/            tells people and agents what has come to their inbox
  repositories/        tells tasks what happens to pull requests
  importer/            moves a project in from Jira
frontend/   web board, an ordinary client of the API (Vue, TypeScript)
  its built copy is in backend/public/app, so running Vatra needs no Node
docker/     images for permanent use and development
docs/       architecture and decision log
```

Layer boundaries are checked by `backend/tests/Architecture/LayersTest.php`.
The implementation of each interface is set in `backend/config/services.yaml`.

## Development

You only need Docker and `make`. PHP 8.4, Composer and both databases run in containers:

```sh
make start    # http://127.0.0.1:8000
make stop
make update   # the newest version, data stays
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

## A release

1. In a pull request to `dev`: the version in `backend/src/Release.php`, the date in `CHANGELOG.md`, and `WRITE_PROMISE=1 vendor/bin/phpunit --filter PromiseTest`, which adds what is new to the promise.
2. Merge `dev` into `main` when CI is green.
3. On `main`: `git tag v0.1.0 && git push origin v0.1.0`, and a release on GitHub with the text from `CHANGELOG.md`.
4. In `dev` set the next version with `-dev`.
