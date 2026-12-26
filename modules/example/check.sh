#!/usr/bin/env bash
# Runs the example against a Vatra that has just been started: bash check.sh <access.json>
set -euo pipefail
api=$(jq -r .api "$1"); token=$(jq -r .token "$1"); workspace=$(jq -r .workspace.id "$1")
call() { curl -fsS -X "$1" "$api$2" -H "Authorization: Bearer $token" ${3:+-d "$3"}; }
cd "$(dirname "$0")"
rm -f example.json

project=$(call POST "/workspaces/$workspace/projects" '{"key":"MOD","name":"Module"}' | jq -r .id)
role=$(call GET "/projects/$project/roles" | jq -r '.items[]|select(.name=="Contributor").id')
code=$(call POST "/workspaces/$workspace/invitations" "{\"project_id\":\"$project\",\"role_ids\":[\"$role\"]}" | jq -r .code)
comments() { call GET "/tasks/$1/comments" | jq '.items|length'; }
new() { call POST "/projects/$project/tasks" "$1" | jq -r .id; }
wait_for() { for _ in $(seq 40); do [ "$(comments "$1")" = 1 ] && return; sleep .5; done; echo "No comment on $1"; exit 1; }

php example.php "${api%/api/v1}" "$code" & module=$!
trap 'kill $module 2>/dev/null || true; rm -f example.json' EXIT
for _ in $(seq 40); do [ -f example.json ] && jq -e ".seen[\"$project\"]" example.json >/dev/null && break; sleep .5; done
described=$(new '{"title":"Clear","description":"Done when it works"}')
wait_for "$(new '{"title":"Vague"}')"
[ "$(comments "$described")" = 0 ]

# While it is down, nothing is lost, and nothing is said twice.
kill $module; wait $module 2>/dev/null || true
missed=$(new '{"title":"Missed"}')
php example.php "${api%/api/v1}" & module=$!
wait_for "$missed"
sleep 4
[ "$(comments "$missed")" = 1 ]
echo "The example works."
