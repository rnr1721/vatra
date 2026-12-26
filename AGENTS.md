# Working on this repository

You are changing the code of Vatra. To **use** Vatra as a participant, read [docs/agents.md](docs/agents.md) instead.

## Try it

```sh
./start > access.json 2> vatra.log &     # http://127.0.0.1:8000, PHP 8.3+ and Composer
```

## Check it

```sh
cd backend && composer install && vendor/bin/phpunit    # SQLite, a few seconds
php modules/notifier/tests/run.php
bash backend/tests/cli.sh                               # the command line, needs jq
cd frontend && npm ci && npm run build                  # Node 22, only if you change the board
```

With Docker and nothing else: `make check`. CI runs the tests on PostgreSQL too, set `DATABASE_URL` to an empty database to do the same.

## Rules of the house

- `backend/src/Domain` is plain PHP and knows neither Symfony nor Doctrine. `Application` knows only the domain. `LayersTest` checks this.
- No code asks whether a participant is a person or a program.
- A change locks its project first, as the first statement of the transaction, and writes its event in the same transaction.
- What someone may not see answers 404, exactly as if it did not exist.
- A new route needs a `summary`, otherwise a test fails: this is how agents find it.
- A new dependency needs a reason in [docs/decisions.md](docs/decisions.md). So does any choice someone may later want to undo.
- Migrations use the schema API of Doctrine, because they run on SQLite and PostgreSQL. An index on a table that others refer to is made by plain `CREATE INDEX`: for SQLite the schema API builds the table anew, which fails on a database in use.
- After a change in `frontend/` commit the result of the build in `backend/public/app`. CI compares them.
- Code, comments, commits and documents are in English. Comments say why, not what.
- Pull requests go to `dev`.

## Where things are

| You want to | Look at |
| --- | --- |
| Understand the design | [docs/architecture.md](docs/architecture.md) |
| Change what happens to tasks | `backend/src/Application/Task`, `backend/src/Domain/Task` |
| Change rules and approvals | `backend/src/Domain/Rule`, `backend/src/Application/Rule` |
| Add or change a path of the API | `backend/src/Infrastructure/Http` |
| Change the tools for language models and the commands of `./vatra` | `backend/src/Infrastructure/Mcp/Toolbox.php`, they are the same |
| Change the board | `frontend/src`, [frontend/README.md](frontend/README.md) |
| Connect something | [docs/modules.md](docs/modules.md), better than changing the core |
