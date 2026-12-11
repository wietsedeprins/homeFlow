# HomeFlow - local Docker commands. Run `make help` for an overview.
# Requires only Docker (Docker Desktop or OrbStack on macOS).

export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)

COMPOSE := docker compose
RUN     := $(COMPOSE) run --rm --no-deps app
EXEC    := $(COMPOSE) exec app

.DEFAULT_GOAL := help
.PHONY: help setup up down restart logs ps shell dev test check fresh demo destroy env-check marketing

help: ## Toon alle commando's
	@grep -E '^[a-z-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  make %-10s %s\n", $$1, $$2}'

setup: ## Eerste installatie: images bouwen, dependencies, .env, database, frontend
	@test -f .env || cp .env.example .env
	@$(MAKE) --no-print-directory env-check
	$(COMPOSE) build
	$(COMPOSE) up -d pgsql redis
	$(RUN) composer install --no-interaction
	$(RUN) sh -c "grep -q '^APP_KEY=.\+' .env || php artisan key:generate --ansi"
	$(RUN) npm ci
	$(RUN) npm run build
	$(COMPOSE) run --rm app php artisan migrate --force
	$(COMPOSE) up -d
	$(COMPOSE) restart queue scheduler
	@echo ""
	@echo "HomeFlow draait op http://localhost:$${APP_PORT:-8000}"

env-check: # Inside Docker, database and Redis are reached by service name, not 127.0.0.1
	@if grep -Eq '^(DB_HOST|REDIS_HOST)=(127\.0\.0\.1|localhost)$$' .env; then \
		echo ""; \
		echo "Je .env verwijst nog naar 127.0.0.1. In Docker moet dat de servicenaam zijn:"; \
		echo "  DB_HOST=pgsql"; \
		echo "  REDIS_HOST=redis"; \
		echo "Pas .env aan (of verwijder .env om hem opnieuw te laten aanmaken) en probeer opnieuw."; \
		echo ""; \
		exit 1; \
	fi
	@if ! grep -q '^MAIL_HOST=mailpit$$' .env; then \
		echo "Let op: mail gaat niet naar Mailpit. Zet in .env: MAIL_MAILER=smtp, MAIL_HOST=mailpit, MAIL_PORT=1025"; \
	fi

up: env-check ## Start de omgeving
	$(COMPOSE) up -d
	@echo "HomeFlow draait op http://localhost:$${APP_PORT:-8000}"

down: ## Stop de omgeving (data blijft bewaard)
	$(COMPOSE) --profile dev down
	@# Vite leaves public/hot behind when stopped in Docker; the app would then load assets from a dead dev server.
	@rm -f public/hot

restart: down up ## Herstart de omgeving

logs: ## Volg de logs van alle containers
	$(COMPOSE) logs -f

ps: ## Toon de status van de containers
	$(COMPOSE) ps

shell: ## Open een shell in de app-container
	$(EXEC) bash

dev: ## Start ook de Vite-devserver met hot reload
	$(COMPOSE) --profile dev up -d
	@echo "Vite draait; wijzigingen in resources/js worden direct zichtbaar."

test: ## Draai de PHP-tests (Pest)
	$(EXEC) php artisan test

check: ## Draai alle controles uit CI
	$(EXEC) vendor/bin/pint --test
	$(EXEC) composer run analyse -- --no-progress
	$(EXEC) php artisan test
	$(EXEC) npm run typecheck
	$(EXEC) npm run lint
	$(EXEC) npm run format:check
	$(EXEC) npm run build

fresh: ## Database leegmaken en migrations opnieuw draaien (lokale data weg)
	$(EXEC) php artisan migrate:fresh

demo: ## Database leegmaken en vullen met demogebruikers (wachtwoord: password)
	$(EXEC) php artisan migrate:fresh --seed

destroy: ## Alles verwijderen, ook database- en Redis-volumes (lokale data weg)
	$(COMPOSE) --profile dev down -v
	@rm -f public/hot

marketing: ## Start de marketingsite (ADR 0018) op http://localhost:5174
	docker run --rm -it --user $(HOST_UID):$(HOST_GID) -e HOME=/tmp \
		-e VITE_APP_URL=http://localhost:$${APP_PORT:-8000} \
		-v "$(CURDIR)/marketing:/site" -w /site -p 127.0.0.1:5174:5174 \
		node:22-trixie-slim sh -c "npm ci --no-audit --no-fund && npm run dev -- --host 0.0.0.0 --port 5174 --strictPort"

