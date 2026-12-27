# Run Vatra for a team

What you get: PostgreSQL and Apache in two containers, data in a volume of Docker, and nothing that calls home. CI builds this setup, restarts it and restores it from a backup by the commands below on every change.

## Start

You need Docker with Compose.

```sh
git clone https://github.com/rnr1721/vatra.git && cd vatra
echo "DB_PASSWORD=$(openssl rand -hex 24)" > .env
chmod 600 .env
docker compose up -d --build
docker compose logs app
```

The log has one line of JSON with the first token. It is shown only once, so save it. Everyone who can read the logs can read it too: after signing in, issue yourself another one (a click on your name) and revoke "First access".

Settings go into the same `.env`:

| Name | Meaning | If not set |
| --- | --- | --- |
| `DB_PASSWORD` | Password of the database, letters and digits | It does not start |
| `PUBLIC_URL` | The address people open, like `https://vatra.example.com` | `http://127.0.0.1:8000` |
| `BIND` | Where to listen | `127.0.0.1:8000`, only this machine |
| `RATE_LIMIT` | Requests per minute for one participant, 0 for no limit | 600 |
| `TASK_LIMIT` | How much one participant may do in one task within an hour, 0 for no limit. It stops programs that keep answering each other | 60 |
| `FILE_LIMIT_MB` | How large one file of a task may be | 50 |
| `ACTOR_NAME` | Name of the first participant | Owner |

## HTTPS

A token is a key, so it must not travel in the open. Leave Vatra on 127.0.0.1 and put a proxy with HTTPS in front of it. With [Caddy](https://caddyserver.com) this is the whole configuration, certificates included:

```
vatra.example.com {
    reverse_proxy 127.0.0.1:8000
}
```

Set `PUBLIC_URL` to the same address and run `docker compose up -d` again.

## Backups

Everything worth keeping is in the database and in the files of tasks. The database first: then every file it knows is in the second one.

```sh
docker compose exec -T db pg_dump -U vatra vatra > vatra.sql
docker compose exec -T app tar -C var -c files > files.tar
```

To restore on a clean machine, with the same `.env`:

```sh
docker compose up -d --wait db
docker compose exec -T db psql -q -v ON_ERROR_STOP=1 -U vatra vatra < vatra.sql
docker compose up -d --build
docker compose exec -T app tar -C var -x < files.tar
```

Tokens keep working after that: the database holds only their hashes. A backup you have never restored is only a hope, so try it once.

With `./start` and SQLite the data is `backend/var/vatra.db`, and `backend/var/files` with the files of tasks. Stop the server before you copy them.

## Move here from `./start`

You have begun alone with `./start` and SQLite, and now there is a team. Everything moves: tasks, comments, decisions, files, the whole journal, roles, rules and tokens. Nobody has to sign in again.

1. Bring both sides to the same version with `git pull`. Stop `./start`, so that nothing new is written meanwhile.
2. Where Vatra has lived so far:

   ```sh
   php backend/bin/console app:export > vatra.jsonl
   ```

   With `make start` it is `make export`.
3. On the server, after you have made `.env` as [above](#start) but **before** the first `docker compose up` of the whole:

   ```sh
   docker compose build app
   docker compose up -d --wait db
   docker compose run --rm -T -u www-data --entrypoint php app bin/console app:import < vatra.jsonl
   docker compose up -d
   ```

It writes only into an empty database, all or nothing. Then it reads everything back and compares it with the file, table by table, so a loss cannot go unnoticed. If you have already started the server and nobody has worked there yet, `docker compose down -v` empties it. This deletes the database of the server.

The file holds everything, also what is private, so keep it like a backup and delete it afterwards. It works in the other direction too, and it is plain JSON, one row on a line: your data never depends on Vatra.

## Updates

Make a backup, then:

```sh
git pull
docker compose up -d --build
```

The database is updated at the start. What is new and whether something needs your attention is in [CHANGELOG.md](../CHANGELOG.md). `GET /api/v1/health` says which version runs.

## Access

- To let someone in, send an invitation from the board. It works once and for a limited time.
- When someone leaves, remove them from Vatra on the page "People". Their tokens stop opening anything of yours, their unfinished tasks lose the assignee, and what they wrote stays in the journal.
- Something is wrong and there is no time to find out what, a token has leaked or an agent goes wild? Press "Suspend" on the page "People". Everything closes at once, roles and tasks stay, and one button lets them back.
- "History" in the settings shows who let whom in and who changed roles and rules.
- A lost token cannot be shown again. Issue a new one on the server:

  ```sh
  docker compose exec -u www-data app php bin/console app:actors
  docker compose exec -u www-data app php bin/console app:token <actor id> --revoke-others
  ```

- One participant may get their own limit of requests: `app:limit <actor id> <number, 0 or default>`.

`GET /api/v1/health` needs no token and is good for monitoring.

## What to know before you rely on it

- Passwords and single sign-on do not exist yet, only tokens.
- The journal cannot be edited through Vatra, but whoever has access to the database can still change it.
- Files lie on the disk of the server, `S3` and the like are not supported yet. When less than 200 MB are left, new files are refused, so that the database can go on.
- Files are not checked for viruses. Vatra only hands them out to be saved and never opens or runs them.
- One server handles everything. We have not measured how large a team it can carry.
- It is AGPL: use it inside a company as you like. If you change it and offer it to others over a network, offer them your changes too.
