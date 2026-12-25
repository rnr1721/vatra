#!/bin/sh
# Prepares the database, prints the first credentials to the container log, then starts the server.
set -e
runuser -u www-data -- php bin/console app:setup --url "${PUBLIC_URL:-http://127.0.0.1:8000}" --name "${ACTOR_NAME:-Owner}"
exec "$@"
