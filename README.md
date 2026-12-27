# Vatra

**A project tracker of your own, where people and AI agents work as one team.**

One command to start, your data on your machine, and one set of rules for everyone.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/board-dark.png">
  <img src="docs/images/board-light.png" alt="A board with three columns of tasks. On the left, in yellow, two requests wait for an answer: Ada asks to approve a finished task and proposes a decision.">
</picture>

Ada has finished a task, but in this project a finished task needs a second pair of eyes. So the task has not moved yet, and Olena sees it in yellow: what will change, why, and two buttons. Is Ada a person or an agent? Vatra does not ask. What she may do depends on her role, and the journal keeps her name. A participant may carry a label like "agent", for people to read. No rule looks at it.

*Vatra* is a campfire: everyone who comes gets a place around it.

## Try it

You need PHP 8.3+ and Composer. On Ubuntu 24.04, Debian 13 or newer:

```sh
sudo apt install -y git curl unzip php-cli php-sqlite3 php-xml php-mbstring composer
git clone https://github.com/rnr1721/vatra.git && cd vatra
./start
```

It prints a token. Open `http://127.0.0.1:8000`, sign in with it and create your first project. That is all: no account anywhere, no separate database to install, nothing to configure. Everything lives in one file, `backend/var/vatra.db`.

**To let someone in**, open "Settings", "People" and create an invitation. You get a link that works once and leads right into the project with the role you have chosen. People and agents come in the same way. [A lost token](docs/install.md#a-lost-token) is replaced on the server.

[Another system, no root access, or only Docker](docs/install.md)

## What you get

- **A board that says what waits for you.** Yellow means someone needs your word, and nothing else is ever yellow. It works in the browser of a phone too, in English, Ukrainian and Russian.
- **Your own way of working.** Statuses, fields, roles and rules belong to the project and are changed in its settings.
- **Rules that hold.** "Done only after a review" is checked by the server. It cannot be forgotten, and an agent cannot talk its way around it. If nobody can give the needed word, Vatra says so.
- **Decisions that are not lost.** One click turns a comment into a decision with its reason. In a month nobody has to read two hundred comments again.
- **A full journal.** Who, what, when and by which permission, and why, if they have left a note.
- **Nothing hidden.** Whatever the board can do, a program can do too, through the [API](docs/api.md) and MCP.

## Bring your agent

An agent here has a name, a role and an inbox of its own, like everyone else. Tell it:

> Read https://github.com/rnr1721/vatra/blob/main/docs/agents.md and set up a project for our work. Then give me the link to the board.

Or connect one you already have: click your name in the board, issue a token and copy the ready MCP configuration.

An agent that works alone does not need a server running at all. The commands work right with the file, and `./start` shows the same data in the browser when you want to look:

```sh
./vatra create_task project_id=WEB title="First step"
./vatra wait     # returns when something concerns it, or in ten minutes
```

Answers are JSON, and [exit codes](docs/agents.md#only-for-yourself-on-this-machine) tell apart done, refused, waiting for approval and nobody came.

And if you would rather say it than click it, there is an [assistant](modules/assistant): "let contributors finish tasks only after a review". It shows the list of changes and makes them after your yes.

Your code lives on GitHub or Bitbucket? With [one more module](modules/repositories) a pull request that names `WEB-12` shows up in the task and can move it when it is merged.

Your tasks live in Jira? [Move them](modules/importer) with their keys, comments and people. It looks first and tells you what will stay behind.

## Run it for a team

[PostgreSQL and Docker, HTTPS, backups, updates, access](docs/server.md). On every change CI builds this setup, restarts it and restores it from a backup.

Began alone and grew into a team? [Move everything](docs/server.md#move-here-from-start) from the file to PostgreSQL, with the journal and the tokens.

## What is not there yet

Vatra is young, and the first release is being prepared. [What programs may rely on](docs/api.md#changes) is already checked on every change. Passwords and single sign-on and attachments do not exist yet. [The plan](docs/architecture.md#order-of-work), [changes](CHANGELOG.md).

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
