#!/usr/bin/env bash
# Works in Vatra as a local agent does: from a clone, by commands, without a server. Uses a database and a home of its own.
set -euo pipefail
cd "$(dirname "$0")/../.."
dir=$(mktemp -d); trap 'rm -rf "$dir"' EXIT
export FILES_DIR="$dir/files" DATABASE_URL="sqlite:///$dir/vatra.db" ACTOR_NAME=Ada
unset VATRA_TOKEN
as() { local who=$1; shift; VATRA_HOME="$dir/$who" ./vatra "$@"; }
is() { [ "$1" = "$2" ] || { echo "FAILED: $3: expected '$1', got '$2'"; exit 1; }; }
exits() { local want=$1 code=0; shift; "$@" > "$dir/out" 2> "$dir/err" || code=$?; is "$want" "$code" "exit code of $*"; }

# Two at once on a clean machine, and only one participant appears
as ada who_am_i > "$dir/a" & as ada who_am_i > "$dir/b"; wait
is Ada "$(jq -r .name "$dir/a")" "the first run needs no questions"
is "$(cat "$dir/a")" "$(cat "$dir/b")" "and the second one is the same participant"
is 600 "$(stat -c %a "$dir/ada/token" 2>/dev/null || stat -f %Lp "$dir/ada/token")" "nobody else reads the token"

as ada help | grep -q create_task
as ada help create-task | grep -q '(required)'
workspace=$(as ada GET /workspaces | jq -r '.items[0].id')
as ada POST "/workspaces/$workspace/projects" key=WEB name=Website > /dev/null
exits 1 as ada POST "/workspaces/$workspace/projects" key=WEB name=Twice
is project_key_taken "$(jq -r .code "$dir/out")" "a refusal is JSON too"

# Work: keys instead of ids, numbers, lists, long texts
is WEB-1 "$(as ada create_task project_id=WEB title='Write the docs' fields.priority=High fields.estimate=2.5 'fields.tags=["a","b"]' | jq -r .key)" "a task"
printf 'Line one\nLine "two" = fine\n' | as ada add_comment task_id=WEB-1 body=- > "$dir/out"
is $'Line one\nLine "two" = fine' "$(jq -r .body "$dir/out")" "a long text comes from the input as it is"
is '2.5 High a,b' "$(as ada get_task task_id=WEB-1 | jq -r '.task.fields|"\(.estimate) \(.priority) \(.tags|join(","))"')" "values keep their kinds"
is WEB-1 "$(as ada list-tasks project_id=WEB 'fields={"estimate":{"from":2}}' limit=5 | jq -r '.items[].key')" "filters"

# Someone else on the same machine
project=$(as ada list_projects | jq -r '.items[0].id')
role=$(as ada get_project_settings project_id=WEB what=roles | jq -r '.items[]|select(.name=="Contributor").id')
owner_role=$(as ada get_project_settings project_id=WEB what=roles | jq -r '.items[]|select(.name=="Owner").id')
code=$(as ada POST "/workspaces/$workspace/invitations" project_id="$project" "role_ids=[\"$role\"]" | jq -r .code)
exits 1 as bob who_am_i
is no_token "$(jq -r .code "$dir/out")" "a stranger is told how to come in"
is WEB "$(as bob join "$code" name=Bob | jq -r .project)" "comes in by an invitation"
is Ada "$(as ada who_am_i | jq -r .name)" "and does not take the place of the first"

# Waiting wakes up by itself
as ada mark_as_read ids="$(as ada check_inbox | jq -r '[.items[].id]|join(",")')" >/dev/null 2>&1 || true
exits 4 as ada wait 1; is 0 "$(jq '.items|length' "$dir/out")" "nobody has come, and it does not wait forever"
for wrong in abc -1 1.5; do exits 1 as ada wait $wrong; done
as ada wait 30 > "$dir/woken" & sleep 2
as bob add_comment task_id=WEB-1 body='Ready' mentions="$(as ada who_am_i | jq -r .id)" >/dev/null
wait; is mentioned "$(jq -r '.items[0].reason' "$dir/woken")" "someone has called"

# Rules hold here too
as ada POST "/projects/$project/rules" name=Review effect=approval approver_role_id="$owner_role" "by_role_ids=[\"$role\"]" 'becomes={"status_class":"done"}' >/dev/null
done_id=$(as bob get_project_settings project_id=WEB what=statuses | jq -r '.items[]|select(.class=="done").id')
exits 3 as bob update_task task_id=WEB-1 version=1 status_id="$done_id" note='Look please'
grep -q 'NOT DONE YET' "$dir/err"
approval=$(as ada list_approvals waiting_for=me | jq -r '.items[0].id')
as ada answer_approval approval_id="$approval" answer=approve >/dev/null
is done "$(as bob get_task task_id=WEB-1 | jq -r .task.status.class)" "after the word it happens"

# Files, said from where one stands
printf 'Привет' > "$dir/note.txt"
root=$PWD
file=$(cd "$dir" && VATRA_HOME="$dir/bob" "$root/vatra" attach task_id=WEB-1 file=note.txt | jq -r .id)
is Привет "$(as ada GET "/attachments/$file/content")" "a file comes back"
exits 1 as ada attach task_id=WEB-1 file=nowhere; is file_not_found "$(jq -r .code "$dir/out")" "a file that is not there"

# Mistakes
exits 1 as ada fly; is unknown_command "$(jq -r .code "$dir/out")" "an unknown command"
exits 1 as ada get_task WEB-1; is invalid_argument "$(jq -r .code "$dir/out")" "a value without a name"
VATRA_TOKEN=vatra_wrong exits 1 as ada who_am_i; is unauthorized "$(jq -r .code "$dir/out")" "a wrong token"

# Many at once
for i in 1 2 3 4 5 6; do as ada create_task project_id=WEB title="Task $i" >/dev/null & done; wait
is 7 "$(as ada list_tasks project_id=WEB | jq '.items|length')" "nobody is lost in a crowd"
echo "The command line works."
