# =====================================================================
# Symfony + FrankenPHP + PostgreSQL + Redis — project Makefile
# =====================================================================

# ----- Configuration --------------------------------------------------
# Match the dev container user to the host user (writable bind mounts).
export UID          ?= $(shell id -u)
export GID          ?= $(shell id -g)

COMPOSE             = docker compose
COMPOSE_BASE        = -f docker-compose.yml
COMPOSE_DEV         = $(COMPOSE_BASE) -f docker-compose.dev.yml --env-file .env --env-file .env.dev
# Load .env.prod.local (git-ignored secrets) last, if it exists.
PROD_LOCAL          = $(wildcard .env.prod.local)
COMPOSE_PROD        = $(COMPOSE_BASE) -f docker-compose.prod.yml --env-file .env --env-file .env.prod $(if $(PROD_LOCAL),--env-file .env.prod.local,)

# Default environment for the generic targets (up/down/logs/...).
DC                  = $(COMPOSE) $(COMPOSE_DEV)

APP                 = $(DC) exec app
APP_RUN             = $(DC) run --rm app
PHP                 = $(APP) php
COMPOSER            = $(APP) composer
CONSOLE             = $(PHP) bin/console

# Pretty output
GREEN  = \033[0;32m
YELLOW = \033[0;33m
NC     = \033[0m

.DEFAULT_GOAL := help
.PHONY: help dev prod build up start down stop restart logs bash shell \
        composer composer-install cache-clear migrations doctrine-migrate \
        tools-install phpstan phpcsfixer phpcsfixer-fix test db-wait

## ---------------------------------------------------------------------
## Help
## ---------------------------------------------------------------------
help: ## Show this help
	@grep -E '^[a-zA-Z0-9_-]+:.*?## .*$$' $(MAKEFILE_LIST) \
		| sort \
		| awk 'BEGIN {FS = ":.*?## "}; {printf "  $(GREEN)%-18s$(NC) %s\n", $$1, $$2}'

## ---------------------------------------------------------------------
## Environments
## ---------------------------------------------------------------------
dev: build up composer-install cache-clear migrations ## Bootstrap & start the full DEV stack
	@printf "$(GREEN)Dev stack ready → http://localhost:$${HTTP_PORT:-8080}  (Mailpit: http://localhost:$${MAILPIT_UI_PORT:-8025})$(NC)\n"

prod: ## Build & start the PROD stack (detached)
	$(COMPOSE) $(COMPOSE_PROD) up -d --build
	@printf "$(GREEN)Prod stack started.$(NC)\n"

## ---------------------------------------------------------------------
## Lifecycle (DEV by default)
## ---------------------------------------------------------------------
build: ## Build/rebuild the dev images
	$(DC) build

up: ## Start containers (detached)  [alias: start]
	$(DC) up -d --remove-orphans
start: up

down: ## Stop and remove containers  [alias: stop]
	$(DC) down --remove-orphans
stop: down

restart: down up ## Restart the stack

logs: ## Tail logs (all services)
	$(DC) logs -f --tail=100

bash: ## Open a shell in the app container  [alias: shell]
	$(APP) bash
shell: bash

## ---------------------------------------------------------------------
## Composer / Symfony
## ---------------------------------------------------------------------
composer: ## Run a composer command, e.g. make composer cmd="require foo/bar"
	$(COMPOSER) $(cmd)

composer-install: ## Install PHP dependencies (dev)
	$(COMPOSER) install --no-interaction --prefer-dist

cache-clear: ## Clear the Symfony cache
	$(CONSOLE) cache:clear

migrations: ## Run Doctrine migrations  [alias: doctrine-migrate]
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration
doctrine-migrate: migrations

## ---------------------------------------------------------------------
## Quality tooling (DEV only)
## ---------------------------------------------------------------------
tools-install: ## Install PHPStan + PHP-CS-Fixer as dev dependencies
	$(COMPOSER) require --dev --no-interaction \
		phpstan/phpstan phpstan/extension-installer phpstan/phpstan-symfony \
		friendsofphp/php-cs-fixer

phpstan: ## Run static analysis
	$(PHP) vendor/bin/phpstan analyse --memory-limit=512M

phpcsfixer: ## Check coding standards (dry-run, no changes)
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff --verbose

phpcsfixer-fix: ## Fix coding standards
	$(PHP) vendor/bin/php-cs-fixer fix --verbose

test: ## Run the test suite
	$(APP) ./bin/phpunit
