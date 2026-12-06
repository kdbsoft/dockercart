#!/bin/bash
# DockerCart - Tracked SQL migration runner (shared by start.sh and update.sh)
#
# Applies every *.sql file in docker/mysql/migrations/ exactly once, recording
# applied filenames in the <prefix>schema_migrations table. A same-name .php
# file is an optional data migration, run immediately after its SQL file and
# tracked under its own filename. Idempotent on re-run: already-applied files
# are skipped. Migration files MUST be idempotent themselves (CREATE TABLE IF
# NOT EXISTS, ADD COLUMN IF NOT EXISTS) per AGENTS.md.
#
# Usage:
#   ./scripts/run-migrations.sh
#
# Reads DB_* (or MARIADB_*) and DB_PREFIX from the environment. Used inside the
# apache/entrypoint context (compose exec) and by host-side deploy scripts.

set -eu

SCRIPT_DIR="$(cd -- "$(dirname -- "$0")" && pwd)"
REPO_DIR="$(cd -- "$SCRIPT_DIR/.." && pwd)"

DB_HOST="${DB_HOSTNAME:-${MARIADB_HOST:-mariadb}}"
DB_USER="${DB_USERNAME:-${MARIADB_USER:-dockercart}}"
DB_PASS="${DB_PASSWORD:-${MARIADB_PASSWORD:-dockercart_password}}"
DB_NAME="${DB_DATABASE:-${MARIADB_DATABASE:-dockercart}}"
DB_PREFIX_VALUE="${DB_PREFIX:-oc_}"

# Migrations live at docker/mysql/migrations on the host. Inside the apache
# container they are bind-mounted to /var/www/dc-migrations (see compose files).
if [ -d /var/www/dc-migrations ]; then
    MIG_DIR="/var/www/dc-migrations"
else
    MIG_DIR="$REPO_DIR/docker/mysql/migrations"
fi

# Validate prefix to avoid breaking SQL identifiers.
case "$DB_PREFIX_VALUE" in
    *[!a-zA-Z0-9_]*) echo "Error: DB_PREFIX contains unsupported characters: $DB_PREFIX_VALUE" >&2; exit 1 ;;
esac

MIGRATION_TABLE="${DB_PREFIX_VALUE}schema_migrations"

shopt -s nullglob
files=("$MIG_DIR"/*.sql)
if [ ${#files[@]} -eq 0 ]; then
    echo "run-migrations: no migration files found in $MIG_DIR — nothing to do."
    exit 0
fi

db_exec() {
    MYSQL_PWD="$DB_PASS" mariadb -h"$DB_HOST" -u"$DB_USER" --skip-ssl --default-character-set=utf8mb4 "$DB_NAME" "$@"
}

echo "run-migrations: waiting for MariaDB at ${DB_HOST}..."
max_attempts=30
attempt=0
until MYSQL_PWD="$DB_PASS" mariadb -h"$DB_HOST" -u"$DB_USER" --skip-ssl -e "SELECT 1" >/dev/null 2>&1; do
    attempt=$((attempt + 1))
    if [ $attempt -ge $max_attempts ]; then
        echo "run-migrations: ERROR: MariaDB not reachable at ${DB_HOST} (gave up after ${max_attempts} attempts)." >&2
        exit 1
    fi
    echo "run-migrations: DB not ready (attempt ${attempt}/${max_attempts}) - sleeping"
    sleep 2
done
echo "run-migrations: MariaDB is up."

# Migrations assume the base schema from init.sql already exists (e.g. they
# ALTER oc_customer_group). Guard against running before the seed/import has
# created the core tables — otherwise the first migration fails with
# "Table ... doesn't exist" and the whole run aborts. Wait for a sentinel table.
SENTINEL_TABLE="${DB_PREFIX_VALUE}setting"
echo "run-migrations: waiting for base schema (table \`${SENTINEL_TABLE}\`)..."
sentinel_attempts=60
sentinel_i=0
until db_exec -Nse "SELECT 1 FROM \`${SENTINEL_TABLE}\` LIMIT 1" >/dev/null 2>&1; do
	sentinel_i=$((sentinel_i + 1))
	if [ "$sentinel_i" -ge "$sentinel_attempts" ]; then
		echo "run-migrations: ERROR: base schema never appeared (gave up after ${sentinel_attempts} attempts). Was init.sql imported?" >&2
		exit 1
	fi
	echo "run-migrations: base schema not ready yet (attempt ${sentinel_i}/${sentinel_attempts}) - sleeping"
	sleep 2
done
echo "run-migrations: base schema present."

echo "run-migrations: ensuring tracking table ${MIGRATION_TABLE} exists..."
db_exec -e "CREATE TABLE IF NOT EXISTS \`$MIGRATION_TABLE\` (filename VARCHAR(255) NOT NULL, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (filename)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;"

applied=0
skipped=0
for migration in "${files[@]}"; do
    filename="$(basename "$migration")"
    escaped="$(printf '%s' "$filename" | sed "s/'/''/g")"
    if [ "$(db_exec -Nse "SELECT 1 FROM \`$MIGRATION_TABLE\` WHERE filename='$escaped' LIMIT 1;" 2>/dev/null)" = "1" ]; then
        skipped=$((skipped + 1))
    else
        echo "run-migrations: applying $filename"
        if db_exec < "$migration"; then
            db_exec -e "INSERT INTO \`$MIGRATION_TABLE\` (filename) VALUES ('$escaped');"
            applied=$((applied + 1))
            echo "run-migrations: applied $filename"
        else
            echo "run-migrations: ERROR applying $filename" >&2
            exit 1
        fi
    fi

    # A data migration is tracked independently: if its SQL was already
    # applied before a crash, a rerun still executes the pending PHP step.
    data_migration="${migration%.sql}.php"
    if [ -f "$data_migration" ]; then
        data_filename="$(basename "$data_migration")"
        data_escaped="$(printf '%s' "$data_filename" | sed "s/'/''/g")"
        if [ "$(db_exec -Nse "SELECT 1 FROM \`${MIGRATION_TABLE}\` WHERE filename='$data_escaped' LIMIT 1;" 2>/dev/null)" = "1" ]; then
            skipped=$((skipped + 1))
            continue
        fi

        echo "run-migrations: applying data migration $data_filename"
        if DB_HOSTNAME="$DB_HOST" DB_USERNAME="$DB_USER" DB_PASSWORD="$DB_PASS" \
            DB_DATABASE="$DB_NAME" DB_PREFIX="$DB_PREFIX_VALUE" php "$data_migration"; then
            db_exec -e "INSERT INTO \`$MIGRATION_TABLE\` (filename) VALUES ('$data_escaped');"
            applied=$((applied + 1))
            echo "run-migrations: applied data migration $data_filename"
        else
            echo "run-migrations: ERROR applying data migration $data_filename" >&2
            exit 1
        fi
    fi
done

echo "run-migrations: done. Applied: $applied, skipped: $skipped"

# A migration can add reference data the storefront caches (an `oc_event`
# listener, an `oc_extension` row, a layout). SQL has no way to call the admin
# models that normally drop those cache prefixes, so a deploy would keep serving
# the pre-migration copy for the whole TTL. Bust the prefixes here — best effort,
# never fatal: a Redis hiccup must not turn a good migration into a failed one.
if [ "$applied" -gt 0 ]; then
    bust_script=""

    for candidate in /var/www/html/bin/dockercart_cache_bust.php "$REPO_DIR/upload/bin/dockercart_cache_bust.php"; do
        if [ -f "$candidate" ]; then
            bust_script="$candidate"
            break
        fi
    done

    if [ -n "$bust_script" ] && command -v php >/dev/null 2>&1; then
        php "$bust_script" --quiet || echo "run-migrations: WARNING: cache bust failed (entries expire on their own)"
    fi
fi
