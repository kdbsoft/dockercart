ifneq (,$(wildcard .env))
include .env
export
endif

# Optional overrides for `make transfer` (exported verbatim, no shell interpolation).
export FORCE TRANSPORT DOMAIN HTTP_PORT HTTPS_PORT MODE PROJECT CERTRESOLVER EMAIL ENV_SET

# `make transfer user@host:/path` passes the destination as a make goal, not
# as a variable; accept both that and `TARGET=user@host:/path`.
TARGET ?= $(firstword $(filter-out transfer,$(MAKECMDGOALS)))

.PHONY: help migrate update start stop ftp logs logs-follow shell mariadb backup restore transfer backup-s3 dump-init clean restart image-prune scheduler-logs scheduler-restart scheduler-reload scheduler-shell scheduler-status logrotate-install doctor lint lint-syntax lint-tests phpstan phpstan-strict cs-fixer lint-shell lint-migrations lint-compose lint-hygiene

### Convenience variables
# Base compose file used by commands that don't need to match the running mode
# (e.g. migrate, mariadb, shell — single service, base file is always present).
COMPOSE := docker compose -f docker-compose.yml

# Active compose file set: when the stack was started via start.sh (or a `make`
# mode target), the chosen -f files are recorded in .env as
# DOCKERCART_COMPOSE_FILES (space-separated filenames). If present, restart/stop
# reconstruct the exact same mode (Traefik + SSL overrides) instead of falling
# back to standalone HTTP.
ifeq ($(DOCKERCART_COMPOSE_FILES),)
ACTIVE_COMPOSE := $(COMPOSE)
else
ACTIVE_COMPOSE_FILES := $(foreach f,$(DOCKERCART_COMPOSE_FILES),-f $(f))
ACTIVE_COMPOSE := docker compose $(ACTIVE_COMPOSE_FILES)
endif

# Local DB dumps kept by `make backup`. Counted, not date-based, so the newest
# dump always survives: `make restore` picks `ls -t backups/*.sql | head -1`,
# which rotation never touches. Local dumps are a rollback convenience, not the
# backup strategy — that is `backup-s3` with BACKUP_S3_RETENTION_DAYS.
BACKUP_KEEP ?= 5

help: ## Show this help
	@echo ""
	@echo "DockerCart - Docker Compose Stack"
	@echo ""
	@grep -hE '^[a-zA-Z0-9_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-20s\033[0m %s\n", $$1, $$2}'
	@echo ""
	@echo "Start (interactive mode picker; remembers last choice in .env; pass flags via ARGS for non-interactive runs):"
	@echo "  make start                       Pick a mode from the menu (Standalone/Traefik x none/self-signed/LE);"
	@echo "                                    Enter alone reuses the last remembered mode"
	@echo "  make start ARGS=\"--traefik --le\"   Same as start.sh flags (no prompt; for CI/scripts)"
	@echo ""
	@echo "Other commands:"
	@echo "  make ftp          Attach optional FTP server (chrooted to ./upload/image)"
	@echo "  make stop         Stop containers (reconstructs the active mode from .env)"
	@echo "  make restart      Restart containers"
	@echo "  make logs         Show logs"
	@echo "  make shell        Bash into app container"
	@echo "  make mariadb      Open MariaDB CLI"
	@echo "  make backup       Dump DB to ./backups/ (keeps the newest BACKUP_KEEP, default 5)"
	@echo "  make transfer     Copy the whole project + DB to another server (user@host:/path or TARGET=...)"
	@echo "  make test         Run the webhook/test suite (no DB needed)"
	@echo "  make lint         Run every CI gate locally (syntax, tests, phpstan x2, cs-fixer, shell, migrations, compose)"
	@echo "  make doctor       Read-only diagnostics: health checks + Traefik ACME resolver preflight"
	@echo ""
	@echo "See README.md for full documentation."

test: ## Run the dependency-free test suite (php tools/tests/run.php)
	@php tools/tests/run.php

### Code quality — mirrors .github/workflows/Lint.yml job by job
# CI runs the gates as separate parallel jobs, so a finding in one of them only
# ever showed up on GitHub. `make lint` runs all of them here and reports every
# failure at once (no fail-fast) instead of stopping at the first one. Keep the
# target list and the CI job list in step — a gate that is not in `lint` is a
# gate nobody runs before pushing.

PHPSTAN := ./storage/vendor/bin/phpstan
CS_FIXER := ./storage/vendor/bin/php-cs-fixer

lint: ## Run every CI check locally (syntax, tests, phpstan x2, cs-fixer, shell, migrations, compose)
	@fail=""; \
	for t in lint-syntax lint-tests phpstan phpstan-strict cs-fixer lint-shell lint-migrations lint-compose lint-hygiene; do \
		printf '\n\033[36m=== %s ===\033[0m\n' "$$t"; \
		$(MAKE) --no-print-directory "$$t" || fail="$$fail $$t"; \
	done; \
	if [ -n "$$fail" ]; then \
		printf '\n\033[31mFAILED:%s\033[0m\n' "$$fail"; \
		exit 1; \
	fi; \
	printf '\n\033[32mAll checks passed.\033[0m\n'

lint-syntax: ## CI "syntax": php -l over every PHP file (generated configs skipped)
	@out=$$(find upload -type f -name "*.php" ! -path 'upload/config.php' \
		! -path 'upload/admin/config.php' ! -path 'upload/api/config.php' -print0 \
		| xargs -0 -P4 php -l -n 2>&1); rc=$$?; \
	if [ $$rc -ne 0 ]; then printf '%s\n' "$$out" | grep -v '^No syntax errors detected' ; exit $$rc; fi; \
	echo "PHP syntax OK ($$(printf '%s\n' "$$out" | grep -c '^No syntax errors detected') files)"

lint-tests: ## CI "tests": the suite summarised to one line on success (make test prints every case)
	@log=$$(mktemp); \
	if $(MAKE) --no-print-directory test > "$$log" 2>&1; then \
		tail -n 1 "$$log"; \
	else \
		tail -n 40 "$$log"; rm -f "$$log"; exit 1; \
	fi; \
	rm -f "$$log"

phpstan: ## CI "phpstan": level 1 over ./upload/ (phpstan.neon)
	@test -x $(PHPSTAN) || { echo "$(PHPSTAN) missing — run 'composer install'"; exit 1; }
	@$(PHPSTAN) analyze -a ./storage/vendor/autoload.php --no-progress --memory-limit=512M

phpstan-strict: ## CI "phpstan-strict": level 4 over the namespaced libs (phpstan.dockercart.neon)
	@test -x $(PHPSTAN) || { echo "$(PHPSTAN) missing — run 'composer install'"; exit 1; }
	@$(PHPSTAN) analyze -a ./storage/vendor/autoload.php -c phpstan.dockercart.neon --no-progress --memory-limit=512M

cs-fixer: ## CI "cs-fixer": PHP-CS-Fixer dry run (fails on fixable files)
	@test -x $(CS_FIXER) || { echo "$(CS_FIXER) missing — run 'composer install'"; exit 1; }
	@# CI reports style as warnings (cs2pr --graceful-warnings) and stays green;
	@# here it is an error, so the fix happens before the push, not after.
	@$(CS_FIXER) fix --dry-run --diff

lint-shell: ## CI "deploy-config": bash -n (+ shellcheck when installed) over the deploy scripts
	@set -e; \
	for f in docker/entrypoint.sh docker/manticore/entrypoint.sh docker/mysql/init.sh \
	         docker/mysql/install-indexes.sh scripts/*.sh start.sh update.sh health-check.sh \
	         install-backup-cron.sh setup-letsencrypt.sh; do \
		[ -f "$$f" ] || continue; \
		bash -n "$$f"; \
	done; \
	echo "bash -n OK"
	@if command -v shellcheck >/dev/null 2>&1; then \
		shellcheck -x docker/entrypoint.sh docker/manticore/entrypoint.sh \
			docker/mysql/init.sh scripts/run-migrations.sh scripts/traefik-resolver.sh scripts/transfer.sh \
			start.sh update.sh health-check.sh install-backup-cron.sh scripts/domain-check.sh && echo "shellcheck OK"; \
	else \
		echo "SKIP shellcheck (not installed)"; \
	fi

lint-migrations: ## CI "migration-smoke": migrations idempotent + utf8mb4, data migrations lint
	@fail=0; \
	for f in docker/mysql/migrations/*.sql; do \
		[ -e "$$f" ] || continue; \
		if grep -qiE '^\s*CREATE\s+TABLE' "$$f" && ! grep -qiE 'CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS' "$$f"; then \
			echo "NOT IDEMPOTENT (missing IF NOT EXISTS): $$f"; fail=1; \
		fi; \
		if grep -qiE '^\s*ADD\s+(COLUMN|INDEX|KEY|CONSTRAINT)' "$$f" && ! grep -qiE 'ADD\s+(COLUMN|INDEX|KEY|CONSTRAINT)\s+IF\s+NOT\s+EXISTS' "$$f"; then \
			echo "NOT IDEMPOTENT (missing IF NOT EXISTS): $$f"; fail=1; \
		fi; \
		if grep -qiE '^\s*CREATE\s+TABLE' "$$f" && ! grep -qi 'utf8mb4_unicode_ci' "$$f"; then \
			echo "MISSING CHARSET utf8mb4_unicode_ci: $$f"; fail=1; \
		fi; \
	done; \
	for f in docker/mysql/migrations/*.php; do \
		[ -e "$$f" ] || continue; \
		php -l -n "$$f" > /dev/null || fail=1; \
	done; \
	[ $$fail -eq 0 ] && echo "migrations OK" || exit 1

lint-compose: ## CI "deploy-config": docker compose config for every mode file set
	@if ! command -v docker >/dev/null 2>&1; then echo "SKIP docker compose (docker not installed)"; exit 0; fi; \
	set -e; \
	for files in '-f docker-compose.yml' \
	             '-f docker-compose.traefik.yml' \
	             '-f docker-compose.traefik.yml -f docker-compose.traefik.ssl.yml' \
	             '-f docker-compose.traefik.yml -f docker-compose.traefik.le.yml' \
	             '-f docker-compose.yml -f docker-compose.ssl.yml' \
	             '-f docker-compose.yml -f docker-compose.le.yml' \
	             '-f docker-compose.yml -f docker-compose.mariadb-port.yml'; do \
		docker compose $$files config --quiet; \
	done; \
	echo "compose validation OK"

lint-hygiene: ## CI "deploy-config": no dumps/backups tracked, strict-gate files present
	@if git ls-files | grep -E '(\.bak(\..*)?$$|\.sql\.bak|init\.sql\.bak)'; then \
		echo "Tracked backup/dump files found — remove them from git"; exit 1; \
	fi; \
	test -f phpstan.dockercart.neon; \
	test -f phpstan.dockercart-baseline.neon; \
	echo "hygiene OK"

migrate: ## Apply tracked SQL migrations from docker/mysql/migrations (idempotent)
	@echo "Applying tracked SQL migrations from docker/mysql/migrations/..."
	@$(ACTIVE_COMPOSE) exec -T apache bash /var/www/dc-scripts/run-migrations.sh || { \
		echo "Migration runner failed (DB not ready or apache not running?)."; exit 1; }

update: ## Pull code changes and apply migrations via update.sh
	@./update.sh

start: ## Start the stack. Interactively pick a mode, or pass start.sh flags via ARGS="..."
	@if [ -n "$(ARGS)" ]; then \
		./start.sh $(ARGS); \
	elif [ ! -t 0 ]; then \
		echo "Non-interactive: starting standalone HTTP (use ARGS=... to choose a mode)."; \
		./start.sh; \
	else \
		last_mode="$(DOCKERCART_LAST_START_MODE)"; \
		[ -z "$$last_mode" ] && last_mode=1; \
		printf '\n%s\n' "Select start mode:"; \
		printf '  1) Standalone HTTP (default)          nginx -> apache, plain HTTP\n'; \
		printf '  2) Standalone HTTPS (self-signed)     dev/staging, self-signed cert\n'; \
		printf "  3) Standalone HTTPS (Let's Encrypt)   production, auto-renew (needs a public DOCKERCART_DOMAIN)\n"; \
		printf '  4) Traefik HTTP                       external Traefik reverse proxy\n'; \
		printf '  5) Traefik HTTPS (self-signed)\n'; \
		printf '  6) Traefik HTTPS (Let'"'"'s Encrypt)\n'; \
		printf 'Choice [%s] (Enter = last): ' "$$last_mode"; \
		read choice; \
		[ -z "$$choice" ] && choice="$$last_mode"; \
		case "$$choice" in \
			2) FLAGS="--ssl" ;; \
			3) FLAGS="--le" ;; \
			4) FLAGS="--traefik" ;; \
			5) FLAGS="--traefik --ssl" ;; \
			6) FLAGS="--traefik --le" ;; \
			*) FLAGS="" ;; \
		esac; \
		./start.sh $$FLAGS; \
		if grep -qE '^DOCKERCART_LAST_START_MODE=' .env 2>/dev/null; then \
			sed -i "s|^DOCKERCART_LAST_START_MODE=.*|DOCKERCART_LAST_START_MODE=$$choice|" .env; \
		else \
			printf '\n# Last chosen start mode (written by make start)\nDOCKERCART_LAST_START_MODE=%s\n' "$$choice" >> .env; \
		fi; \
	fi

ftp: ## Attach optional FTP server (chrooted to ./upload/image) to the running stack
	@docker compose --profile ftp up -d ftp
	@echo ""
	@echo "FTP enabled on port $${FTP_PORT:-21} (passive: $${FTP_PASV_MIN_PORT:-21100}-$${FTP_PASV_MAX_PORT:-21110})"
	@echo "User: $${FTP_USER:-images}"

stop: ## Stop containers without removing volumes
	@$(ACTIVE_COMPOSE) down || true

restart: ## Restart containers (rebuild + recreate) in the active mode, prune old images
	@$(ACTIVE_COMPOSE) up -d --build --force-recreate --remove-orphans
	@$(MAKE) --no-print-directory image-prune

# A rebuild under the same tag (`<project>_apache:latest`) leaves the previous
# image behind as an untagged `<none>` that nothing references any more —
# compose never removes it. `image prune` (dangling only) reclaims exactly those
# and never touches tagged images or images a container still uses, which is why
# it is safe to run unattended after every restart. Do NOT use
# `system prune -a` for this: it also deletes images that are merely not in use
# (e.g. the ftp/certbot profiles' images) and the whole build cache.
image-prune: ## Remove dangling images left behind by previous builds
	@docker image prune -f 2>/dev/null || podman image prune -f 2>/dev/null || true

logs: ## Show last 100 log lines
	@$(ACTIVE_COMPOSE) logs --tail=100

logs-follow: ## Follow logs in real time
	@$(ACTIVE_COMPOSE) logs -f

logrotate-install: ## Install host logrotate rule for nginx logs (docker/nginx/logs)
	@./scripts/install-nginx-logrotate.sh

doctor: ## Read-only diagnostics: health checks, Traefik ACME resolver, domain check
	@rc=0; ./health-check.sh || rc=1; \
	case " $(DOCKERCART_COMPOSE_FILES) " in \
		*traefik*) \
			( . ./scripts/traefik-resolver.sh; check_traefik_resolver "$${TRAEFIK_CERTRESOLVER:-letsencrypt}" ) || rc=1 ;; \
	esac; \
	./scripts/domain-check.sh || rc=1; \
	exit $$rc

retarget-check: ## Read-only: what still points at another host (after a domain move)
	@./scripts/domain-check.sh

shell: ## Open bash shell in the app container
	@$(ACTIVE_COMPOSE) exec apache bash

scheduler-logs: ## Show scheduler container logs
	@$(ACTIVE_COMPOSE) logs -f scheduler

scheduler-restart: ## Restart scheduler container
	@$(ACTIVE_COMPOSE) restart scheduler

scheduler-reload: ## Reload scheduler code without restart (SIGHUP)
	@echo "Sending SIGHUP to scheduler (code reload)..."
	@$(ACTIVE_COMPOSE) kill -s HUP scheduler

scheduler-shell: ## Open bash in scheduler container
	@$(ACTIVE_COMPOSE) exec scheduler bash

scheduler-status: ## Check scheduler health
	@$(ACTIVE_COMPOSE) exec scheduler pgrep -f dockercart_scheduler.php && echo "Scheduler: RUNNING" || echo "Scheduler: NOT RUNNING"

mariadb: ## Open MariaDB CLI
	@$(COMPOSE) exec -e MYSQL_PWD=$${MARIADB_PASSWORD:-dockercart_password} mariadb mariadb -u$${MARIADB_USER:-dockercart} $${MARIADB_DATABASE:-dockercart}

backup: ## Dump database to ./backups/ (keeps the newest 5, see BACKUP_KEEP)
	@mkdir -p backups
	@# A dump contains every customer record, order and (hashed) credential: keep
	@# it private to the operator. umask 077 -> 0600 for the file created by the
	@# shell redirection below; the chmod covers a pre-existing file of the same
	@# name in a re-run.
	@umask 077; $(ACTIVE_COMPOSE) exec -e MYSQL_PWD=$${MARIADB_PASSWORD:-dockercart_password} mariadb mariadb-dump -u$${MARIADB_USER:-dockercart} $${MARIADB_DATABASE:-dockercart} > backups/backup_$$(date +%Y%m%d_%H%M%S).sql
	@chmod 600 backups/backup_*.sql 2>/dev/null || true
	@# Rotation: only files this target creates (`backup_*.sql`), newest kept.
	@# Values coming from .env may carry quotes, so the count is sanitised.
	@KEEP=$$(printf '%s' '$(BACKUP_KEEP)' | tr -dc '0-9'); [ -n "$$KEEP" ] || KEEP=5; \
	ls -t backups/backup_*.sql 2>/dev/null | tail -n +$$((KEEP + 1)) | xargs -r rm -f; \
	echo "Backup created (kept: $$(ls -t backups/backup_*.sql 2>/dev/null | wc -l))"

restore: ## Restore from the latest dump in ./backups/
	@if [ -z "$$(ls -A backups/*.sql 2>/dev/null)" ]; then \
		echo "No backups found in ./backups/"; exit 1; \
	fi
	@LATEST=$$(ls -t backups/*.sql | head -1); \
	echo "Restoring $$LATEST"; \
	$(ACTIVE_COMPOSE) exec -T -e MYSQL_PWD=$${MARIADB_PASSWORD:-dockercart_password} mariadb mariadb -u$${MARIADB_USER:-dockercart} $${MARIADB_DATABASE:-dockercart} < $$LATEST
	@echo "Restored"

transfer: ## Copy the whole project + DB to another server over SSH (user@host:/path or TARGET=... DOMAIN=...)
	@if [ -z "$(TARGET)" ]; then \
		echo "Usage: make transfer user@host:/absolute/path [DOMAIN=... HTTP_PORT=... HTTPS_PORT=... MODE=...]"; \
		echo "   or: make transfer TARGET=user@host:/absolute/path [DOMAIN=... HTTP_PORT=... HTTPS_PORT=... MODE=...]"; \
		exit 1; \
	fi
	@./scripts/transfer.sh "$(TARGET)"

# The positional destination in `make transfer user@host:/path` is a make goal
# with no matching target. Consume it silently only for transfer; every other
# unknown target still fails with the usual make error.
%:
	@if [ "$(filter transfer,$(MAKECMDGOALS))" = "" ] || [ "$@" != "$(TARGET)" ]; then \
		echo "make: *** No rule to make target '$@'." >&2; \
		exit 2; \
	fi

backup-s3: ## Run S3 backup worker manually (one-shot; needs BACKUP_S3_* in .env)
	@COMPOSE_PROFILES=backup $(COMPOSE) run --rm --no-deps backup-worker

dump-init: ## Regenerate docker/mysql/init.sql from running MariaDB
	@mkdir -p docker/mysql
	@echo "Backing up existing docker/mysql/init.sql to docker/mysql/init.sql.bak.$$(date -u +%Y%m%dT%H%M%SZ)"
	@cp -a docker/mysql/init.sql docker/mysql/init.sql.bak.$$(date -u +%Y%m%dT%H%M%SZ) || true
	@TMP_FILE=$$(mktemp docker/mysql/init.sql.tmp.XXXXXX); \
	echo "Generating new dump (may take some time)..."; \
	if ! $(COMPOSE) exec -T -e MYSQL_PWD=$${MARIADB_PASSWORD:-dockercart_password} mariadb sh -c 'mariadb-dump -u"$${MARIADB_USER:-dockercart}" "$${MARIADB_DATABASE:-dockercart}" --single-transaction --quick --hex-blob --routines --triggers --events --default-character-set=utf8mb4' | sed -e 's/DEFINER=[^ ]*//g' | sed "s/,'config_encryption','[^']*'/,'config_encryption',''/g" | sed -E "/INSERT INTO .oc_user. VALUES/,/ALTER TABLE .oc_user. ENABLE KEYS/s/^(\(1,1,'[^']*',)'[^']*'/\1'PASSWORD_PLACEHOLDER'/" > $$TMP_FILE; then \
		rm -f $$TMP_FILE; \
		echo "Dump failed"; \
		exit 1; \
	elif [ $${PIPESTATUS[0]} -ne 0 ]; then \
		rm -f $$TMP_FILE; \
		echo "Dump failed (mariadb-dump exit code $${PIPESTATUS[0]})"; \
		exit 1; \
	fi; \
	mv $$TMP_FILE docker/mysql/init.sql; \
	echo "Dump written to docker/mysql/init.sql — review and commit when ready."

clean: ## DESTRUCTIVE: Stop containers, drop DB/search volumes, force re-setup
	@echo "WARNING: All database and search data will be lost, and the next"
	@echo "WARNING: 'make start' will re-run the setup wizard and ask for the"
	@echo "WARNING: seed mode (demo/clean) again."
	@read -p "Continue? (y/N): " confirm && [ "$$confirm" = "y" ] || exit 1
	# Tear down using the exact compose file set that is currently active
	# (Traefik/SSL overrides recorded in .env), so every service is stopped.
	@$(ACTIVE_COMPOSE) down -v || true
	# Named volumes survive `down -v` under podman-compose when the file set
	# differs, so drop them explicitly by project name. This guarantees a fresh
	# MariaDB data volume, which makes the seed/init script re-run on next start.
	@PROJECT="$${COMPOSE_PROJECT_NAME:-$(shell basename "$(shell pwd)")}"; \
	PROJECT="$$(echo "$$PROJECT" | tr '[:upper:]' '[:lower:]' | tr -c 'a-z0-9' '-' | tr -s '-' | sed -e 's/^-*//' -e 's/-*$$//' -e 's/^[0-9]*//')"; \
	[ -z "$$PROJECT" ] && PROJECT=dockercart; \
	for v in "$$PROJECT"_mariadb-data "$$PROJECT"_manticore-data; do \
		echo "Removing volume $$v..."; \
		docker volume rm "$$v" >/dev/null 2>&1 || true; \
	done
	# Removing the volume alone already makes start.sh re-run the wizard (no
	# database volume = installation). The explicit flag keeps that behaviour
	# independent of the volume name and also re-runs the flat-env validation
	# and the .env summary, without wiping the rest of the user's .env.
	@if [ -f .env ]; then \
		if grep -qE '^DOCKERCART_ENV_FORCE_WIZARD=' .env; then \
			sed -i 's|^DOCKERCART_ENV_FORCE_WIZARD=.*|DOCKERCART_ENV_FORCE_WIZARD=1|' .env; \
		else \
			printf '\n# Set by make clean so the next make start re-runs the wizard\nDOCKERCART_ENV_FORCE_WIZARD=1\n' >> .env; \
		fi; \
	fi
	@echo "Cleaned. Run 'make start' to re-install (the wizard asks for demo/clean again)."
