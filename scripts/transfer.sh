#!/usr/bin/env bash
# DockerCart - move the whole project to another Linux server over SSH.
#
# Copies the code tree (including .git and .env), the application data and a
# fresh database dump, then starts the stack on the target, restores the dump
# and restarts the stack once more so Redis is empty and Manticore is indexed
# from the restored database.
#
# Usage:
#   ./scripts/transfer.sh user@host:/absolute/path
#   make transfer TARGET=user@host:/absolute/path
#
# Environment:
#   TARGET       same as the first argument, when not passed explicitly
#   FORCE=1      allow a non-empty directory on the target
#   TRANSPORT    auto (default), rsync or scp
#   DOMAIN=...   set DOCKERCART_DOMAIN; drops explicit URL/SSL_DOMAIN overrides
#   HTTP_PORT=   set DOCKERCART_HTTP_PORT (and drop explicit URL overrides)
#   HTTPS_PORT=  set DOCKERCART_HTTPS_PORT (and drop explicit URL overrides)
#   MODE=...     http, ssl, le, traefik, traefik-ssl or traefik-le
#   PROJECT=...  set COMPOSE_PROJECT_NAME / network / router name
#   CERTRESOLVER=  set TRAEFIK_CERTRESOLVER (Traefik LE mode)
#   EMAIL=...    set ADMIN_EMAIL and SSL_EMAIL
#   ENV_SET="KEY=value ..."  extra .env overrides (values without spaces)
#
# The source .env is never modified: overrides are applied to a temporary copy
# that replaces .env on the target before the first start.
#
# The script intentionally uses the existing Makefile targets (backup, start,
# restore, stop) so the dump/restore and start-mode logic stays in one place.

set -euo pipefail

ROOT="$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)"
cd "$ROOT"

FORCE="${FORCE:-0}"
TRANSPORT="${TRANSPORT:-auto}"
TARGET="${1:-${TARGET:-}}"
DOMAIN="${DOMAIN:-}"
HTTP_PORT="${HTTP_PORT:-}"
HTTPS_PORT="${HTTPS_PORT:-}"
MODE="${MODE:-}"
PROJECT="${PROJECT:-}"
CERTRESOLVER="${CERTRESOLVER:-}"
EMAIL="${EMAIL:-}"
ENV_SET="${ENV_SET:-}"
tmp_dir=""
remote_tmp=""

die() {
	printf 'ERROR: %s\n' "$*" >&2
	exit 1
}

step() {
	printf '\n\033[36m==> %s\033[0m\n' "$*"
}

usage() {
	cat <<'EOF'
Usage: make transfer TARGET=user@host:/absolute/path [options]

  TARGET         SSH destination and absolute directory on the target server,
                 e.g. user@server:/srv/dockercart (no spaces in the path)
  FORCE=1        allow copying into a non-empty target directory
  TRANSPORT      auto (rsync when available on both sides, otherwise scp),
                 rsync, or scp (tar archive over scp)
  DOMAIN=...     set DOCKERCART_DOMAIN on the target (drops stale URL/SSL overrides)
  HTTP_PORT=...  set DOCKERCART_HTTP_PORT on the target
  HTTPS_PORT=... set DOCKERCART_HTTPS_PORT on the target
  MODE=...       http, ssl, le, traefik, traefik-ssl or traefik-le
                 (omitted: reuse the source mode from .env)
  PROJECT=...    set COMPOSE_PROJECT_NAME, network and router name
  CERTRESOLVER=... set TRAEFIK_CERTRESOLVER
  EMAIL=...      set ADMIN_EMAIL and SSL_EMAIL
  ENV_SET="KEY=value ..."  extra .env overrides (values without spaces)
EOF
}

strip_quotes() {
	local value="$1"
	value="${value#\"}"
	value="${value%\"}"
	value="${value#\'}"
	value="${value%\'}"
	printf '%s' "$value"
}

cleanup() {
	if [ -n "$tmp_dir" ] && [ -d "$tmp_dir" ]; then
		rm -rf -- "$tmp_dir"
	fi
	if [ -n "$remote_tmp" ]; then
		ssh -o ConnectTimeout=15 "$remote_host" "rm -f -- '$remote_tmp'" >/dev/null 2>&1 || true
	fi
}

if [ -z "$TARGET" ]; then
	usage >&2
	exit 1
fi

case "$TARGET" in
	*:*) ;;
	*) die "TARGET must be [user@]host:/absolute/path (got: $TARGET)" ;;
esac

remote_host="${TARGET%%:*}"
remote_path="${TARGET#*:}"

if ! printf '%s' "$remote_host" | grep -Eq '^[A-Za-z0-9._][A-Za-z0-9._@-]*$'; then
	die "Invalid target host in TARGET: $TARGET"
fi

if ! printf '%s' "$remote_path" | grep -Eq '^/[A-Za-z0-9._/-]+$'; then
	die "TARGET path must be an absolute path without spaces or shell characters: $TARGET"
fi

case "/$remote_path/" in
	*/../*) die "TARGET path must not contain '..': $TARGET" ;;
esac

remote_path="${remote_path%/}"
if [ -z "$remote_path" ] || [ "$remote_path" = "/" ]; then
	die "TARGET path must name a directory below '/': $TARGET"
fi

if [ "$TRANSPORT" != "auto" ] && [ "$TRANSPORT" != "rsync" ] && [ "$TRANSPORT" != "scp" ]; then
	die "TRANSPORT must be auto, rsync or scp (got: $TRANSPORT)"
fi

command -v ssh >/dev/null 2>&1 || die "ssh is not installed on the source server"
command -v make >/dev/null 2>&1 || die "make is not installed on the source server"
[ -f .env ] || die ".env not found in $ROOT"

# ---------------------------------------------------------------------------
# Validate the optional .env overrides before touching the target or DB
# ---------------------------------------------------------------------------
if [ -n "$DOMAIN" ]; then
	if ! printf '%s' "$DOMAIN" | grep -Eq '^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$'; then
		die "DOMAIN must be a hostname without scheme or path (got: $DOMAIN)"
	fi
fi

validate_port() {
	local name="$1" value="$2"
	[ -n "$value" ] || return 0
	case "$value" in
		*[!0-9]*) die "$name must be a numeric port (got: $value)" ;;
	esac
	if [ "$value" -lt 1 ] || [ "$value" -gt 65535 ]; then
		die "$name must be between 1 and 65535 (got: $value)"
	fi
}
validate_port HTTP_PORT "$HTTP_PORT"
validate_port HTTPS_PORT "$HTTPS_PORT"

flags_override=""
mode_number=""
compose_files_override=""
case "$MODE" in
	'') ;;
	http)
		mode_number="1"
		flags_override=""
		compose_files_override="docker-compose.yml"
		;;
	ssl)
		mode_number="2"
		flags_override="--ssl"
		compose_files_override="docker-compose.yml docker-compose.ssl.yml"
		;;
	le)
		mode_number="3"
		flags_override="--le"
		compose_files_override="docker-compose.yml docker-compose.le.yml"
		;;
	traefik)
		mode_number="4"
		flags_override="--traefik"
		compose_files_override="docker-compose.traefik.yml docker-compose.traefik.no-ssl.yml"
		;;
	traefik-ssl)
		mode_number="5"
		flags_override="--traefik --ssl"
		compose_files_override="docker-compose.traefik.yml docker-compose.traefik.ssl.yml"
		;;
	traefik-le)
		mode_number="6"
		flags_override="--traefik --le"
		compose_files_override="docker-compose.traefik.yml docker-compose.traefik.le.yml"
		;;
	*) die "MODE must be one of: http, ssl, le, traefik, traefik-ssl, traefik-le (got: $MODE)" ;;
esac

if [ -n "$CERTRESOLVER" ]; then
	if ! printf '%s' "$CERTRESOLVER" | grep -Eq '^[A-Za-z0-9_-]+$'; then
		die "CERTRESOLVER may contain only letters, digits, '_' and '-': $CERTRESOLVER"
	fi
fi

if [ -n "$EMAIL" ]; then
	if ! printf '%s' "$EMAIL" | grep -Eq '^[^[:space:]@]+@[^[:space:]@]+$'; then
		die "EMAIL does not look like an email address: $EMAIL"
	fi
fi

# shellcheck source=./scripts/project-name.sh
. ./scripts/project-name.sh
if [ -n "$PROJECT" ]; then
	project_sanitized="$(sanitize_project_name "$PROJECT")"
	if [ "$project_sanitized" != "$PROJECT" ]; then
		printf 'Note: PROJECT %s sanitized to %s\n' "$PROJECT" "$project_sanitized"
	fi
	PROJECT="$project_sanitized"
fi

env_extra_pairs=()
if [ -n "$ENV_SET" ]; then
	read -r -a env_set_words <<< "$ENV_SET"
	for pair in "${env_set_words[@]}"; do
		case "$pair" in
			*=*) ;;
			*) die "ENV_SET entries must be KEY=value (got: $pair)" ;;
		esac
		pair_key="${pair%%=*}"
		if ! printf '%s' "$pair_key" | grep -Eq '^[A-Za-z_][A-Za-z0-9_]*$'; then
			die "Invalid key in ENV_SET: $pair_key"
		fi
		env_extra_pairs+=("$pair")
	done
fi

# Read .env the same way start.sh/update.sh do: only KEY=value lines are
# exported, so a stray line can never be executed as a shell command.
# shellcheck source=./scripts/load-env.sh
. ./scripts/load-env.sh
load_env .env

# Apply KEY=value overrides to a temporary copy of .env (the source stays intact).
set_env_value() {
	local file="$1" key="$2" value="$3" escaped
	escaped="$(printf '%s' "$value" | sed -e 's/[\\&|]/\\&/g')"
	if grep -qE "^${key}=" "$file"; then
		sed -i "s|^${key}=.*|${key}=${escaped}|" "$file"
	else
		printf '\n# Set by make transfer\n%s=%s\n' "$key" "$value" >> "$file"
	fi
}

drop_env_value() {
	local file="$1" key="$2"
	sed -i -E "s|^${key}=.*|#${key}=  # dropped by make transfer (derived)|" "$file"
}

applied_keys=()
note_applied() {
	local key="$1" existing
	if [ "${#applied_keys[@]}" -gt 0 ]; then
		for existing in "${applied_keys[@]}"; do
			[ "$existing" = "$key" ] && return 0
		done
	fi
	applied_keys+=("$key")
}

drop_derived_urls() {
	drop_env_value "$env_file" DOCKERCART_URL
	drop_env_value "$env_file" DOCKERCART_HTTPS_URL
	note_applied DOCKERCART_URL
	note_applied DOCKERCART_HTTPS_URL
}

SSH_OPTS=(-o ConnectTimeout=15)
RSYNC_SSH="ssh -o ConnectTimeout=15"

trap cleanup EXIT

# ---------------------------------------------------------------------------
# Target preflight (before creating the dump or copying hundreds of MB)
# ---------------------------------------------------------------------------
step "Checking SSH access and prerequisites on $remote_host"

if ! ssh "${SSH_OPTS[@]}" "$remote_host" sh -s <<'REMOTE'
set -eu
command -v docker >/dev/null 2>&1 || { echo "docker is not installed" >&2; exit 11; }
docker info >/dev/null 2>&1 || { echo "Docker daemon is not reachable (check permissions / docker group)" >&2; exit 12; }
docker compose version >/dev/null 2>&1 || { echo "docker compose (v2 plugin) is not available" >&2; exit 13; }
command -v make >/dev/null 2>&1 || { echo "make is not installed" >&2; exit 14; }
command -v bash >/dev/null 2>&1 || { echo "bash is not installed" >&2; exit 15; }
command -v find >/dev/null 2>&1 || { echo "find is not installed" >&2; exit 16; }
REMOTE
then
	die "Target preflight failed on $remote_host"
fi

path_state="$(ssh "${SSH_OPTS[@]}" "$remote_host" bash -s -- "$remote_path" <<'REMOTE'
set -eu
path="$1"
if [ ! -e "$path" ]; then
	echo missing
elif [ ! -d "$path" ]; then
	echo notdir
elif [ -n "$(find "$path" -mindepth 1 -maxdepth 1 -print -quit 2>/dev/null)" ]; then
	echo nonempty
else
	echo empty
fi
REMOTE
)"

case "$path_state" in
	missing|empty) ;;
	notdir) die "Target path exists and is not a directory: $remote_host:$remote_path" ;;
	nonempty)
		if [ "$FORCE" != "1" ]; then
			die "Target directory is not empty: $remote_host:$remote_path (use FORCE=1 to write into it)"
		fi
		;;
	*) die "Could not inspect target path $remote_host:$remote_path (got: $path_state)" ;;
esac

local_rsync=0
if command -v rsync >/dev/null 2>&1; then
	local_rsync=1
fi

remote_rsync=0
if [ "$TRANSPORT" != "scp" ]; then
	if ssh "${SSH_OPTS[@]}" "$remote_host" 'command -v rsync >/dev/null 2>&1'; then
		remote_rsync=1
	fi
fi

case "$TRANSPORT" in
	auto)
		if [ "$local_rsync" = "1" ] && [ "$remote_rsync" = "1" ]; then
			transport=rsync
		else
			transport=scp
		fi
		;;
	rsync)
		[ "$local_rsync" = "1" ] || die "TRANSPORT=rsync requested but rsync is not installed on the source server"
		[ "$remote_rsync" = "1" ] || die "TRANSPORT=rsync requested but rsync is not installed on $remote_host"
		transport=rsync
		;;
	scp)
		transport=scp
		;;
esac

if [ "$transport" = "scp" ]; then
	command -v scp >/dev/null 2>&1 || die "Neither rsync nor scp is available on the source server"
	command -v tar >/dev/null 2>&1 || die "tar is required for the scp fallback on the source server"
	if ! ssh "${SSH_OPTS[@]}" "$remote_host" 'command -v tar >/dev/null 2>&1 && command -v gzip >/dev/null 2>&1'; then
		die "tar and gzip are required on $remote_host for the scp fallback"
	fi
fi

echo "Transport: $transport"

# ---------------------------------------------------------------------------
# Database dump on the source (reuses make backup: 0600 + BACKUP_KEEP rotation)
# ---------------------------------------------------------------------------
step "Creating database dump on the source (make backup)"
if ! make --no-print-directory backup; then
	die "Database dump failed — is the source stack running? (check: docker compose ps)"
fi

dump_path="$(find backups -maxdepth 1 -type f -name 'backup_*.sql' 2>/dev/null | sort | tail -n 1 || true)"
[ -n "$dump_path" ] || die "No backups/backup_*.sql found after make backup"
if [ ! -f "$dump_path" ] || [ ! -s "$dump_path" ]; then
	die "Newest database dump is missing or empty: $dump_path"
fi
dump_name="$(basename "$dump_path")"

# ---------------------------------------------------------------------------
# Transfer the project tree
# ---------------------------------------------------------------------------
step "Preparing target directory $remote_host:$remote_path"
ssh "${SSH_OPTS[@]}" "$remote_host" bash -s -- "$remote_path" <<'REMOTE'
set -eu
mkdir -p -- "$1"
REMOTE

# ---------------------------------------------------------------------------
# Build the target .env (source .env is never modified)
# ---------------------------------------------------------------------------
step "Preparing target .env overrides"
tmp_dir="$(mktemp -d "${TMPDIR:-/tmp}/dockercart-transfer.XXXXXX")"
env_file="$tmp_dir/.env"
cp -- .env "$env_file"
chmod 600 "$env_file"

if [ -n "$DOMAIN" ]; then
	set_env_value "$env_file" DOCKERCART_DOMAIN "$DOMAIN"
	note_applied DOCKERCART_DOMAIN
	drop_env_value "$env_file" SSL_DOMAIN
	note_applied SSL_DOMAIN
	drop_derived_urls
fi

if [ -n "$HTTP_PORT" ]; then
	set_env_value "$env_file" DOCKERCART_HTTP_PORT "$HTTP_PORT"
	note_applied DOCKERCART_HTTP_PORT
	drop_derived_urls
fi

if [ -n "$HTTPS_PORT" ]; then
	set_env_value "$env_file" DOCKERCART_HTTPS_PORT "$HTTPS_PORT"
	note_applied DOCKERCART_HTTPS_PORT
	drop_derived_urls
fi

if [ -n "$MODE" ]; then
	set_env_value "$env_file" DOCKERCART_COMPOSE_FILES "$compose_files_override"
	set_env_value "$env_file" DOCKERCART_LAST_START_MODE "$mode_number"
	drop_env_value "$env_file" DOCKERCART_SSL_ENABLED
	note_applied DOCKERCART_COMPOSE_FILES
	note_applied DOCKERCART_LAST_START_MODE
	note_applied DOCKERCART_SSL_ENABLED
	drop_derived_urls
fi

if [ -n "$PROJECT" ]; then
	set_env_value "$env_file" COMPOSE_PROJECT_NAME "$PROJECT"
	set_env_value "$env_file" DOCKERCART_NETWORK "${PROJECT}-network"
	set_env_value "$env_file" DOCKERCART_ROUTER_NAME "$PROJECT"
	note_applied COMPOSE_PROJECT_NAME
	note_applied DOCKERCART_NETWORK
	note_applied DOCKERCART_ROUTER_NAME
fi

if [ -n "$CERTRESOLVER" ]; then
	set_env_value "$env_file" TRAEFIK_CERTRESOLVER "$CERTRESOLVER"
	note_applied TRAEFIK_CERTRESOLVER
fi

if [ -n "$EMAIL" ]; then
	set_env_value "$env_file" ADMIN_EMAIL "$EMAIL"
	set_env_value "$env_file" SSL_EMAIL "$EMAIL"
	note_applied ADMIN_EMAIL
	note_applied SSL_EMAIL
fi

if [ "${#env_extra_pairs[@]}" -gt 0 ]; then
	for pair in "${env_extra_pairs[@]}"; do
		pair_key="${pair%%=*}"
		pair_value="${pair#*=}"
		set_env_value "$env_file" "$pair_key" "$pair_value"
		note_applied "$pair_key"
	done
fi

if [ "$transport" = "rsync" ]; then
	step "Copying project files with rsync"
	rsync -rlptDH --info=progress2 \
		--include='/docker/nginx/logs/.gitkeep' \
		--exclude='/docker/nginx/logs/*' \
		--exclude='/docker/nginx/cache/' \
		--exclude='/node_modules/' \
		--exclude='/.cache/' \
		--exclude='/backups/' \
		--exclude='/.env' \
		--exclude='/storage/cache/' \
		--exclude='/storage/session/' \
		--exclude='/storage/logs/' \
		-e "$RSYNC_SSH" \
		"$ROOT/" "$remote_host:$remote_path/"
else
	step "Packing project for the scp fallback"
	tar -czf "$tmp_dir/project.tar.gz" \
		--exclude='./node_modules' --exclude='./node_modules/*' \
		--exclude='./.cache' --exclude='./.cache/*' \
		--exclude='./backups' --exclude='./backups/*' \
		--exclude='./.env' \
		--exclude='./storage/cache' --exclude='./storage/cache/*' \
		--exclude='./storage/session' --exclude='./storage/session/*' \
		--exclude='./storage/logs' --exclude='./storage/logs/*' \
		--exclude='./docker/nginx/logs/*' \
		--exclude='./docker/nginx/cache' --exclude='./docker/nginx/cache/*' \
		-C "$ROOT" .

	remote_tmp="/tmp/dockercart-transfer-$(date +%s)-$$.tar.gz"
	step "Copying archive with scp"
	scp -p -o ConnectTimeout=15 "$tmp_dir/project.tar.gz" "$remote_host:$remote_tmp"

	step "Extracting archive on $remote_host"
	ssh "${SSH_OPTS[@]}" "$remote_host" bash -s -- "$remote_path" "$remote_tmp" <<'REMOTE'
set -eu
tar --no-same-owner -xzpf "$2" -C "$1"
rm -f -- "$2"
REMOTE
	remote_tmp=""
fi

# Keep the nginx log directory present even though its log files are excluded
# (the bind mount must exist before nginx starts; see AGENTS.md).
ssh "${SSH_OPTS[@]}" "$remote_host" bash -s -- "$remote_path" <<'REMOTE'
set -eu
mkdir -p -- "$1/docker/nginx/logs"
[ -e "$1/docker/nginx/logs/.gitkeep" ] || : > "$1/docker/nginx/logs/.gitkeep"
REMOTE

step "Copying target .env"
if [ "$transport" = "rsync" ]; then
	rsync -rlptDH -e "$RSYNC_SSH" "$env_file" "$remote_host:$remote_path/"
else
	scp -p -o ConnectTimeout=15 "$env_file" "$remote_host:$remote_path/.env"
fi
ssh "${SSH_OPTS[@]}" "$remote_host" bash -s -- "$remote_path" <<'REMOTE'
set -eu
chmod 600 -- "$1/.env"
REMOTE

# ---------------------------------------------------------------------------
# Transfer the database dump into backups/ so `make restore` picks it up
# ---------------------------------------------------------------------------
step "Copying database dump ($dump_name) to the target"
ssh "${SSH_OPTS[@]}" "$remote_host" bash -s -- "$remote_path" <<'REMOTE'
set -eu
mkdir -p -- "$1/backups"
chmod 700 -- "$1/backups"
REMOTE

if [ "$transport" = "rsync" ]; then
	rsync -rlptDH -e "$RSYNC_SSH" "$dump_path" "$remote_host:$remote_path/backups/"
else
	scp -p -o ConnectTimeout=15 "$dump_path" "$remote_host:$remote_path/backups/"
fi

ssh "${SSH_OPTS[@]}" "$remote_host" bash -s -- "$remote_path" "$dump_name" <<'REMOTE'
set -eu
chmod 600 -- "$1/backups/$2"
REMOTE

# ---------------------------------------------------------------------------
# Derive the start.sh flags from the copied .env
# ---------------------------------------------------------------------------
if [ -n "$MODE" ]; then
	flags="$flags_override"
else
	compose_files="$(strip_quotes "${DOCKERCART_COMPOSE_FILES:-}")"
	last_mode="$(strip_quotes "${DOCKERCART_LAST_START_MODE:-}")"
	flags=""

	if [ -n "$compose_files" ]; then
		case " $compose_files " in
			*docker-compose.traefik.yml*) flags="$flags --traefik" ;;
		esac
		case " $compose_files " in
			*docker-compose.traefik.le.yml*|*docker-compose.le.yml*) flags="$flags --le" ;;
			*docker-compose.traefik.ssl.yml*|*docker-compose.ssl.yml*) flags="$flags --ssl" ;;
		esac
	else
		case "$last_mode" in
			2) flags="--ssl" ;;
			3) flags="--le" ;;
			4) flags="--traefik" ;;
			5) flags="--traefik --ssl" ;;
			6) flags="--traefik --le" ;;
			*) flags="" ;;
		esac
	fi
	flags="${flags# }"
fi

# ---------------------------------------------------------------------------
# Start on the target, restore the dump, then stop/start again:
#   - Redis is recreated empty (no cache from the initial seed DB);
#   - apache's entrypoint reindexes Manticore from the restored DB.
# ---------------------------------------------------------------------------
step "Starting target stack, restoring database and refreshing cache/search index"
ssh "${SSH_OPTS[@]}" "$remote_host" bash -s -- "$remote_path" "$flags" <<'REMOTE'
set -euo pipefail
path="$1"
flags="$2"
cd -- "$path"

echo "--- make start (initial schema and MariaDB user/database)"
DOCKERCART_NONINTERACTIVE=1 make start ARGS="$flags"

echo "--- make restore"
make restore

echo "--- make stop + make start (clear Redis cache and rebuild Manticore index)"
make stop
DOCKERCART_NONINTERACTIVE=1 make start ARGS="$flags"
REMOTE

echo ""
echo "Transfer complete."
echo "  Transport : $transport"
echo "  Target    : $remote_host:$remote_path"
echo "  DB dump   : $dump_name (restored on target)"
echo "  Mode      : ${flags:-standalone HTTP}"
if [ "${#applied_keys[@]}" -gt 0 ]; then
	echo "  .env      : target rewritten (${applied_keys[*]})"
else
	echo "  .env      : copied as-is"
fi
echo ""
echo "The source .env was not modified."
echo "If further changes are needed on the target:"
echo "  ssh $remote_host 'cd $remote_path && vi .env && make restart && make retarget-check'"
echo "Verify the target:"
echo "  ssh $remote_host 'cd $remote_path && make doctor'"
