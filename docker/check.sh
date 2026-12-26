#!/usr/bin/env bash
# Does what docs/server.md says, with a throwaway database: start, restart, backup, restore from nothing.
# It deletes the volume of this Compose project, so it refuses to run next to a real .env.
set -euo pipefail
cd "$(dirname "$0")/.."
[ ! -e .env ] || { echo "There is an .env here, this may be a real server."; exit 1; }
trap 'docker compose logs --tail 40 app || true; docker compose down -v; rm -f .env vatra.sql' EXIT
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
page=$(curl -fsS http://127.0.0.1:8000/)
script=$(grep -o '/app/assets/[^"]*\.js' <<< "$page")
curl -fsS -o /dev/null "http://127.0.0.1:8000$script"

docker compose restart app
ready
[ "$(me)" = "Keep me" ]

docker compose exec -T db pg_dump -U vatra vatra > vatra.sql
docker compose down -v
docker compose up -d --wait db
docker compose exec -T db psql -q -v ON_ERROR_STOP=1 -U vatra vatra < vatra.sql
docker compose up -d --build
ready
[ "$(me)" = "Keep me" ]

actors=$(docker compose exec -T -u www-data app php bin/console app:actors)
grep -q Owner <<< "$actors"
echo "The server works, and comes back from a backup."
