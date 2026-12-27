# Development in Docker. Run `make` to see all commands.
# No Docker? Use ./start, it needs only PHP and Composer.

SHELL := bash
.SHELLFLAGS := -eu -o pipefail -c
.DEFAULT_GOAL := help
MAKEFLAGS += --no-print-directory

PORT ?= 8000
export PORT
# Files created in the containers belong to you, not to root.
export DEV_UID := $(shell id -u)
export DEV_GID := $(shell id -g)

COMPOSE := docker compose -f compose.dev.yaml
# Without a terminal (CI, agents) Docker must not ask for one.
RUN = $(COMPOSE) --progress quiet run --rm $$([ -t 0 ] && [ -t 1 ] || echo -T)
PG_URL := postgresql://postgres:vatra@db:5432/vatra_test?serverVersion=17&charset=utf8
URL = http://127.0.0.1:$(PORT)

.PHONY: help board board-dev start stop restart status logs token urls reset clean build \
	files image install update packages composer console export migrate migration shell db-shell \
	test test-sqlite test-pgsql audit check

##@ Run
start: install ## Start Vatra in the background (another port: make start PORT=8080)
	@$(COMPOSE) up -d --wait app
	@$(MAKE) token urls

stop: ## Stop Vatra, data stays
	@$(COMPOSE) stop

restart: stop start ## Stop and start again

update: ## Get the newest version and start it, data stays
	@git pull --ff-only
	@$(MAKE) restart

status: ## Show the containers
	@$(COMPOSE) ps

logs: ## Follow the server log (Ctrl+C to leave)
	@$(COMPOSE) logs -f app

token: ## Show the first token, if this container created it
	@$(COMPOSE) logs --no-log-prefix app 2>/dev/null | grep -o '"token":"[^"]*"' | tail -1 | cut -d'"' -f4 | sed 's/^/Token: /' | grep . \
		|| echo "Token: already issued and stored only as a hash. For a new one on a clean database: make reset start"

urls: ## Show the addresses
	@echo "Board:  $(URL)"
	@echo "API:    $(URL)/api/v1"
	@echo "Health: $(URL)/api/v1/health"

##@ Tests
test: test-sqlite test-pgsql ## Run all tests on both databases (one test: make test filter=ActorTest)

test-sqlite: install ## Run the tests on SQLite
	@echo "== SQLite"
	@$(RUN) php vendor/bin/phpunit $(if $(filter),--filter "$(filter)")

test-pgsql: install ## Run the tests on PostgreSQL
	@echo "== PostgreSQL"
	@$(COMPOSE) up -d --wait db
	@$(RUN) -e DATABASE_URL="$(PG_URL)" php vendor/bin/phpunit $(if $(filter),--filter "$(filter)")

audit: install ## Check the packages for known vulnerabilities
	@$(RUN) php composer audit

check: install ## Everything to run before a commit
	@$(RUN) php composer validate --strict
	@$(MAKE) audit test

##@ Code
files:
	@[ -f backend/composer.json ] || { echo "backend/composer.json is missing: the project files are incomplete. Restore them from git or unpack the archive again."; exit 1; }

image: files
	@docker image inspect vatra-dev-php >/dev/null 2>&1 || { echo "First run: building the image, this takes a few minutes."; $(COMPOSE) build php; }

install: image ## Install packages, if they are missing or composer.lock has changed
	@if [ ! -f backend/vendor/bin/phpunit ] || [ backend/composer.lock -nt backend/vendor/composer/installed.json ]; then \
		$(RUN) php composer install --no-interaction --no-progress && touch backend/vendor/composer/installed.json; \
	fi

packages: image ## Update packages within the allowed versions
	@$(RUN) php composer update --no-interaction --no-progress

composer: image ## Run Composer (make composer cmd="require vendor/package")
	@$(RUN) php composer $(cmd)

console: install ## Run a Symfony command (make console cmd="debug:router")
	@$(RUN) php bin/console $(cmd)

migrate: install ## Apply the migrations
	@$(RUN) php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

migration: install ## Create an empty migration
	@$(RUN) php bin/console doctrine:migrations:generate

shell: image ## Open a shell in the container
	@$(RUN) php bash

db-shell: ## Open psql in the test database
	@$(COMPOSE) up -d --wait db
	@$(COMPOSE) exec db psql -U postgres vatra_test

##@ Board
board: ## Build the web board after a change in frontend/
	@docker run --rm --init -u $(DEV_UID):$(DEV_GID) -e HOME=/tmp -v $(CURDIR):/app -w /app/frontend node:22 sh -c 'npm ci --no-fund --no-audit && npm run build'

board-dev: ## Work on the board with instant updates, Vatra must be running (make start)
	@docker run --rm --init -it --network host -u $(DEV_UID):$(DEV_GID) -e HOME=/tmp -e VATRA=$(URL) -v $(CURDIR):/app -w /app/frontend node:22 sh -c 'npm ci --no-fund --no-audit && npm run dev'

##@ Cleanup
build: ## Rebuild the image, for example after a new PHP release
	@$(COMPOSE) build --pull php

clean: ## Remove the containers and the cache, data stays
	@$(COMPOSE) down --remove-orphans
	@rm -rf backend/var/cache backend/var/phpunit backend/var/test.db*

export: install ## Write everything into vatra.jsonl, to move to another server
	@$(RUN) php bin/console app:export > vatra.jsonl && echo "vatra.jsonl is ready, see docs/server.md"

reset: ## Delete the local database and start from zero (asks first; yes=1 skips the question)
	@if [ "$(yes)" != "1" ]; then \
		read -r -p "This deletes the local database backend/var/vatra.db and the files of tasks. Continue? [y/N] " answer; \
		[[ "$$answer" == [yY] ]] || { echo "Nothing was deleted."; exit 1; }; \
	fi
	@$(MAKE) clean
	@rm -rf backend/var/vatra.db* backend/var/files backend/var/cli backend/var/cli.version
	@echo "Clean. Run: make start"

help: ## Show this help
	@awk 'BEGIN {FS = ":.*## "} \
		/^##@/ {printf "\n\033[1m%s\033[0m\n", substr($$0, 5)} \
		/^[a-z-]+:.*## / {printf "  \033[36m%-12s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)
