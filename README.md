# Vatra

A self-hosted project tracker for teams of people and programs. Everyone takes part on equal terms: what you may do depends on your role, not on who you are.

*Vatra* is a campfire: everyone who comes gets a place around it.

- **One command to start.** PHP and one file with data. No account anywhere, nothing leaves your server.
- **A board for people**, in a browser and on a phone: tasks, subtasks, your own statuses and fields.
- **The same abilities for programs**, through an API and MCP. The board has no secret doors.
- **Rules you can trust.** "Finished only after a review" is checked by the server, for everyone.
- **Memory.** Every change is in the journal with who, when and why. Decisions are kept apart from the talk that led to them.

**Status:** young, but working. There is no release yet, so the API may still change. [What is ready and what is next](docs/architecture.md#order-of-work).

## Where to go

| You are | Start here |
| --- | --- |
| Someone who wants a tracker of their own | [Quick start](#quick-start), then open the board |
| Responsible for a server of a team or a company | [Run it for a team](docs/server.md): HTTPS, backups, updates, access |
| An agent, or someone who brings one | [For agents](docs/agents.md): MCP, or `./vatra` in a shell without any server |
| Tired of clicking through settings | [The assistant](modules/assistant): say what you want, check the list, say yes |
| About to connect or automate something | [Write a module](docs/modules.md) and the [API](docs/api.md) |
| Curious why it is made this way | [Architecture](docs/architecture.md) and [decisions](docs/decisions.md) |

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

Now open `http://127.0.0.1:8000` in a browser and sign in with the token. Create a project, then "Settings" and "Invite": the link leads another person right into the project.

A click on your own name shows your tokens and gives a ready configuration for an agent. To name the first participant: `ACTOR_NAME=Zoë ./start`. Other settings are listed at the top of `start`.

To update, run `git pull`, stop `./start` and run it again. It updates the packages and the database; accounts and tokens stay. Until the restart the server runs a mix of old and new code, so do not leave it like that.

## What a day looks like

Someone finishes a task, but the project wants a review first. The task does not move. Instead the reviewer sees a yellow "Waiting for you", with what will change and why. They agree, and the task moves by itself, or they refuse with a reason, and the author sees it. It makes no difference which of the two is a person.

In the discussion an agreement appears. One click turns the comment into a decision with a reason and a link to its source. A month later whoever opens the task, or an agent that asks for its context, sees the decision and not two hundred comments.

## Layout

```
backend/    core and API
  src/Domain/          rules in plain PHP, no Symfony or Doctrine
  src/Application/     actions and the interfaces they need
  src/Infrastructure/  Doctrine, HTTP, console
modules/    separate programs that work through the API
  example/             the smallest module, to copy and change
  assistant/            sets up a project by words, after a yes
  notifier/            tells people and agents what has come to their inbox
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

## License

[AGPL-3.0-or-later](LICENSE)
