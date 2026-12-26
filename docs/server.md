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

Everything worth keeping is in the database.

```sh
docker compose exec -T db pg_dump -U vatra vatra > vatra.sql
```

To restore on a clean machine, with the same `.env`:

```sh
docker compose up -d --wait db
docker compose exec -T db psql -q -v ON_ERROR_STOP=1 -U vatra vatra < vatra.sql
docker compose up -d --build
```

Tokens keep working after that: the database holds only their hashes. A backup you have never restored is only a hope, so try it once.

With `./start` and SQLite the data is one file, `backend/var/vatra.db`. Stop the server before you copy it.

## Updates

Make a backup, then:

```sh
git pull
docker compose up -d --build
```

The database is updated at the start. There are no releases yet, so look at what has changed before you pull.

## Access

- To let someone in, send an invitation from the board. It works once and for a limited time.
- When someone leaves, remove them from Vatra on the page "People". Their tokens stop opening anything of yours, their unfinished tasks lose the assignee, and what they wrote stays in the journal.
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
- Files cannot be attached to tasks yet.
- One server handles everything. We have not measured how large a team it can carry.
- It is AGPL: use it inside a company as you like. If you change it and offer it to others over a network, offer them your changes too.
