#!/usr/bin/env bash
# Does what docs/server.md says, with a throwaway database: start, restart, backup, restore from nothing, move from ./start.
# It deletes the volume of this Compose project, so it refuses to run next to a real .env.
set -euo pipefail
cd "$(dirname "$0")/.."
[ ! -e .env ] || { echo "There is an .env here, this may be a real server."; exit 1; }
old=$(mktemp -d)
trap 'docker compose logs --tail 40 app || true; docker compose down -v; rm -rf .env vatra.sql files.tar vatra.jsonl "$old"' EXIT
echo "DB_PASSWORD=$(openssl rand -hex 24)" > .env

ready() { for _ in $(seq 60); do curl -fs http://127.0.0.1:8000/api/v1/health >/dev/null && return; sleep 2; done; echo "It did not start"; exit 1; }
me() { curl -fsS http://127.0.0.1:8000/api/v1/projects -H "Authorization: Bearer $token" | jq -r '.items[].name'; }

docker compose up -d --build
ready
logs=$(docker compose logs --no-log-prefix app)
access=$(grep '"status":"created"' <<< "$logs")
token=$(jq -r .token <<< "$access")
curl -fsS -X POST "http://127.0.0.1:8000/api/v1/workspaces/$(jq -r .workspace.id <<< "$access")/projects" \
    -H "Authorization: Bearer $token" -d '{"key":"KEEP","name":"Keep me"}' >/dev/null
project=$(curl -fsS http://127.0.0.1:8000/api/v1/projects -H "Authorization: Bearer $token" | jq -r '.items[0].id')
task=$(curl -fsS "http://127.0.0.1:8000/api/v1/projects/$project/tasks" -H "Authorization: Bearer $token" -d '{"title":"With a file"}' | jq -r .id)
head -c 20000000 /dev/urandom > "$old/big.bin"
# curl calls everything a form when nobody tells it otherwise, and the file must come whole even then.
file=$(curl -fsS "http://127.0.0.1:8000/api/v1/tasks/$task/attachments?name=big.bin" -H "Authorization: Bearer $token" --data-binary "@$old/big.bin" | jq -r .id)
same_file() { curl -fsS "http://127.0.0.1:8000/api/v1/attachments/$1/content" -H "Authorization: Bearer $token" | cmp - "$2"; }
page=$(curl -fsS http://127.0.0.1:8000/)
script=$(grep -o '/app/assets/[^"]*\.js' <<< "$page")
curl -fsS -o /dev/null "http://127.0.0.1:8000$script"

docker compose restart app
ready
[ "$(me)" = "Keep me" ]
same_file "$file" "$old/big.bin"

docker compose exec -T db pg_dump -U vatra vatra > vatra.sql
docker compose exec -T app tar -C var -c files > files.tar
docker compose down -v
docker compose up -d --wait db
docker compose exec -T db psql -q -v ON_ERROR_STOP=1 -U vatra vatra < vatra.sql
docker compose up -d --build
ready
docker compose exec -T app tar -C var -x < files.tar
[ "$(me)" = "Keep me" ]
same_file "$file" "$old/big.bin"

docker compose down -v

# Someone who began alone moves here with everything
export FILES_DIR="$old/files" DATABASE_URL="sqlite:///$old/vatra.db" VATRA_HOME="$old/me" ACTOR_NAME=Alone
workspace=$(./vatra GET /workspaces | jq -r '.items[0].id')
./vatra POST "/workspaces/$workspace/projects" key=OLD name='Began alone' >/dev/null
./vatra create_task project_id=OLD title='Ещё до команды' >/dev/null
file=$(./vatra attach task_id=OLD-1 file=README.md | jq -r .id)
php backend/bin/console app:export > vatra.jsonl
unset DATABASE_URL FILES_DIR ACTOR_NAME
docker compose build app
docker compose up -d --wait db
docker compose run --rm -T -u www-data --entrypoint php app bin/console app:import < vatra.jsonl
docker compose up -d
ready
token=$(cat "$old/me/token")
[ "$(me)" = "Began alone" ]
found=$(curl -fsS -G http://127.0.0.1:8000/api/v1/tasks -H "Authorization: Bearer $token" --data-urlencode 'search=еще')
[ "$(jq -r '.items[0].key' <<< "$found")" = OLD-1 ]
same_file "$file" README.md

actors=$(docker compose exec -T -u www-data app php bin/console app:actors)
grep -q Alone <<< "$actors"
echo "The server works, comes back from a backup and takes in those who began alone."
