#!/bin/bash
# shellcheck shell=bash
# shellcheck source=./scripts/configure-env.sh
# DockerCart - Simple Start Script
# Usage: ./start.sh [options]
#   ./start.sh                    - Standalone HTTP (default)
#   ./start.sh --ssl              - Standalone HTTPS (self-signed)
#   ./start.sh --le               - Standalone HTTPS (Let's Encrypt)
#   ./start.sh --traefik          - Traefik HTTP
#   ./start.sh --traefik --ssl    - Traefik HTTPS (self-signed)
#   ./start.sh --traefik --le     - Traefik HTTPS (Let's Encrypt)

set -e

BLUE='\033[0;34m'
GREEN='\033[0;32m'
YELLOW='\033[0;33m'
RED='\033[0;31m'
NC='\033[0m'

echo -e "${BLUE}╔══════════════════════════════════════════════╗${NC}"
echo -e "${BLUE}║   DockerCart Platform                       ║${NC}"
echo -e "${BLUE}╚══════════════════════════════════════════════╝${NC}"
echo ""

# ============================================================================
# DEFAULTS
# ============================================================================

COMPOSE_FILES=("-f" "docker-compose.yml")
TRAEFIK_MODE=false
SSL_MODE="none"

# ============================================================================
# PARSE OPTIONS
# ============================================================================

while [[ $# -gt 0 ]]; do
    case $1 in
        --traefik)
            TRAEFIK_MODE=true
            shift
            ;;
        --ssl)
            SSL_MODE="self-signed"
            shift
            ;;
        --le)
            SSL_MODE="letsencrypt"
            shift
            ;;
        *)
            echo -e "${RED}Unknown option: $1${NC}"
            echo "Usage: $0 [--traefik] [--ssl|--le]"
            exit 1
            ;;
    esac
done

if [ "$TRAEFIK_MODE" = true ]; then
    COMPOSE_FILES=("-f" "docker-compose.traefik.yml")
fi

# ============================================================================
# PREREQUISITES
# ============================================================================

if ! command -v docker &> /dev/null || ! command -v docker compose &> /dev/null; then
    echo -e "${RED}❌ Docker or Docker Compose not found${NC}"
    exit 1
fi

echo -e "${GREEN}✓ Docker & Docker Compose${NC}"
echo ""

# ============================================================================
# SETUP
# ============================================================================

# First-run configuration: creates .env from .env.example. The interactive
# wizard (scripts/configure-env.sh) asks for the store domain, the admin email
# and — because this is an installation — the seed mode (demo/clean); every
# other value (timezone, project name, ports, admin username) gets a sane
# default, and all passwords are generated randomly. Non-interactive runs (CI,
# no TTY) silently copy the template and generate random passwords. Re-run with
# DOCKERCART_ENV_FORCE_WIZARD=1 to redo it.

# Load the shared project-name sanitizer (also used by the wizard below).
# shellcheck disable=SC1091
. ./scripts/project-name.sh

# Read a KEY=value straight out of .env. load_env runs further below, but the
# wizard trigger has to know the stored project name and force flag already.
env_file_value() {
    sed -n "s/^$2=//p" "$1" 2>/dev/null | tail -1
}

# INSTALLATION or existing store? The MariaDB data volume is created by the
# first `up` and never removed by a normal start/stop, so its absence means
# "the schema is about to be initialised for the first time": that is when the
# seed choice (demo/clean) is consumed (docker/entrypoint.sh) and when the
# admin account is created. Both the wizard and the summary below depend on it,
# so it is decided here, before .env is loaded — the volume name comes from
# COMPOSE_PROJECT_NAME, read from the environment, then from .env directly.
project_hint="${COMPOSE_PROJECT_NAME:-$(env_file_value .env COMPOSE_PROJECT_NAME)}"
project_hint="${project_hint:-$(basename "$PWD")}"
DB_VOLUME_NAME="${DB_VOLUME_NAME:-$(sanitize_project_name "$project_hint")_mariadb-data}"
# Shared with the wizard so both look at exactly the same volume.
export DB_VOLUME_NAME

FIRST_INSTALL=0
if ! docker volume inspect "$DB_VOLUME_NAME" >/dev/null 2>&1; then
    FIRST_INSTALL=1
fi

# The wizard runs when .env is missing, when it is explicitly forced (make
# clean) and whenever the store is being installed — that is the only run on
# which the seed mode / admin password prompts make sense.
wizard_forced="${DOCKERCART_ENV_FORCE_WIZARD:-$(env_file_value .env DOCKERCART_ENV_FORCE_WIZARD)}"
if [ ! -f .env ] || [ "$wizard_forced" = "1" ] || [ "$FIRST_INSTALL" = "1" ]; then
    # shellcheck disable=SC1091
    . ./scripts/configure-env.sh
fi

# The wizard may have dropped an orphaned database volume (it asks before
# generating fresh passwords, and `make clean` removes it beforehand) — so
# re-check: the seed message and the admin credentials below must describe the
# run that actually happens.
if ! docker volume inspect "$DB_VOLUME_NAME" >/dev/null 2>&1; then
    FIRST_INSTALL=1
fi

# Traefik ACME resolver discovery/verification (shared with health-check.sh).
# A resolver name that the external Traefik does not know is a silent failure:
# no certificate is ever issued and the proxy serves its default self-signed one.
# shellcheck disable=SC1091
. ./scripts/traefik-resolver.sh

if [ -f .env ]; then
    echo -e "${YELLOW}Loading .env variables...${NC}"
    # shellcheck disable=SC1091
    . ./scripts/load-env.sh
    # Old .env templates used nested aliases (MARIADB_DATABASE=${DB_DATABASE});
    # podman-compose does not expand them. Flatten them to the concrete DB_*
    # values before anything reads .env (idempotent, runs on every start).
    heal_flat_env .env || echo -e "${YELLOW}⚠ Could not flatten nested DB aliases in .env; check its permissions.${NC}"
    load_env .env
fi

# ============================================================================
# HOST GIT STATE FOR GUI UPDATES
# ============================================================================
# The container has no .git. Share the host checkout's origin/branch with the
# admin System → Update page before the containers start, so the first GUI
# update on a fresh install follows the same branch as `make update` instead
# of falling back to `main`. update.sh writes the same document on every run.
if ! ./scripts/write-host-git-state.sh "$PWD" "$PWD/storage/dockercart_update"; then
    echo -e "${YELLOW}Warning: could not record host git state for GUI updates${NC}"
fi

# ============================================================================
# STORE URL(S) + SSL FLAG (derived — docker/store-url.sh)
# ============================================================================
# The URL is DERIVED from DOCKERCART_DOMAIN + the public listen ports, and the
# SSL flag from the selected mode. The same resolver runs inside the container,
# so `make restart` (which interpolates .env without ever calling this script)
# produces exactly the same URLs. An explicit DOCKERCART_URL in .env wins, with
# one exception: the .env.example placeholder (dockercart.local) is ignored as
# soon as DOCKERCART_DOMAIN names a different host — otherwise the app keeps
# emitting http://dockercart.local assets/links on a real domain (mixed content,
# broken links).
#
# resolve_store_urls() drops such a placeholder for the current run; the line
# itself is commented out of .env below. Leaving it behind is what made a first
# install confusing: the wizard answered "✓ Domain: store.example.com" and every
# `make restart` / operator inspection still saw
# `DOCKERCART_URL=http://dockercart.local:8080`, which no longer matched any
# generated link. Unlike the URL, .env *is* start.sh's to write (the wizard
# already writes the domain there).
# shellcheck source=./docker/store-url.sh
. ./docker/store-url.sh

# Comment out an explicit URL that still points at the template placeholder.
# Only the placeholder host qualifies — a real explicit URL is operator-owned
# and stays untouched (and still wins, see resolve_store_urls).
heal_placeholder_env_urls() {
    local file=".env" domain key value

    [ -f "$file" ] || return 0

    domain="$(sed -n 's/^DOCKERCART_DOMAIN=//p' "$file" | tail -1 | tr -d '[:space:]')"

    for key in DOCKERCART_URL DOCKERCART_HTTPS_URL; do
        value="$(sed -n "s/^${key}=//p" "$file" | tail -1 | tr -d '[:space:]')"
        [ -n "$value" ] || continue
        store_url_is_placeholder "$value" "$domain" || continue

        sed -i "s|^${key}=.*|#${key}=  # template placeholder dropped by start.sh; the URL follows DOCKERCART_DOMAIN|" "$file"
        unset "$key"
        echo -e "${YELLOW}✓ ${key} dropped from .env: it pointed at ${STORE_URL_PLACEHOLDER_DOMAIN}, the URL is derived from DOCKERCART_DOMAIN${NC}"
    done
}

heal_placeholder_env_urls

# With --ssl / --le (standalone or behind Traefik) the browser is on https, so
# the app must emit https URLs: an http config_ssl turns every image on the
# page into mixed content and the browser shows "Not secure". Exported for this
# run; later `make restart` runs get it from the TLS compose override files.
if [ "$SSL_MODE" != "none" ]; then
    export DOCKERCART_SSL_ENABLED=true
fi

resolve_store_urls

if [ "$STORE_URLS_DERIVED" = "1" ]; then
    echo -e "${GREEN}✓ Store URL derived from domain: ${STORE_HTTP_URL}${NC}"
fi

echo ""

# ============================================================================
# SEED MODE (installation only: no DB volume yet)
# ============================================================================
# The choice lives in .env as DOCKERCART_SEED_MODE (default "demo", "clean" for
# an empty store) and is asked for by the wizard above, on the run that installs
# the schema. With an existing database volume the value is not used at all —
# the demo cleanup only ever runs on a freshly seeded database — so nothing is
# prompted here, and nothing pretends to be.

SEED_MODE="${DOCKERCART_SEED_MODE:-demo}"

if [ "$FIRST_INSTALL" = "1" ]; then
    echo -e "${YELLOW}Fresh install — schema will be seeded with DOCKERCART_SEED_MODE=${SEED_MODE}${NC}"

    # The wizard already asked for confirmation when it prompted for the seed
    # mode; this covers .env files that were copied/edited by hand or created
    # non-interactively. Demo data ships customer accounts with the published
    # password 'demo123' and one of them has the customer API enabled.
    if [ "$SEED_MODE" = "demo" ] && ! is_local_domain "${DOCKERCART_DOMAIN:-}"; then
        echo -e "${YELLOW}⚠ Demo data will be installed on the public domain '${DOCKERCART_DOMAIN}'.${NC}"
        echo -e "${YELLOW}  Demo customers use the published password 'demo123'. Set${NC}"
        echo -e "${YELLOW}  DOCKERCART_SEED_MODE=clean in .env before the first start for a real store.${NC}"
    fi
else
    echo -e "${GREEN}✓ Existing database volume (${DB_VOLUME_NAME}) — store already installed, seed mode not used${NC}"
fi

echo ""

# ============================================================================
# ADMIN LOGIN (shown once, on the installation run)
# ============================================================================
# The admin password is generated by the wizard straight into .env and appears
# nowhere else, so the install run is the one moment it has to be visible.
# Later starts stay silent on purpose: echoing secrets on every boot leaks them
# into CI output and `make logs`. To see it again: grep ADMIN_PASSWORD .env
print_admin_credentials() {
    [ "${FIRST_INSTALL:-0}" = "1" ] || return 0

    local admin_user admin_pass
    admin_user="${ADMIN_USERNAME:-$(env_file_value .env ADMIN_USERNAME)}"
    admin_pass="${ADMIN_PASSWORD:-$(env_file_value .env ADMIN_PASSWORD)}"
    [ -n "$admin_user" ] || admin_user="admin"

    echo -e "${BLUE}Admin login (created by this installation):${NC}"
    echo -e "  User:     ${GREEN}${admin_user}${NC}"
    if [ -n "$admin_pass" ] && [ "$admin_pass" != "type_password_here" ]; then
        echo -e "  Password: ${GREEN}${admin_pass}${NC}"
    else
        echo -e "  Password: ${YELLOW}(unchanged) see ADMIN_PASSWORD in .env${NC}"
    fi
    echo -e "  ${YELLOW}Printed only on install; it stays in .env (ADMIN_USERNAME / ADMIN_PASSWORD).${NC}"
    echo ""
}

# ============================================================================
# SSL SETUP
# ============================================================================

# --- Let's Encrypt identity -------------------------------------------------
# The setup wizard asks for exactly two things: DOCKERCART_DOMAIN and
# ADMIN_EMAIL. Let's Encrypt therefore never asks for them a second time:
# SSL_DOMAIN / SSL_EMAIL are OPTIONAL overrides that fall back to those two
# values when unset or left at their .env.example placeholders.
resolve_ssl_identity() {
    if [ -z "${SSL_DOMAIN:-}" ] || [ "${SSL_DOMAIN}" = "example.com" ]; then
        SSL_DOMAIN="${DOCKERCART_DOMAIN:-}"
    fi
    if [ -z "${SSL_EMAIL:-}" ] || [ "${SSL_EMAIL}" = "admin@example.com" ]; then
        SSL_EMAIL="${ADMIN_EMAIL:-}"
    fi
    export SSL_DOMAIN SSL_EMAIL
}

# IPv4 addresses a hostname currently resolves to (empty when it does not
# resolve). Used to decide whether the www.<domain> alias — which redirects to
# the apex — can be added to the certificate: only when www points at the same
# addresses as the apex, so a missing or unrelated www record can never make
# the whole ACME order fail.
domain_ipv4_list() {
    command -v getent >/dev/null 2>&1 || return 0
    getent ahostsv4 "$1" 2>/dev/null | awk '{print $1}' | sort -u
}

# ACME validation needs a publicly resolvable FQDN. Local-only names (the
# wizard default dockercart.local, RFC 2606 TLDs) can never pass HTTP-01 —
# detecting that here turns a cryptic certbot DNS timeout into a clear message.
is_acme_domain() {
    case "$1" in
        '' | localhost | *[!A-Za-z0-9.-]* | *.local | *.localhost | *.internal | \
            *.test | *.invalid | *.example) return 1 ;;
    esac
    printf '%s' "$1" | grep -q '\.' || return 1
    return 0
}

# Ask for a publicly resolvable domain while the operator is still looking at
# the terminal, instead of aborting with "edit .env and re-run". Returns 0 when
# a usable domain is in place (either given now or already configured), 1 when
# the operator aborted (Ctrl-D) or the run is non-interactive.
ask_public_domain() {
    local current="$1" proposed
    [ "${DOCKERCART_NONINTERACTIVE:-0}" = "1" ] && return 1
    [ -t 0 ] || return 1

    echo ""
    echo -e "${YELLOW}The certificate needs a public domain (DNS pointing at this host).${NC}"
    echo -e "${YELLOW}Current: ${current:-<empty>}${NC}"
    while true; do
        printf 'Public domain for the certificate [%s]: ' "${current:-none}"
        if ! IFS= read -r proposed; then
            return 1
        fi
        proposed="${proposed%%[[:space:]]}"
        [ -z "$proposed" ] && proposed="$current"
        if is_acme_domain "$proposed"; then
            break
        fi
        echo -e "${RED}That is not a public domain (local-only names cannot pass ACME).${NC}"
        echo -e "${RED}Enter a real domain, or Ctrl-D to abort.${NC}"
    done
    [ "$proposed" = "$current" ] && return 0

    # Persist so `make restart` / the next start use the same host, then apply
    # it to this run. An explicit DOCKERCART_URL pointing at a real host in .env
    # stays operator-owned (never rewritten) — only a derived pair follows the
    # domain (the template placeholder dockercart.local counts as derived, see
    # docker/store-url.sh, and is dropped from .env as well).
    DOCKERCART_DOMAIN="$proposed"
    SSL_DOMAIN="$proposed"
    export DOCKERCART_DOMAIN SSL_DOMAIN
    if grep -qE '^DOCKERCART_DOMAIN=' .env 2>/dev/null; then
        sed -i "s|^DOCKERCART_DOMAIN=.*|DOCKERCART_DOMAIN=${DOCKERCART_DOMAIN}|" .env
    else
        printf '\n# Public store domain (written by start.sh for Let'\''s Encrypt)\nDOCKERCART_DOMAIN=%s\n' "$DOCKERCART_DOMAIN" >> .env
    fi
    echo -e "${GREEN}✓ Domain: ${DOCKERCART_DOMAIN} (saved to .env)${NC}"

    # A URL line left over from the template is now demonstrably stale: drop it
    # from .env (this run already ignored it) and resolve again for the new host.
    heal_placeholder_env_urls
    resolve_store_urls

    if [ "$STORE_URLS_DERIVED" = "1" ]; then
        echo -e "${GREEN}✓ Store URL follows the domain: ${STORE_HTTP_URL}${NC}"
    elif [ -n "${DOCKERCART_URL:-}" ] && ! printf '%s' "$DOCKERCART_URL" | grep -Fq "$DOCKERCART_DOMAIN"; then
        # An explicit URL wins (operator-owned), so it is NOT rewritten — say so
        # instead of leaving a silently stale app URL behind.
        echo -e "${YELLOW}ℹ DOCKERCART_URL in .env is '${DOCKERCART_URL}' and was left untouched.${NC}"
        echo -e "${YELLOW}  Update it if the store itself must be served on ${DOCKERCART_DOMAIN}.${NC}"
    fi
    return 0
}

if [ "$SSL_MODE" = "letsencrypt" ]; then
    resolve_ssl_identity

    if [ "$TRAEFIK_MODE" = true ]; then
        # Traefik runs its own ACME client and takes the router host from
        # DOCKERCART_DOMAIN (docker-compose.traefik.le.yml); certbot is never
        # used and SSL_DOMAIN/SSL_EMAIL are irrelevant here.
        LE_HOST="${DOCKERCART_DOMAIN:-dockercart.local}"
        echo -e "${YELLOW}Let's Encrypt setup (Traefik certresolver)${NC}"
        if ! is_acme_domain "$LE_HOST"; then
            if ! ask_public_domain "$LE_HOST"; then
                echo -e "${YELLOW}⚠ DOCKERCART_DOMAIN='${LE_HOST}' is not publicly resolvable —"
                echo -e "${YELLOW}  Traefik cannot validate it. Set a real domain in .env before going live.${NC}"
            fi
            LE_HOST="${DOCKERCART_DOMAIN:-$LE_HOST}"
        fi
        echo -e "${GREEN}✓ Domain: ${LE_HOST}${NC}"

        # Verify BEFORE touching the stack: a router pointing at a resolver that
        # the external Traefik does not define never receives a certificate, and
        # the failure only shows up later as a browser warning / Cloudflare 526.
        # Escape hatch for unusual setups (Traefik behind a socket proxy that
        # hides its args): SKIP_TRAEFIK_RESOLVER_CHECK=1.
        if [ "${SKIP_TRAEFIK_RESOLVER_CHECK:-0}" != "1" ]; then
            if ! check_traefik_resolver "${TRAEFIK_CERTRESOLVER:-letsencrypt}"; then
                echo -e "${RED}❌ Not starting: the router would ask for a certificate from a${NC}"
                echo -e "${RED}   resolver that does not exist. Set TRAEFIK_CERTRESOLVER in .env${NC}"
                echo -e "${RED}   to a name listed above (or fix Traefik's static config), then${NC}"
                echo -e "${RED}   re-run. Skip this preflight with SKIP_TRAEFIK_RESOLVER_CHECK=1.${NC}"
                exit 1
            fi
        else
            echo -e "${YELLOW}⚠ Traefik resolver check skipped (SKIP_TRAEFIK_RESOLVER_CHECK=1)${NC}"
        fi
        echo ""
    else
        echo -e "${YELLOW}Let's Encrypt setup${NC}"
        if ! is_acme_domain "${SSL_DOMAIN}" && ! ask_public_domain "${SSL_DOMAIN}"; then
            echo -e "${RED}❌ Standalone Let's Encrypt needs a public domain, got '${SSL_DOMAIN:-<empty>}'${NC}"
            echo ""
            echo "Set the store domain in .env (it is used for the app URL and the"
            echo "certificate alike) and point its DNS A/AAAA record at this host:"
            echo "  DOCKERCART_DOMAIN=your-domain.com"
            echo "  ADMIN_EMAIL=admin@your-domain.com"
            echo ""
            echo "SSL_DOMAIN / SSL_EMAIL are optional overrides when the certificate"
            echo "must use a different name than the store domain."
            exit 1
        fi
        if [ -z "${SSL_EMAIL}" ]; then
            echo -e "${RED}❌ No ACME account email — set ADMIN_EMAIL (or SSL_EMAIL) in .env${NC}"
            exit 1
        fi
        echo -e "${GREEN}✓ Domain: ${SSL_DOMAIN}${NC}"
        echo -e "${GREEN}✓ ACME email: ${SSL_EMAIL}${NC}"
        echo ""
    fi
fi

if [ "$SSL_MODE" = "self-signed" ] && [ "$TRAEFIK_MODE" = false ]; then
    echo -e "${YELLOW}Generating self-signed certificate${NC}"

    if [ ! -f docker/ssl/certs/dockercart.crt ] || [ ! -f docker/ssl/private/dockercart.key ]; then
        mkdir -p docker/ssl/{certs,private}
        openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
            -keyout docker/ssl/private/dockercart.key \
            -out docker/ssl/certs/dockercart.crt \
            -subj "/C=US/ST=State/L=City/O=Organization/CN=${DOCKERCART_DOMAIN:-dockercart.local}" \
            2>/dev/null || true
        echo -e "${GREEN}✓ Certificate generated${NC}"
    fi
    echo ""
fi

# ============================================================================
# CONFIGURE DOCKER COMPOSE FILES BASED ON SSL MODE
# ============================================================================

case "$SSL_MODE" in
    "none")
        if [ "$TRAEFIK_MODE" = true ]; then
            COMPOSE_FILES+=("-f" "docker-compose.traefik.no-ssl.yml")
        fi
        echo -e "${YELLOW}Mode: HTTP (no SSL)${NC}"
        ;;
    "self-signed")
        if [ "$TRAEFIK_MODE" = true ]; then
            COMPOSE_FILES+=("-f" "docker-compose.traefik.ssl.yml")
            echo -e "${YELLOW}Mode: Traefik HTTPS with self-signed certificate${NC}"
        else
            COMPOSE_FILES+=("-f" "docker-compose.ssl.yml")
            echo -e "${YELLOW}Mode: Standalone HTTPS with self-signed certificate${NC}"
        fi
        ;;
    "letsencrypt")
        if [ "$TRAEFIK_MODE" = true ]; then
            COMPOSE_FILES+=("-f" "docker-compose.traefik.le.yml")
            echo -e "${YELLOW}Mode: Traefik HTTPS with Let's Encrypt${NC}"
        else
            echo -e "${YELLOW}Mode: Standalone HTTPS with Let's Encrypt${NC}"
        fi
        ;;
esac

if [ -n "${MARIADB_EXTERNAL_PORT:-}" ]; then
    COMPOSE_FILES+=("-f" "docker-compose.mariadb-port.yml")
    echo -e "${YELLOW}MariaDB external port enabled: ${MARIADB_EXTERNAL_PORT}${NC}"
fi
echo ""

# ============================================================================
# PERSIST ACTIVE COMPOSE FILE SET
# ============================================================================
# Record the exact -f file list used to start the stack so that subsequent
# `make restart` / `make stop` reconstruct the same mode (Traefik
# + SSL overrides) without an explicit mode argument. Without this, a traefik
# stack restarted via the base-only Makefile target silently falls back to
# standalone HTTP and loses Traefik labels / SSL.
if [ -f .env ]; then
    persist_compose_files() {
        local key="DOCKERCART_COMPOSE_FILES" files="" i
        for ((i = 1; i < ${#COMPOSE_FILES[@]}; i += 2)); do
            files="${files}${COMPOSE_FILES[$i]} "
        done
        # Collapse any stray newlines and strip trailing whitespace so the value
        # is always a single space-separated line (never a bare executable token).
        files="$(printf '%s' "$files" | tr -d '\n' | sed 's/[[:space:]]*$//')"
        if grep -qE "^${key}=" .env; then
            sed -i "s|^${key}=.*|${key}=${files}|" .env
        else
            printf '\n# Active compose file set (written by start.sh; read by make restart/stop/down)\n%s=%s\n' "$key" "$files" >> .env
        fi
    }
    persist_compose_files
fi

# ============================================================================
# LET'S ENCRYPT — CERTBOT SETUP (standalone mode only)
# ============================================================================

if [ "$SSL_MODE" = "letsencrypt" ] && [ "$TRAEFIK_MODE" = false ]; then
    echo -e "${YELLOW}Setting up Let's Encrypt certificates...${NC}"

    LE_DATA_DIR="${LETSENCRYPT_DATA_DIR:-./docker/letsencrypt}"
    LE_WEBROOT_DIR="${LETSENCRYPT_WEBROOT_DIR:-${LE_DATA_DIR}/www}"
    RENEW_INTERVAL="${CERTBOT_RENEW_INTERVAL:-24h}"

    # www.<domain> redirects to the apex (nginx/Traefik), so https://www… needs
    # a certificate that carries the alias too. Request it only when www
    # resolves to the same addresses as the apex — a missing or unrelated www
    # record would otherwise fail the ACME order for the apex as well.
    CERT_WWW_WANTED=false
    SSL_DOMAIN_IPS="$(domain_ipv4_list "${SSL_DOMAIN}")"
    if [ -n "$SSL_DOMAIN_IPS" ] && [ "$SSL_DOMAIN_IPS" = "$(domain_ipv4_list "www.${SSL_DOMAIN}")" ]; then
        CERT_WWW_WANTED=true
        echo "www.${SSL_DOMAIN} resolves to the same addresses — it will be in the certificate too"
    fi

    mkdir -p "$LE_DATA_DIR" "$LE_WEBROOT_DIR"

    if [ -f "$LE_DATA_DIR/renewal/dockercart.conf" ] && [ ! -s "$LE_DATA_DIR/renewal/dockercart.conf" ]; then
        echo "Removing empty renewal config $LE_DATA_DIR/renewal/dockercart.conf"
        rm -f "$LE_DATA_DIR/renewal/dockercart.conf"
    fi

    if [ -d "$LE_DATA_DIR/live/dockercart" ] && [ ! -f "$LE_DATA_DIR/renewal/dockercart.conf" ] && [ ! -L "$LE_DATA_DIR/live/dockercart" ]; then
        echo "Removing stale bootstrap lineage $LE_DATA_DIR/live/dockercart"
        rm -rf "$LE_DATA_DIR/live/dockercart" "$LE_DATA_DIR/archive/dockercart"
    fi

    echo "Starting standalone HTTP stack for ACME webroot challenge..."
    DOCKERCART_SEED_MODE="${SEED_MODE}" docker compose "${COMPOSE_FILES[@]}" up -d --build

    ACTIVE_CERT_NAME="dockercart"
    VALID_CERT_NAME=""
    USABLE_CERT_NAME=""
    MATCHING_CERT_NAME=""

    for cert_path in "$LE_DATA_DIR"/live/*/fullchain.pem; do
        [ -f "$cert_path" ] || continue
        cert_name="${cert_path#"$LE_DATA_DIR"/live/}"
        cert_name="${cert_name%/fullchain.pem}"
        if command -v openssl >/dev/null 2>&1; then
            if ! openssl x509 -noout -ext subjectAltName -in "$cert_path" 2>/dev/null | tr -d ' ' | grep -Fq "DNS:${SSL_DOMAIN}"; then
                continue
            fi
        fi
        MATCHING_CERT_NAME="$cert_name"
        if [ -z "$USABLE_CERT_NAME" ] && command -v openssl >/dev/null 2>&1 && openssl x509 -checkend 0 -noout -in "$cert_path" >/dev/null 2>&1; then
            USABLE_CERT_NAME="$cert_name"
        fi
        if command -v openssl >/dev/null 2>&1 && openssl x509 -checkend 2592000 -noout -in "$cert_path" >/dev/null 2>&1; then
            VALID_CERT_NAME="$cert_name"
            break
        fi
    done

    if [ -n "$VALID_CERT_NAME" ]; then
        ACTIVE_CERT_NAME="$VALID_CERT_NAME"
    elif [ -n "$USABLE_CERT_NAME" ]; then
        ACTIVE_CERT_NAME="$USABLE_CERT_NAME"
    elif [ -n "$MATCHING_CERT_NAME" ]; then
        ACTIVE_CERT_NAME="$MATCHING_CERT_NAME"
    fi

    echo "Detected certificate lineage for ${SSL_DOMAIN}: $ACTIVE_CERT_NAME"

    if [ "$ACTIVE_CERT_NAME" != "dockercart" ] && [ -d "$LE_DATA_DIR/live/$ACTIVE_CERT_NAME" ] && [ ! -e "$LE_DATA_DIR/live/dockercart" ]; then
        echo "Linking nginx default cert path to existing lineage: $ACTIVE_CERT_NAME"
        ln -s "$ACTIVE_CERT_NAME" "$LE_DATA_DIR/live/dockercart"
    elif [ "$ACTIVE_CERT_NAME" != "dockercart" ] && [ -L "$LE_DATA_DIR/live/dockercart" ]; then
        current_target="$(readlink "$LE_DATA_DIR/live/dockercart" || true)"
        if [ "$current_target" != "$ACTIVE_CERT_NAME" ]; then
            echo "Updating nginx cert symlink: dockercart -> $ACTIVE_CERT_NAME"
            ln -snf "$ACTIVE_CERT_NAME" "$LE_DATA_DIR/live/dockercart"
        fi
    fi

    CERT_PATH="$LE_DATA_DIR/live/$ACTIVE_CERT_NAME/fullchain.pem"
    HAS_VALID_CERT=false
    if [ -f "$CERT_PATH" ] && command -v openssl >/dev/null 2>&1; then
        if openssl x509 -checkend 2592000 -noout -in "$CERT_PATH" >/dev/null 2>&1; then
            if openssl x509 -noout -ext subjectAltName -in "$CERT_PATH" 2>/dev/null | tr -d ' ' | grep -Fq "DNS:${SSL_DOMAIN}"; then
                HAS_VALID_CERT=true
                if [ "$CERT_WWW_WANTED" = "true" ] && ! openssl x509 -noout -ext subjectAltName -in "$CERT_PATH" 2>/dev/null | tr -d ' ' | grep -Fq "DNS:www.${SSL_DOMAIN}"; then
                    HAS_VALID_CERT=false
                fi
            fi
        fi
    fi

    if [ "$HAS_VALID_CERT" = "true" ]; then
        echo "Existing certificate ($ACTIVE_CERT_NAME) is valid for more than 30 days — skipping new issuance."
    else
        echo "Requesting/renewing Let's Encrypt certificate for ${SSL_DOMAIN}..."
        CERTBOT_CERT_NAME="$ACTIVE_CERT_NAME"
        if [ ! -s "$LE_DATA_DIR/renewal/$CERTBOT_CERT_NAME.conf" ]; then
            CERTBOT_CERT_NAME=""
            for renewal_conf in "$LE_DATA_DIR"/renewal/*.conf; do
                [ -s "$renewal_conf" ] || continue
                if grep -Fq "${SSL_DOMAIN}" "$renewal_conf"; then
                    CERTBOT_CERT_NAME="${renewal_conf##*/}"
                    CERTBOT_CERT_NAME="${CERTBOT_CERT_NAME%.conf}"
                    break
                fi
            done
        fi
        if [ -z "$CERTBOT_CERT_NAME" ]; then
            CERTBOT_CERT_NAME="dockercart"
        fi
        echo "Using certbot cert-name: $CERTBOT_CERT_NAME"
        LE_CERT_ARGS=(-d "${SSL_DOMAIN}")
        if [ "$CERT_WWW_WANTED" = "true" ]; then
            LE_CERT_ARGS+=(-d "www.${SSL_DOMAIN}")
        fi
        if ! docker compose -f docker-compose.yml -f docker-compose.le.yml run --rm --no-deps --entrypoint certbot certbot certonly \
            --webroot -w /var/www/certbot \
            --email "${SSL_EMAIL}" \
            --agree-tos \
            --no-eff-email \
            --non-interactive \
            --keep-until-expiring \
            --cert-name "$CERTBOT_CERT_NAME" \
            "${LE_CERT_ARGS[@]}"; then
            CAN_USE_EXISTING_CERT=false
            if [ -f "$CERT_PATH" ] && command -v openssl >/dev/null 2>&1; then
                if openssl x509 -checkend 0 -noout -in "$CERT_PATH" >/dev/null 2>&1; then
                    if openssl x509 -noout -ext subjectAltName -in "$CERT_PATH" 2>/dev/null | tr -d ' ' | grep -Fq "DNS:${SSL_DOMAIN}"; then
                        CAN_USE_EXISTING_CERT=true
                    fi
                fi
            fi
            if [ "$CAN_USE_EXISTING_CERT" = "true" ]; then
                echo "⚠️ Certificate request failed, but a non-expired matching certificate is present. Continuing with existing cert."
            else
                echo "❌ Certificate request failed and no usable existing certificate is available."
                exit 1
            fi
        fi
    fi

    echo "Switching stack to standalone HTTPS mode..."
    DOCKERCART_SEED_MODE="${SEED_MODE}" docker compose -f docker-compose.yml -f docker-compose.le.yml up -d --build

    # Persist standalone-LE mode (base + LE override) as the active file set so
    # `make restart` / `make stop` / `make update` reconstruct HTTPS mode
    # instead of falling back to the base-only HTTP set. The override stays out
    # of COMPOSE_FILES during the ACME HTTP phase above (its :443 TLS server
    # block would fail nginx startup while no certificate exists yet), so it is
    # appended only now — after the LE stack came up successfully.
    COMPOSE_FILES+=("-f" "docker-compose.le.yml")
    if [ -f .env ]; then
        persist_compose_files
    fi

    echo ""
    echo "Store: https://${SSL_DOMAIN}"
    echo "Admin: https://${SSL_DOMAIN}/admin"
    echo "HTTP challenge endpoint: http://${SSL_DOMAIN}/.well-known/acme-challenge/"
    echo "Auto-renewal: certbot service checks every $RENEW_INTERVAL (renews only near expiry)"
    echo ""
    print_admin_credentials
    # Skip the generic start below
    exit 0
fi

# ============================================================================
# START
# ============================================================================

echo -e "${BLUE}Starting containers...${NC}"
echo ""

# Container names follow the same defaulting chain as the compose files, so a
# non-default COMPOSE_PROJECT_NAME / *_CONTAINER_NAME stays consistent between
# the health checks below and the containers compose actually creates.
PROJECT_NAME="$(sanitize_project_name "${COMPOSE_PROJECT_NAME:-$(basename "$PWD")}")"
MARIADB_CT="${MARIADB_CONTAINER_NAME:-${PROJECT_NAME}_mariadb}"
REDIS_CT="${REDIS_CONTAINER_NAME:-${PROJECT_NAME}_redis}"
APACHE_CT="${APACHE_CONTAINER_NAME:-${PROJECT_NAME}_apache}"
NGINX_CT="${NGINX_CONTAINER_NAME:-${PROJECT_NAME}_nginx}"
MANTICORE_CT="${MANTICORE_CONTAINER_NAME:-${PROJECT_NAME}_manticore}"
SCHEDULER_CT="${SCHEDULER_CONTAINER_NAME:-${PROJECT_NAME}_scheduler}"
# Containers the stack cannot work without: the edge, the app, and every
# depends_on target. Checked for *existence* after `up` — see the repair step.
REQUIRED_CONTAINERS=("$MARIADB_CT" "$REDIS_CT" "$APACHE_CT" "$NGINX_CT" "$MANTICORE_CT" "$SCHEDULER_CT")

container_exists() {
    docker inspect --format '{{.Id}}' "$1" >/dev/null 2>&1
}

# Space-separated names of the required containers that do not exist at all
# (empty when the stack is complete).
missing_containers() {
    local ct

    for ct in "${REQUIRED_CONTAINERS[@]}"; do
        container_exists "$ct" || printf '%s ' "$ct"
    done

    return 0
}

# No `down` here: up --build recreates only the services whose config/image
# changed, so already-running services (mariadb, redis) stay up and the store
# does not experience a full-stack outage on every start/deploy.
# The chosen seed mode is passed for this run only — nothing is written to .env.
#
# A non-zero exit is *not* fatal here: `set -e` would otherwise abort before the
# repair step below, and a half-recreated stack (see the podman-compose note)
# exits 125 while most containers are healthy. The readiness wait that follows
# fails loudly when the stack really is unusable.
#
# `up` is bounded by a timeout. The podman-compose bug can also *hang* instead
# of exiting: the orphan pass deletes a dependency, and `up` then waits forever
# for `condition: service_healthy` on a container that no longer exists — the
# repair step below was never reached. A build of the apache image is the slow
# legitimate case, so the budget is generous (START_UP_TIMEOUT, default 30 min).
UP_TIMEOUT="${START_UP_TIMEOUT:-1800}"
if command -v timeout >/dev/null 2>&1; then
    UP_TIMEOUT_CMD=(timeout "$UP_TIMEOUT")
else
    UP_TIMEOUT_CMD=()
fi

if ! "${UP_TIMEOUT_CMD[@]}" env DOCKERCART_SEED_MODE="${SEED_MODE}" docker compose "${COMPOSE_FILES[@]}" up -d --build --remove-orphans; then
    echo -e "${YELLOW}⚠ 'up' exited with an error — checking whether the stack is complete anyway${NC}"
fi

# ============================================================================
# REPAIR A HALF-RECREATED STACK (podman-compose bug)
# ============================================================================
# podman-compose 1.6 can delete a container and never recreate it. `up` tears
# down only the services whose config hash changed (any edit to a compose file
# or to an interpolated .env value changes it), and its `--remove-orphans` pass
# then removes *every other container of the project* without comparing them
# with the compose file — a dependency such as redis dies for good, because the
# create loop skips anything that existed when `up` started. apache (and then
# nginx) cannot be created afterwards: `depends_on` becomes
# `--requires=<container>` and podman validates that flag at create time, so it
# fails with
#   Error: "dockercart_redis" is not a valid container, cannot be used as a
#   dependency
# and podman-compose exits 125. What survives is healthy, so the stack looks
# half-green instead of broken. One plain `up` repairs it — the deleted
# container no longer exists, so this run creates and starts it normally.
MISSING="$(missing_containers)"
if [ -n "$MISSING" ]; then
    echo -e "${YELLOW}⚠ Missing container(s) after 'up': ${MISSING% }${NC}"
    echo -e "${YELLOW}  Known podman-compose 1.6 bug: a partial recreate + '--remove-orphans'${NC}"
    echo -e "${YELLOW}  deletes a dependency container and never recreates it. Repairing...${NC}"

    if ! "${UP_TIMEOUT_CMD[@]}" env DOCKERCART_SEED_MODE="${SEED_MODE}" docker compose "${COMPOSE_FILES[@]}" up -d --no-build; then
        echo -e "${YELLOW}  the repair run failed too — see its output above${NC}"
    fi

    MISSING="$(missing_containers)"
    if [ -n "$MISSING" ]; then
        echo -e "${RED}❌ Still missing after the repair run: ${MISSING% }${NC}"
        echo -e "${RED}   Run 'docker compose ${COMPOSE_FILES[*]} up -d' by hand and read its output.${NC}"
        docker compose "${COMPOSE_FILES[@]}" ps || true
        exit 1
    fi

    echo -e "${GREEN}✓ All containers are present again${NC}"
fi

# ============================================================================
# BOUNDED READINESS WAIT
# ============================================================================
# `up -d` returns once containers are created, not when the app is usable.
# Wait for mariadb (healthy) and apache (healthy healthcheck) with a hard
# timeout so a broken stack fails loudly with diagnostics instead of hanging
# forever (e.g. podman-compose blocking on `condition: service_healthy` while
# mariadb stays unhealthy — which happens when .env contains nested ${VAR}
# references that podman-compose does not expand; keep .env flat, see
# .env.example). Tune with START_TIMEOUT (seconds, default 240).
START_TIMEOUT="${START_TIMEOUT:-240}"
# How long the edge may take to serve a real certificate (ACME is not instant).
CERT_TIMEOUT="${CERT_TIMEOUT:-60}"
# Host port probed for the served certificate. In Traefik mode this is the
# external Traefik's https entrypoint; 443 is omitted from the URL by design.
CERT_PROBE_PORT="${CERT_PROBE_PORT:-443}"

wait_for_healthy() {
    local name="$1" desc="$2"
    local deadline=$((SECONDS + START_TIMEOUT))
    while [ "$SECONDS" -lt "$deadline" ]; do
        local health
        health=$(docker inspect --format '{{.State.Health.Status}}' "$name" 2>/dev/null || true)
        if [ "$health" = "healthy" ]; then
            echo -e "${GREEN}✓ ${desc} is healthy${NC}"
            return 0
        fi
        sleep 3
    done
    return 1
}

echo -e "${YELLOW}Waiting for services to be ready (timeout ${START_TIMEOUT}s)...${NC}"
if ! wait_for_healthy "$MARIADB_CT" "MariaDB"; then
    echo -e "${RED}❌ MariaDB (${MARIADB_CT}) did not become healthy within ${START_TIMEOUT}s${NC}"
    echo -e "${RED}   Run 'docker logs ${MARIADB_CT} --tail 50' and check MARIADB_USER/MARIADB_PASSWORD in .env${NC}"
    docker inspect --format '  {{.Name}}: status={{.State.Status}} health={{.State.Health.Status}}' "$MARIADB_CT" 2>/dev/null || true
    exit 1
fi
if ! wait_for_healthy "$APACHE_CT" "Apache"; then
    echo -e "${RED}❌ Apache (${APACHE_CT}) did not become healthy within ${START_TIMEOUT}s${NC}"
    echo -e "${RED}   Run 'docker logs ${APACHE_CT} --tail 50' for the entrypoint/migration errors${NC}"
    docker inspect --format '  {{.Name}}: status={{.State.Status}} health={{.State.Health.Status}}' "$APACHE_CT" 2>/dev/null || true
    exit 1
fi
# nginx is where users land: without it the store answers 502/521 even though
# apache and mariadb are fine (e.g. its log bind mount is not writable).
if ! wait_for_healthy "$NGINX_CT" "nginx"; then
    echo -e "${RED}❌ nginx (${NGINX_CT}) did not become healthy within ${START_TIMEOUT}s${NC}"
    echo -e "${RED}   Run 'docker logs ${NGINX_CT} --tail 30' — a restart loop usually means${NC}"
    echo -e "${RED}   the config or the log/cache bind mounts are not usable by root.${NC}"
    docker inspect --format '  {{.Name}}: status={{.State.Status}} health={{.State.Health.Status}} restarts={{.RestartCount}}' "$NGINX_CT" 2>/dev/null || true
    docker logs "$NGINX_CT" --tail 30 2>&1 | sed 's/^/    /' || true
    exit 1
fi

# ============================================================================
# TRAEFIK + LET'S ENCRYPT — CERTIFICATE POST-CHECK
# ============================================================================
# Traefik requests the certificate on the first TLS handshake for the router
# host, so right after `up` the default certificate may still be served. A
# resolver-name mismatch and a failed HTTP-01 challenge look identical from
# here (Traefik's default self-signed cert), so read the certificate the edge
# actually presents and fail loudly instead of letting the operator discover it
# through a browser/Cloudflare 526.

# Raw TLS probe of the local edge for $1, empty when nothing listens.
probe_edge_cert() {
    local domain="$1"
    command -v openssl >/dev/null 2>&1 || return 0
    if command -v timeout >/dev/null 2>&1; then
        timeout 10 openssl s_client -connect "127.0.0.1:${CERT_PROBE_PORT}" \
            -servername "$domain" </dev/null 2>/dev/null
    else
        openssl s_client -connect "127.0.0.1:${CERT_PROBE_PORT}" \
            -servername "$domain" </dev/null 2>/dev/null
    fi
}

# `subject=CN = shop.example` of the served certificate, empty if unreachable.
edge_cert_subject() {
    probe_edge_cert "$1" | openssl x509 -noout -subject 2>/dev/null || true
}

# `notAfter=Jan  1 00:00:00 2027 GMT` of the served certificate.
edge_cert_enddate() {
    probe_edge_cert "$1" | openssl x509 -noout -enddate 2>/dev/null || true
}

# Wait up to CERT_TIMEOUT for a real certificate for $1.
#   returns 0 — issued, or the edge does not answer locally (nothing to judge
#               from this host: a warning is printed instead of a 60 s stall)
#   returns 1 — the edge keeps presenting Traefik's default self-signed cert
assert_edge_cert() {
    local domain="$1" deadline=$((SECONDS + CERT_TIMEOUT)) subject
    while [ "$SECONDS" -lt "$deadline" ]; do
        subject="$(edge_cert_subject "$domain")"
        if [ -z "$subject" ]; then
            echo -e "${YELLOW}⚠ Could not verify the certificate for ${domain}: nothing answered on 127.0.0.1:${CERT_PROBE_PORT}${NC}"
            echo -e "${YELLOW}  (Traefik on another host, or 443 not published here?) — check it in a browser.${NC}"
            return 0
        fi
        case "$subject" in
            *'TRAEFIK DEFAULT CERT'*) sleep 3 ;;
            *) echo -e "${GREEN}✓ Certificate for ${domain} is being served${NC}" ; return 0 ;;
        esac
    done
    echo -e "${RED}❌ Traefik still serves its DEFAULT self-signed certificate for ${domain}${NC}"
    echo -e "${RED}   Usual causes: TRAEFIK_CERTRESOLVER='${TRAEFIK_CERTRESOLVER:-letsencrypt}' is not a${NC}"
    echo -e "${RED}   resolver of the external Traefik, or the HTTP-01 challenge cannot reach it.${NC}"
    echo -e "${RED}   Inspect: docker logs <traefik> --tail 50 | grep -i 'certificate resolver\\|acme'${NC}"
    echo -e "${RED}   Behind Cloudflare this shows up as error 526 (SSL mode must be Full (strict)).${NC}"
    return 1
}

if [ "$SSL_MODE" = "letsencrypt" ] && [ "$TRAEFIK_MODE" = true ]; then
    if ! command -v openssl >/dev/null 2>&1; then
        echo -e "${YELLOW}⚠ openssl not installed — cannot verify the certificate Traefik serves${NC}"
    elif ! assert_edge_cert "${DOCKERCART_DOMAIN:-dockercart.local}"; then
        exit 1
    fi
fi

echo -e "${GREEN}✓ Containers started${NC}"
echo ""
echo -e "${BLUE}ℹ Migrations are applied automatically by the apache entrypoint${NC}"
echo -e "${BLUE}  (after the base schema from init.sql is imported). No separate${NC}"
echo -e "${BLUE}  step needed here — run 'make migrate' only to re-apply manually.${NC}"
echo ""

# ============================================================================
# STATUS & INFO
# ============================================================================

echo -e "${BLUE}📊 Status:${NC}"
docker compose "${COMPOSE_FILES[@]}" ps
echo ""

if [ "$TRAEFIK_MODE" = true ]; then
    echo -e "${GREEN}✅ DockerCart is running in Traefik mode!${NC}"
    echo ""
    echo -e "${BLUE}Production mode (Nginx proxy + Apache):${NC}"
    echo -e "  Network: ${GREEN}dockercart-network${NC}"
    echo -e "  Frontend: ${GREEN}Nginx (ports managed externally)${NC}"
    echo -e "  Backend:  ${GREEN}Apache (internal, port 80)${NC}"
    echo -e "  Database: ${GREEN}MariaDB (internal)${NC}"
    if [ "$SSL_MODE" = "letsencrypt" ]; then
        # Make the certificate state part of the start summary: "not issued" is
        # visible here instead of only in a browser / Cloudflare error page.
        CERT_END="$(edge_cert_enddate "${DOCKERCART_DOMAIN:-dockercart.local}" | sed 's/^notAfter=//')"
        if [ -n "$CERT_END" ]; then
            echo -e "  Cert:      ${GREEN}issued, valid until ${CERT_END}${NC}"
        else
            echo -e "  Cert:      ${YELLOW}not verified from this host (check your browser / Cloudflare)${NC}"
        fi
    fi
    echo ""
else
    echo -e "${GREEN}✅ DockerCart is running!${NC}"
    echo ""
    SITE_URL="$(store_effective_url)"
    SITE_HOST="${DOCKERCART_DOMAIN:-dockercart.local}"
    DB_HOST_PRINT="${DB_HOSTNAME:-mariadb}"
    DB_PORT_PRINT="${DB_PORT:-3306}"

    echo -e "  Site:      ${GREEN}${SITE_URL}${NC}"
    echo -e "  Admin:     ${GREEN}${SITE_URL%/}/admin${NC}"
    echo -e "  MariaDB:   ${GREEN}${DB_HOST_PRINT}:${DB_PORT_PRINT}${NC}"
    if [ "$SSL_MODE" = "self-signed" ]; then
        echo -e "  HTTPS:     ${GREEN}https://${SITE_HOST} (warning: self-signed)${NC}"
    fi
fi

echo ""
print_admin_credentials
echo -e "${BLUE}Database:${NC}"
echo -e "  Host:     ${GREEN}${DB_HOSTNAME:-mariadb}${NC}"
echo -e "  User:     ${GREEN}${DB_USERNAME:-dockercart}${NC}"
# The password is never echoed here: this output ends up in terminal scrollback,
# CI logs and pasted bug reports. It lives in .env (DB_PASSWORD) and is printed
# once by the wizard on the installation run.
echo -e "  Password: ${YELLOW}(see DB_PASSWORD in .env)${NC}"
echo ""
echo -e "${BLUE}Commands:${NC}"
echo -e "  Stop:     ${GREEN}docker compose down${NC}"
echo -e "  Logs:     ${GREEN}docker compose logs -f${NC}"
echo -e "  Shell:    ${GREEN}docker compose exec apache bash${NC}"
echo -e "  Doctor:   ${GREEN}make doctor${NC}  (containers, HTTP, DB, restart loops, edge cert)"
echo ""

if [ "$SSL_MODE" = "letsencrypt" ]; then
    echo -e "${YELLOW}ℹ Certificate renewal runs automatically${NC}"
    echo ""
fi

echo -e "${GREEN}For more commands: make help${NC}"
echo ""
