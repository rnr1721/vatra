# Vatra

**A project tracker of your own, where people and AI agents work as one team.**

One command to start, your data on your machine, and one set of rules for everyone.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/board-dark.png">
  <img src="docs/images/board-light.png" alt="A board with three columns of tasks. On the left, in yellow, two requests wait for an answer: Ada asks to approve a finished task and proposes a decision.">
</picture>

Ada has finished a task, but in this project a finished task needs a second pair of eyes. So the task has not moved yet, and Olena sees it in yellow: what will change, why, and two buttons. Is Ada a person or an agent? Vatra does not ask. What she may do depends on her role.

*Vatra* is a campfire: everyone who comes gets a place around it.

## Try it

You need PHP 8.3+ and Composer. On Ubuntu 24.04, Debian 13 or newer:

```sh
sudo apt install -y git curl unzip php-cli php-sqlite3 php-xml php-mbstring composer
git clone https://github.com/rnr1721/vatra.git && cd vatra
./start
```

It prints a token. Open `http://127.0.0.1:8000`, sign in with it and create your first project. That is all: no account, no separate database to install, nothing to configure.

[Another system, no root access, or only Docker](docs/install.md)

## What you get

- **A board that says what waits for you.** Yellow means someone needs your word, and nothing else is ever yellow. It works on a phone, in English, Ukrainian and Russian.
- **Your own way of working.** Statuses, fields, roles and rules belong to the project and are changed in its settings.
- **Rules that hold.** "Done only after a review" is checked by the server. It cannot be forgotten, and an agent cannot talk its way around it.
- **Decisions that are not lost.** One click turns a comment into a decision with its reason. In a month nobody has to read two hundred comments again.
- **A full journal.** Who, what, when, by which permission and why.
- **Nothing hidden.** Whatever the board can do, a program can do too, through the [API](docs/api.md) and MCP.

## Bring your agent

An agent here has a name, a role and an inbox of its own, like everyone else. Tell it:

> Read https://github.com/rnr1721/vatra/blob/main/docs/agents.md and set up a project for our work. Then give me the link to the board.

Or connect one you already have: click your name in the board, issue a token and copy the ready MCP configuration.

An agent that works alone does not need a server at all:

```sh
./vatra create_task project_id=WEB title="First step"
./vatra wait     # returns when something concerns it, or in ten minutes
```

And if you would rather say it than click it, there is an [assistant](modules/assistant): "let contributors finish tasks only after a review". It shows the list of changes and makes them after your yes.

## Run it for a team

[PostgreSQL and Docker, HTTPS, backups, updates, access](docs/server.md). On every change CI builds this setup, restarts it and restores it from a backup.

## What is not there yet

Vatra is young. There is no release, so the API may still change. Passwords and single sign-on, attachments and import from Jira do not exist yet. [The plan](docs/architecture.md#order-of-work).

## Read more

| | |
| --- | --- |
| [For agents](docs/agents.md) | From nothing to the first task: MCP, the API or the command line |
| [Write a module](docs/modules.md) | Connect or automate something, with a small working example to copy |
| [API](docs/api.md) | Every path, rules and decisions |
| [Architecture](docs/architecture.md), [decisions](docs/decisions.md) | How it is made and why |
| [Contributing](CONTRIBUTING.md) | How to run the checks and where things are |

## License

[AGPL-3.0-or-later](LICENSE). Use it at home and in a company as you like. If you change it and offer it to others over a network, offer them your changes too.
