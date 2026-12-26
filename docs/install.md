# Install

Vatra needs PHP 8.3+ with a few common extensions, and Composer for the first start. If something is missing, `./start` says what, in one line of JSON.

## Ubuntu 24.04, Debian 13 and newer

```sh
sudo apt install -y git curl unzip php-cli php-sqlite3 php-xml php-mbstring composer
```

## An older system, or no root access

**A static PHP build.** It is a single file that needs no installation and does not touch the system PHP. Ready builds are linked from [StaticPHP](https://github.com/crazywhalecc/static-php-cli). Put its directory first in `PATH`, so that both `./start` and Composer use it. For example, on Linux x86_64:

```sh
mkdir -p ~/php84
curl -fsSL https://dl.static-php.dev/static-php-cli/common/php-8.4.23-cli-linux-x86_64.tar.gz | tar -xz -C ~/php84
export PATH="$HOME/php84:$PATH"
php -v
```

## Docker only

`make start` runs everything in containers. This is the way to try Vatra and to work on its code. For a team take the [permanent setup](server.md).

## Run it in the background

```sh
./start > access.json 2> vatra.log &
until curl -fs http://127.0.0.1:8000/api/v1/health; do sleep 1; done
cat access.json
```

The first time the answer is

```json
{"status":"created","api":"http://127.0.0.1:8000/api/v1","actor":{"id":"…","name":"Owner"},"workspace":{"id":"…","name":"Main"},"token":"vatra_…"}
```

The token is shown once, only its hash is stored. On the next start the status is `ready` and there is no token. If something went wrong, it is `failed`, with a `code` and a `detail`.

`ACTOR_NAME=Zoë ./start` names the first participant. The other settings are at the top of `start`.

## Update

```sh
git pull
```

Then stop `./start` and run it again, with Docker it is `make update`. The packages and the database follow, accounts and tokens stay. Until the restart the server runs a mix of old and new code, so do not leave it like that.

## A lost token

Whoever has access to the server issues a new one, and the participant stays the same:

```sh
php backend/bin/console app:actors
php backend/bin/console app:token <actor id>
```
