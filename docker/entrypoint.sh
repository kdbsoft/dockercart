#!/bin/bash
set -e

# Store URL resolution (docker/store-url.sh, shipped beside this script in the
# image). The store URL is DERIVED from DOCKERCART_DOMAIN + the public ports —
# an .env left with the template placeholder must never leak into config.php,
# robots.txt or oc_setting (http://dockercart.local assets on an HTTPS page are
# mixed content, and the host is unresolvable for visitors).
# shellcheck source-path=SCRIPTDIR
# shellcheck source=store-url.sh
. /usr/local/bin/store-url.sh

# ─────────────────────────────────────────────────────────────────────────────
# Права в bind-mount'ах (upload/, storage/)
#
# Каталоги лежат на хосте, а пишут в них четыре стороны: PHP/www-data, entrypoint
# от root (composer, config.php, robots.txt), OCMOD/GUI-обновлятор от www-data,
# FTP-контейнер (GID 50) и сам хостовый пользователь. Держим инвариант:
#
#   владелец  = хостовый пользователь  → хостовые git/редакторы пишут без sudo;
#   группа    = staff (GID 50)         → www-data и FTP-юзер пишут по группе;
#   каталоги  = SGID + g+rwx           → новые файлы наследуют группу staff;
#   файлы     = g+rw, без o+w          → вебрут не world-writable.
#
# Владелец зависит от userns:
#   * rootless (podman: в /proc/self/uid_map больше одной строки) — container-uid 0
#     И ЕСТЬ хостовый пользователь, поэтому владелец root;
#   * rootful — root это настоящий root, и chown в root:staff закрыл бы вебрут от
#     хостового пользователя (если он не в GID 50), поэтому берём uid владельца
#     самого bind-mount'а.
# Если вебрут уже принадлежит root'у (наследие старой схемы) — починить на хосте:
#   sudo chown -R "$USER:" upload storage
#
# Все проходы идемпотентны и гейтед: find обходит дерево, но chown/chgrp/chmod
# вызывается только для несовпавших файлов и батчами (`-exec ... +` вместо `\;` —
# иначе получается по процессу на файл). В устоявшемся состоянии ни один inode не
# перезаписывается; старая версия трогала ~12k файлов на каждый старт контейнера.
resolve_owner() {
	if [ -n "${OWNER:-}" ]; then
		return 0
	fi
	STAFF_GID="$(getent group staff | cut -d: -f3)"
	[ -n "$STAFF_GID" ] || STAFF_GID=50
	if [ "$(wc -l < /proc/self/uid_map 2>/dev/null || echo 1)" -gt 1 ]; then
		OWNER_UID=0
	else
		OWNER_UID="$(stat -c %u /var/www/html 2>/dev/null || echo 0)"
	fi
	OWNER="${OWNER_UID}:${STAFF_GID}"
}

# Владелец + группа, только для несовпавших файлов.
# .rclone.conf не трогаем: в нём S3-секреты, права задаёт ensure_rclone_config (600).
fix_ownership() {
	local path="$1"
	[ -e "$path" ] || return 0
	find "$path" -name '.rclone.conf' -prune -o ! -uid "$OWNER_UID" -exec chown -h "$OWNER_UID" {} + 2>/dev/null || true
	find "$path" -name '.rclone.conf' -prune -o ! -gid "$STAFF_GID" -exec chgrp -h "$STAFF_GID" {} + 2>/dev/null || true
}

# SGID + group-write: каталоги g+rwxs (новые файлы наследуют группу staff), файлы
# g+rw. Ничего не срезаем — exec-биты и хостовые режимы остаются как есть.
fix_group_access() {
	local path="$1"
	[ -d "$path" ] || return 0
	find "$path" -name '.rclone.conf' -prune -o -type d \( ! -perm -2000 -o ! -perm -070 \) -exec chmod g+rwxs {} + 2>/dev/null || true
	find "$path" -name '.rclone.conf' -prune -o -type f ! -perm -060 -exec chmod g+rw {} + 2>/dev/null || true
}

# В вебруте не должно быть world-writable файлов (мы таких не создаём, но хостовые
# права могли прийти любыми). o+r/o+x не выдаём: nginx статику не отдаёт сам —
# всё проксируется в Apache, который читает файлы как www-data (см. nginx conf).
fix_no_world_write() {
	local path="$1"
	[ -d "$path" ] || return 0
	find "$path" -perm -002 -exec chmod o-w {} + 2>/dev/null || true
}

# Fix permissions for mounted volumes (они приходят с правами хоста)
fix_permissions() {
	echo "Fixing permissions for mounted volumes..."
	resolve_owner

	# Жёсткое требование (работает и без root — chmod по своим файлам).
	fix_no_world_write /var/www/html

	if [ -d "/var/www/storage" ]; then
		# Ensure writable storage subdirs exist even when the host bind mount
		# was auto-created empty by docker (fresh clone / first server install),
		# which would otherwise shadow the dirs pre-built into the image.
		for d in cache logs download upload modification session backup documents/invoices documents/product logs/scheduler; do
			mkdir -p "/var/www/storage/$d" 2>/dev/null || true
		done
		mkdir -p /var/www/storage/documents/invoices 2>/dev/null || true
	fi

	# ---- Extended permissions (run when we are root) ----
	if [ "$(id -u)" -eq 0 ]; then
		# Владелец — хостовый пользователь (в rootless это container-root), группа —
		# staff (см. комментарий выше); правим только то, что реально разъехалось.
		fix_ownership /var/www/html
		fix_ownership /var/www/storage

		# SGID + group-write: www-data (и FTP, и хостовый пользователь) пишут в image/,
		# storage/ и в файлы вебрута — как это делал chmod -R 2775/664, но без o+r и
		# без срезки exec-битов.
		fix_group_access /var/www/html
		fix_group_access /var/www/storage

		# Session files carry authentication state (customer_id, admin user_id,
		# cart). Older releases created them 0644, i.e. readable by every local
		# user of the host; strip world access only (group rw stays — www-data
		# reaches storage through the staff group). Gated by -perm so nothing is
		# touched once the mode is settled. No -maxdepth: this must cover both the
		# legacy flat files at the top and the sharded <a>/<b>/sess_* ones
		# (Session\File::pathFor).
		find /var/www/storage/session -type f -name 'sess_*' -perm -004 -exec chmod o-rwx {} + 2>/dev/null || true

		# Application logs (error.log, webhook.log, scheduler/*) contain PII and
		# tokens: not world-readable. Group rw stays — www-data is in the staff
		# group and writes these files through it; 0640 would lock the app out of
		# its own log. Setgid stays on the directory so new files inherit staff.
		# `Log` re-applies 0660 on open so files created between restarts keep
		# the mode too.
		if [ -d /var/www/storage/logs ]; then
			chgrp staff /var/www/storage/logs 2>/dev/null || true
			# Symbolic so the setgid bit (group inheritance for new log files) is
			# left alone: a numeric mode would clear it, and on rootless setups
			# with an unmapped subgid it cannot be set back from inside.
			chmod o-rwx /var/www/storage/logs 2>/dev/null || true
			# Unconditional: this also repairs files whose group-write bit was
			# stripped (0640), which would lock www-data out of its own log (it
			# writes through the staff group).
			find /var/www/storage/logs -type f \( -name '*.log' -o -name '*.txt' \) -exec chgrp staff {} + -exec chmod g+rw,o-rwx {} + 2>/dev/null || true
		fi
		# The storage root holds sessions, logs and uploads: no world access.
		chmod o-rwx /var/www/storage 2>/dev/null || true

        # Git exclude file for extension installer (mounted from host .git/info/exclude)
        if [ -f "/var/www/git-exclude" ]; then
            chmod 666 /var/www/git-exclude 2>/dev/null || true
        else
            touch /var/www/git-exclude 2>/dev/null || true
            chmod 666 /var/www/git-exclude 2>/dev/null || true
        fi

        # Make VERSION writable by www-data so the GUI "System Update" worker can
        # rewrite it in place (it lives in the rw ./upload bind mount). Отдельный
        # chown/chmod тут не нужен — VERSION уже покрыт fix_ownership (владелец —
        # хостовый пользователь) и fix_group_access (группа staff с g+rw).

        # Diagnostic write test
        if ! su -s /bin/sh www-data -c 'touch /var/www/html/image/cache/.perm_test && rm -f /var/www/html/image/cache/.perm_test' 2>/dev/null; then
            echo "WARNING: /var/www/html/image/cache is still not writable by www-data."
            echo "WARNING: Check host-side ownership/ACL on bind mount: ./upload/image/cache"
        fi
        if ! su -s /bin/sh www-data -c 'touch /var/www/storage/cache/.perm_test && rm -f /var/www/storage/cache/.perm_test' 2>/dev/null; then
            echo "WARNING: /var/www/storage/cache is still not writable by www-data."
            echo "WARNING: Check host-side ownership/ACL on bind mount: ./storage"
        fi
    else
		echo "WARNING: not running as root, skipping ownership changes."
		echo "Ensure host ownership/group for bind mounts (upload/storage) allows write by group www-data."
	fi

	echo "Permissions fixed!"
}

# Install Composer dependencies when composer.lock changes
install_composer_deps() {
	if [ ! -f /var/www/composer.lock ]; then
		return
	fi

	LOCK_HASH=$(md5sum /var/www/composer.lock | cut -d' ' -f1)
	STORED_HASH=""
	HASH_FILE="/var/www/storage/vendor/.lock_hash"

	if [ -f "$HASH_FILE" ]; then
		STORED_HASH=$(cat "$HASH_FILE")
	fi

	if [ "$LOCK_HASH" = "$STORED_HASH" ]; then
		echo "Composer dependencies up to date."
		return
	fi

	# Serialize concurrent installs: apache, scheduler and backup-worker share
	# the same storage/vendor bind mount and could run composer install at the
	# same time right after a lock file change. The lock is held for the whole
	# install; the hash is re-checked inside it so a second container that
	# waited its turn does not install again.
	LOCK_FILE="/var/www/storage/.composer-install.lock"
	if ! (
		flock -x 9
		if [ "$(md5sum /var/www/composer.lock | cut -d' ' -f1)" != "$(cat "$HASH_FILE" 2>/dev/null || echo '')" ]; then
			echo "composer.lock changed — installing dependencies..."
			cd /var/www && composer install --no-dev --optimize-autoloader --no-interaction
		fi
	) 9>"$LOCK_FILE"; then
		echo "ERROR: Composer install failed!"
		exit 1
	fi
	echo "$LOCK_HASH" > "$HASH_FILE"
	chmod 664 "$HASH_FILE" 2>/dev/null || true
	echo "Composer dependencies installed."
}

# Функция для ожидания MariaDB
wait_for_mysql() {
    echo "Waiting for MariaDB to be ready..."
    local max_attempts=30
    local attempt=0

    # Используем mysqladmin ping для проверки доступности MariaDB (без SSL)
    until MYSQL_PWD="${DB_PASSWORD:-dockercart_password}" mysqladmin ping -h"${DB_HOSTNAME:-mariadb}" -u"${DB_USERNAME:-dockercart}" --skip-ssl 2>/dev/null; do
        attempt=$((attempt + 1))
        if [ $attempt -ge $max_attempts ]; then
            echo "ERROR: MariaDB did not become available in time!"
            exit 1
        fi
        echo "MariaDB is unavailable (attempt $attempt/$max_attempts) - sleeping"
        sleep 3
    done

    # Дополнительная проверка что MariaDB действительно готова принимать запросы
    echo "MariaDB is responding, checking database readiness..."
    until MYSQL_PWD="${DB_PASSWORD:-dockercart_password}" mysql -h"${DB_HOSTNAME:-mariadb}" -u"${DB_USERNAME:-dockercart}" --skip-ssl -e "SELECT 1" >/dev/null 2>&1; do
        attempt=$((attempt + 1))
        if [ $attempt -ge $max_attempts ]; then
            echo "ERROR: MariaDB database is not ready!"
            exit 1
        fi
        echo "Database not ready yet (attempt $attempt/$max_attempts) - sleeping"
        sleep 2
    done

    echo "MariaDB is up and running!"
}

# Первичная раскладка robots.txt. После этого файл управляется из админки
# (Система -> Индексация), поэтому здесь он только создаётся, если его ещё
# нет — при каждом рестарте существующий файл не перезаписывается, иначе
# правки из админки терялись бы. Единственное исключение — строка Sitemap с
# хостом-плейсхолдером: такой файл мог быть засеян до того, как оператор задал
# реальный домен, и до сих пор указывал поисковикам на dockercart.local
# (store_robots_fix_sitemap, docker/store-url.sh).
ensure_robots_txt() {
    resolve_owner
    local robots_file="${ROBOTS_FILE:-/var/www/html/robots.txt}"
    local url status note

    url="$(store_effective_url)"
    url="${url%/}"

    if [ -f "$robots_file" ]; then
        # The file is the admin's, but a placeholder host in it is not: repair
        # that single line, everything else stays exactly as saved.
        if store_robots_fix_sitemap "$robots_file" "$url"; then
            echo "$robots_file: sitemap line updated to ${url}/sitemap.xml"
        else
            echo "$robots_file already exists - leaving it as is (managed from admin)."
        fi

        return 0
    fi

    echo "Seeding $robots_file ..."

    # Indexing switched off in the admin (System -> Indexing) must survive the
    # file going missing: seeding the allow template would silently switch
    # indexing back on. config_indexing_status is authoritative; an absent row
    # means "never saved", which the admin treats as enabled.
    status=$(MYSQL_PWD="${DB_PASSWORD:-dockercart_password}" mysql -h"${DB_HOSTNAME:-mariadb}" \
        -u"${DB_USERNAME:-dockercart}" --skip-ssl -N -B \
        -e "SELECT COALESCE(\`value\`,'1') FROM \`${DB_PREFIX:-oc_}setting\` WHERE \`key\` = 'config_indexing_status' AND store_id = 0 LIMIT 1" \
        "${DB_DATABASE:-dockercart}" 2>/dev/null || true)

    if [ "${status:-1}" = "0" ]; then
        printf 'User-agent: *\nDisallow: /\n' > "$robots_file"
        note="indexing disabled, see System -> Indexing"
    else
        # Seed only, and always for the URL the store really answers on (https when
        # TLS is enabled) — see docker/store-url.sh.
        cat > "$robots_file" <<-EOF
	User-agent: *
	Allow: /catalog/view/javascript/
	Allow: /catalog/view/theme/
	Allow: /image/

	Disallow: /admin/
	Disallow: /system/
	Disallow: /storage/
	Disallow: /tool-
	Disallow: /*/tool-
	Disallow: /account-
	Disallow: /*/account-
	Disallow: /checkout-
	Disallow: /*/checkout-
	Disallow: /affiliate-
	Disallow: /*/affiliate-
	Disallow: /product-search
	Disallow: /*/product-search
	Disallow: /product-compare
	Disallow: /*/product-compare
	Disallow: /*?*sort=
	Disallow: /*?*order=
	Disallow: /*?*limit=
	Disallow: /*?*page=
	Disallow: /*?*tracking=
	Disallow: /*?*utm_

	Sitemap: ${url}/sitemap.xml
	EOF
        note="sitemap: ${url}/sitemap.xml"
    fi

    if [ "$(id -u)" -eq 0 ]; then
        chown "$OWNER" "$robots_file" 2>/dev/null || true
        chmod 664 "$robots_file" 2>/dev/null || true
    fi

    echo "$robots_file seeded (${note})"
}

# Inject the resolved store URL into generated config files (see
# docker/store-url.sh). config.php therefore carries literals: the CLI workers
# that load it need no URL environment, and no process can disagree with the
# web app about which host the store lives on.
#
# HTTP_SERVER/HTTP_CATALOG mirror HTTPS_* when TLS is enabled: legacy code still
# concatenates the HTTP_* constants directly (OpenCart templates, third-party
# extensions, mail links) and would emit mixed content on an https store.
# Duplicating the effective URL here is the compatibility shim; with TLS off
# both stay plain http.
apply_store_url() {
    resolve_store_urls

    local url="${STORE_HTTP_URL}"
    local ssl_url="${STORE_HTTP_URL}"
    if [ "${STORE_SSL_ENABLED}" = "true" ]; then
        url="${STORE_HTTPS_URL}"
        ssl_url="${STORE_HTTPS_URL}"
    fi

    local file
    for file in "$@"; do
        sed -i -e "s|__DC_STORE_URL__|${url}|g" -e "s|__DC_STORE_SSL_URL__|${ssl_url}|g" "$file"
        if grep -q '__DC_STORE' "$file"; then
            echo "ERROR: unresolved store URL marker left in ${file}" >&2
            return 1
        fi
    done

    echo "Store URL: ${url} (https: ${ssl_url})"
}

# Гарантированно создаем config.php файлы (если их нет на хосте/в bind mount)
ensure_app_configs() {
    resolve_owner
    local root_config="/var/www/html/config.php"
    local admin_config="/var/www/html/admin/config.php"

    echo "Regenerating $root_config ..."
    cat > "$root_config" <<'PHP'
<?php
// * Catalog Configuration File

$env = static function (string $key, string $default): string {
	$value = getenv($key);

	return ($value === false || $value === '') ? $default : $value;
};

// Store URL — resolved by this entrypoint (docker/store-url.sh) from
// DOCKERCART_DOMAIN + the public ports + the SSL flag, then injected as a
// literal below. CLI workers (bin/, cron/) load this same file and must not
// depend on URL environment variables existing in their container.

// HTTP (mirrors HTTPS_SERVER on an https store — see apply_store_url)
define('HTTP_SERVER', '__DC_STORE_URL__');

// HTTPS (equals HTTP_SERVER when TLS is disabled)
define('HTTPS_SERVER', '__DC_STORE_SSL_URL__');


// DIR
define('DIR_APPLICATION', '/var/www/html/catalog/');
define('DIR_SYSTEM', '/var/www/html/system/');
define('DIR_IMAGE', '/var/www/html/image/');
define('DIR_STORAGE', '/var/www/storage/');
define('DIR_LANGUAGE', DIR_APPLICATION . 'language/');
define('DIR_TEMPLATE', DIR_APPLICATION . 'view/theme/');
define('DIR_CONFIG', DIR_SYSTEM . 'config/');
define('DIR_CACHE', DIR_STORAGE . 'cache/');
define('DIR_DOWNLOAD', DIR_STORAGE . 'download/');
define('DIR_LOGS', DIR_STORAGE . 'logs/');
define('DIR_MODIFICATION', DIR_STORAGE . 'modification/');
define('DIR_SESSION', DIR_STORAGE . 'session/');
define('DIR_UPLOAD', DIR_STORAGE . 'upload/');

// DB
define('DB_DRIVER', 'mysqli');
define('DB_HOSTNAME', $env('DB_HOSTNAME', 'mariadb'));
define('DB_USERNAME', $env('DB_USERNAME', 'dockercart'));
define('DB_PASSWORD', $env('DB_PASSWORD', 'dockercart_password'));
define('DB_DATABASE', $env('DB_DATABASE', 'dockercart'));
define('DB_PORT', $env('DB_PORT', '3306'));
define('DB_PREFIX', $env('DB_PREFIX', 'oc_'));

// Cache
$cache_engine = $env('CACHE_ENGINE', 'redis');
if ($cache_engine === 'redis' && !class_exists('Redis', false)) {
	$cache_engine = 'file';
}
define('CACHE_ENGINE', $cache_engine);
define('REDIS_HOSTNAME', $env('REDIS_HOSTNAME', 'redis'));
define('REDIS_PORT', $env('REDIS_PORT', '6379'));
define('REDIS_PASSWORD', $env('REDIS_PASSWORD', 'dockercart_redis_pass'));
define('CACHE_PREFIX', $env('CACHE_PREFIX', 'oc_'));
define('IMAGE_MAX_DIMENSION', getenv('IMAGE_MAX_DIMENSION') ?: '2560');

// Session
// Sessions live in /var/www/storage/session (persistent bind mount) by
// default — Redis is cache-only and loses all data on restart (no AOF).
define('SESSION_ENGINE', $env('SESSION_ENGINE', 'file'));
PHP

    echo "Regenerating $admin_config ..."
    mkdir -p /var/www/html/admin
    cat > "$admin_config" <<'PHP'
<?php
// * Admin Configuration File

$env = static function (string $key, string $default): string {
	$value = getenv($key);

	return ($value === false || $value === '') ? $default : $value;
};

// Store URL — injected by the entrypoint (see the catalog config above).

// HTTP (mirrors HTTPS_* on an https store — see apply_store_url)
define('HTTP_SERVER', '__DC_STORE_URL__admin/');
define('HTTP_CATALOG', '__DC_STORE_URL__');

// HTTPS (equals HTTP when TLS is disabled)
define('HTTPS_SERVER', '__DC_STORE_SSL_URL__admin/');
define('HTTPS_CATALOG', '__DC_STORE_SSL_URL__');

// DIR
define('DIR_APPLICATION', '/var/www/html/admin/');
define('DIR_SYSTEM', '/var/www/html/system/');
define('DIR_IMAGE', '/var/www/html/image/');
define('DIR_STORAGE', '/var/www/storage/');
define('DIR_CATALOG', '/var/www/html/catalog/');
define('DIR_LANGUAGE', DIR_APPLICATION . 'language/');
define('DIR_TEMPLATE', DIR_APPLICATION . 'view/template/');
define('DIR_CONFIG', DIR_SYSTEM . 'config/');
define('DIR_CACHE', DIR_STORAGE . 'cache/');
define('DIR_DOWNLOAD', DIR_STORAGE . 'download/');
define('DIR_LOGS', DIR_STORAGE . 'logs/');
define('DIR_MODIFICATION', DIR_STORAGE . 'modification/');
define('DIR_SESSION', DIR_STORAGE . 'session/');
define('DIR_UPLOAD', DIR_STORAGE . 'upload/');
define('GIT_EXCLUDE_FILE', '/var/www/git-exclude');

// DB
define('DB_DRIVER', 'mysqli');
define('DB_HOSTNAME', $env('DB_HOSTNAME', 'mariadb'));
define('DB_USERNAME', $env('DB_USERNAME', 'dockercart'));
define('DB_PASSWORD', $env('DB_PASSWORD', 'dockercart_password'));
define('DB_DATABASE', $env('DB_DATABASE', 'dockercart'));
define('DB_PORT', $env('DB_PORT', '3306'));
define('DB_PREFIX', $env('DB_PREFIX', 'oc_'));

// Cache
$cache_engine = $env('CACHE_ENGINE', 'redis');
if ($cache_engine === 'redis' && !class_exists('Redis', false)) {
	$cache_engine = 'file';
}
define('CACHE_ENGINE', $cache_engine);
define('REDIS_HOSTNAME', $env('REDIS_HOSTNAME', 'redis'));
define('REDIS_PORT', $env('REDIS_PORT', '6379'));
define('REDIS_PASSWORD', $env('REDIS_PASSWORD', 'dockercart_redis_pass'));
define('CACHE_PREFIX', $env('CACHE_PREFIX', 'oc_'));
define('IMAGE_MAX_DIMENSION', getenv('IMAGE_MAX_DIMENSION') ?: '2560');

// Session
// Sessions live in /var/www/storage/session (persistent bind mount) by
// default — Redis is cache-only and loses all data on restart (no AOF).
define('SESSION_ENGINE', $env('SESSION_ENGINE', 'file'));
PHP

    # Resolve the store URL once and inject it into both generated configs.
    apply_store_url "$root_config" "$admin_config"

    # API front controller reuses the admin application config (same constants,
    # same DB/cache/session credentials) and only adds its own DIR.
    local api_config="/var/www/html/api/config.php"

    echo "Regenerating $api_config ..."
    mkdir -p /var/www/html/api
    cat > "$api_config" <<'PHP'
<?php
// * API Configuration File
//
// Generated by docker/entrypoint.sh. The REST API deliberately shares the admin
// application config: DIR_APPLICATION must point at upload/admin/ so the api
// app resolves the admin models, and HTTP_*/DB_*/CACHE_* must match the panel.

require_once dirname(__DIR__) . '/admin/config.php';

define('DIR_API', __DIR__ . '/');
PHP

    # Store API front controller reuses the admin application config too (same
    # constants, same DB/cache/session credentials) and only adds its own DIR.
    local store_api_config="/var/www/html/store-api/config.php"

    echo "Regenerating $store_api_config ..."
    mkdir -p /var/www/html/store-api
    cat > "$store_api_config" <<'PHP'
<?php
// * Store API Configuration File
//
// Generated by docker/entrypoint.sh. The customer REST API deliberately shares
// the admin application config: DIR_APPLICATION must point at upload/admin/ so
// the store_api app resolves the admin models, and HTTP_*/DB_*/CACHE_* must match
// the panel.

require_once dirname(__DIR__) . '/admin/config.php';

define('DIR_STORE_API', __DIR__ . '/');
PHP

    if [ "$(id -u)" -eq 0 ]; then
        # Владелец — хостовый пользователь (иначе config.php не читается с хоста),
        # группа — www-data: 640 → БД-креды доступны только www-data и владельцу.
        chown "${OWNER%:*}:www-data" "$root_config" "$admin_config" "$api_config" "$store_api_config" 2>/dev/null || true
        chmod 640 "$root_config" "$admin_config" "$api_config" "$store_api_config" 2>/dev/null || true
    fi
}

# Инициализация БД (fallback — если MariaDB пропустила init скрипты из-за существующего volume)
initialize_database() {
    local db_host="${DB_HOSTNAME:-mariadb}"
    local db_user="${DB_USERNAME:-dockercart}"
    local db_pass="${DB_PASSWORD:-dockercart_password}"
    local db_name="${DB_DATABASE:-dockercart}"
    local db_prefix="${DB_PREFIX:-oc_}"
    local admin_user="${ADMIN_USERNAME:-admin}"
    local admin_pass="${ADMIN_PASSWORD:-admin123}"
    local admin_email="${ADMIN_EMAIL:-admin@example.com}"

    echo "Checking if database needs initialization..."

    # Если БД уже была проинициализирована ранее (маркер в oc_setting),
    # никогда не запускаем очистку демо-данных — защита от повторного
    # срабатывания на рабочем магазине.
    local seed_marker
    seed_marker=$(MYSQL_PWD="${db_pass}" mysql -h"${db_host}" -u"${db_user}" --skip-ssl \
        -N -B -e "SELECT COUNT(*) FROM \`${db_prefix}setting\` WHERE \`key\` = 'config_dockercart_seed_mode' AND store_id = 0" \
        "${db_name}" 2>/dev/null || echo "0")
    seed_marker="$(echo "${seed_marker}" | tr -d '[:space:]')"

    # Проверяем, есть ли таблицы в БД
    local table_count
    table_count=$(MYSQL_PWD="${db_pass}" mysql -h"${db_host}" -u"${db_user}" --skip-ssl \
        -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${db_name}'" \
        2>/dev/null || echo "0")
    table_count="$(echo "${table_count}" | tr -d '[:space:]')"

    if [ "${table_count}" != "0" ] && [ "${table_count}" != "NULL" ]; then
        echo "Database already has ${table_count} tables — skipping initialization."
        return 0
    fi

    # БД пуста — инициализируем
    echo "Database is empty. Initializing from seed SQL..."

    local seed_sql="/opt/dockercart-seed/init.sql"
    if [ ! -f "${seed_sql}" ]; then
        echo "ERROR: Seed SQL not found at ${seed_sql}" >&2
        return 1
    fi

    echo "Importing seed SQL into database '${db_name}'..."
    if ! MYSQL_PWD="${db_pass}" mysql -h"${db_host}" -u"${db_user}" --skip-ssl "${db_name}" < "${seed_sql}"; then
        echo "ERROR: Failed to import seed SQL" >&2
        return 1
    fi
    echo "Seed SQL imported successfully (${table_count} tables)."

    # Bootstrap: admin user, API key, store settings
    resolve_store_urls
    local url="${STORE_HTTP_URL}"
    local ssl_url="${STORE_HTTP_URL}"
    if [ "${STORE_SSL_ENABLED}" = "true" ]; then
        ssl_url="${STORE_HTTPS_URL}"
    fi

    echo "Applying DockerCart bootstrap settings..."
    local admin_hash
    admin_hash=$(php -r "echo password_hash('${admin_pass}', PASSWORD_ARGON2ID);")

    MYSQL_PWD="${db_pass}" mysql -h"${db_host}" -u"${db_user}" --skip-ssl "${db_name}" <<SQL
SET NAMES utf8mb4;

DELETE FROM \`${db_prefix}user\` WHERE user_id = 1;
INSERT INTO \`${db_prefix}user\` \
  (user_id, user_group_id, username, salt, password, firstname, lastname, email, image, code, ip, status, date_added) \
VALUES \
  (1, 1, '${admin_user}', '', \
   '${admin_hash}', \
   'DockerCart', 'Admin', '${admin_email}', '', '', '', 1, NOW());

DELETE FROM \`${db_prefix}setting\` WHERE \`key\` IN ('config_email', 'config_url', 'config_ssl', 'config_encryption', 'config_onboarding_email_default');
INSERT INTO \`${db_prefix}setting\` (store_id, \`code\`, \`key\`, \`value\`, serialized) VALUES
  (0, 'config', 'config_email', '${admin_email}', 0),
  (0, 'config', 'config_url', '${url}', 0),
  (0, 'config', 'config_ssl', '${ssl_url}', 0),
  (0, 'config', 'config_encryption', REPLACE(UUID(), '-', ''), 0),
  (0, 'config', 'config_onboarding_email_default', '${admin_email}', 0);
SQL
    echo "DockerCart bootstrap finished."

    # Записываем маркер установки — защита от повторной очистки демо-данных
    # на рабочем магазине (см. проверку seed_marker выше).
    MYSQL_PWD="${db_pass}" mysql -h"${db_host}" -u"${db_user}" --skip-ssl "${db_name}" <<SQL
INSERT INTO \`${db_prefix}setting\` (store_id, \`code\`, \`key\`, \`value\`, serialized)
SELECT 0, 'config', 'config_dockercart_seed_mode', '${DOCKERCART_SEED_MODE:-demo}', 0
WHERE NOT EXISTS (SELECT 1 FROM \`${db_prefix}setting\` WHERE \`key\` = 'config_dockercart_seed_mode' AND store_id = 0);
SQL

    # Clean install mode: strip demo content. Runs only inside the
    # "database is empty" branch AND only when this database was never
    # initialized before (no seed marker) — so an existing production
    # database can never reach this code.
    if [ "${DOCKERCART_SEED_MODE:-demo}" = "clean" ] && [ "${seed_marker}" = "0" ]; then
        local clean_sql="/opt/dockercart-seed/clean_demo.sql"
        if [ ! -f "${clean_sql}" ]; then
            echo "ERROR: Clean SQL not found at ${clean_sql}" >&2
            return 1
        fi
        echo "DOCKERCART_SEED_MODE=clean — removing demo data..."
        if ! MYSQL_PWD="${db_pass}" mysql -h"${db_host}" -u"${db_user}" --skip-ssl "${db_name}" < "${clean_sql}"; then
            echo "ERROR: Failed to remove demo data" >&2
            return 1
        fi
        echo "Demo data removed."
    elif [ "${DOCKERCART_SEED_MODE:-demo}" = "clean" ] && [ "${seed_marker}" != "0" ]; then
        echo "WARNING: DOCKERCART_SEED_MODE=clean but database was already initialized — skipping demo cleanup."
    fi
}

# Гарантирует наличие config_encryption (пустой ключ ломает шифрование сессий/паролей)
ensure_encryption_key() {
    local db_host="${DB_HOSTNAME:-mariadb}"
    local db_user="${DB_USERNAME:-dockercart}"
    local db_pass="${DB_PASSWORD:-dockercart_password}"
    local db_name="${DB_DATABASE:-dockercart}"
    local db_prefix="${DB_PREFIX:-oc_}"

    MYSQL_PWD="${db_pass}" mysql -h"${db_host}" -u"${db_user}" --skip-ssl "${db_name}" <<SQL
SET NAMES utf8mb4;
UPDATE \`${db_prefix}setting\` SET \`value\` = REPLACE(UUID(), '-', '')
WHERE \`key\` = 'config_encryption' AND store_id = 0
  AND (\`value\` IS NULL OR \`value\` = '');
SQL
}

# Если админ (user_id=1) всё ещё несёт плейсхолдер-пароль из init.sql
# (PASSWORD_PLACEHOLDER, ставится make dump-init и живёт в репозитории),
# заменяем его на хэш из ADMIN_PASSWORD. Срабатывает на каждом boot, но
# пишет только когда найден плейсхолдер — магазины с реальным паролем,
# сменившимся в админке, не затираются.
ensure_admin_password() {
    local db_host="${DB_HOSTNAME:-mariadb}"
    local db_user="${DB_USERNAME:-dockercart}"
    local db_pass="${DB_PASSWORD:-dockercart_password}"
    local db_name="${DB_DATABASE:-dockercart}"
    local db_prefix="${DB_PREFIX:-oc_}"
    local admin_user="${ADMIN_USERNAME:-admin}"
    local admin_pass="${ADMIN_PASSWORD:-admin123}"
    local admin_email="${ADMIN_EMAIL:-admin@example.com}"

    local current_password
    current_password=$(MYSQL_PWD="${db_pass}" mysql -h"${db_host}" -u"${db_user}" --skip-ssl \
        -N -B -e "SELECT \`password\` FROM \`${db_prefix}user\` WHERE user_id = 1" \
        "${db_name}" 2>/dev/null || true)

    if [ -n "${current_password}" ] && [ "${current_password}" = "PASSWORD_PLACEHOLDER" ]; then
        local admin_hash
        admin_hash=$(php -r "echo password_hash('${admin_pass}', PASSWORD_ARGON2ID);")

        MYSQL_PWD="${db_pass}" mysql -h"${db_host}" -u"${db_user}" --skip-ssl "${db_name}" <<SQL
SET NAMES utf8mb4;
UPDATE \`${db_prefix}user\`
SET \`username\` = '${admin_user}', \`password\` = '${admin_hash}', \`email\` = '${admin_email}'
WHERE \`user_id\` = 1;
SQL
        echo "Admin password bootstrapped from ADMIN_PASSWORD (placeholder replaced)."
    fi
}

# Синхронизирует config_url / config_ssl в oc_setting с разрешёнными URL
# (docker/store-url.sh).
#
# ОБА ключа обязательны: страницы отдают ссылки на картинки/логотип из
# config_ssl (ModelToolImage, common/header), поэтому http-адрес в config_ssl
# при работающем TLS — это mixed content на каждой странице магазина, а не
# «косметика». Раньше сравнивался только config_url, поэтому такая рассинхронизация
# жила вечно: строка ниже печатала «up to date» и не трогала config_ssl.
ensure_store_url() {
    local db_host="${DB_HOSTNAME:-mariadb}"
    local db_user="${DB_USERNAME:-dockercart}"
    local db_pass="${DB_PASSWORD:-dockercart_password}"
    local db_name="${DB_DATABASE:-dockercart}"
    local db_prefix="${DB_PREFIX:-oc_}"

    resolve_store_urls

    local url="${STORE_HTTP_URL}"
    local ssl_url="${STORE_HTTP_URL}"
    if [ "${STORE_SSL_ENABLED}" = "true" ]; then
        ssl_url="${STORE_HTTPS_URL}"
    fi

    # Одно чтение на оба ключа: '|' — безопасный разделитель (URL его не содержит).
    local current
    current=$(MYSQL_PWD="${db_pass}" mysql -h"${db_host}" -u"${db_user}" --skip-ssl \
        -N -B -e "SELECT COALESCE(MAX(CASE WHEN \`key\` = 'config_url' THEN \`value\` END), '') AS u, COALESCE(MAX(CASE WHEN \`key\` = 'config_ssl' THEN \`value\` END), '') AS s FROM \`${db_prefix}setting\` WHERE \`key\` IN ('config_url', 'config_ssl') AND store_id = 0" \
        "${db_name}" 2>/dev/null | tr '\t' '|' || true)

    if [ "${current}" = "${url}|${ssl_url}" ]; then
        return 0
    fi

    echo "Updating store URL: ${url} (https: ${ssl_url})"
    MYSQL_PWD="${db_pass}" mysql -h"${db_host}" -u"${db_user}" --skip-ssl "${db_name}" <<SQL
SET NAMES utf8mb4;
DELETE FROM \`${db_prefix}setting\` WHERE \`key\` IN ('config_url', 'config_ssl') AND store_id = 0;
INSERT INTO \`${db_prefix}setting\` (store_id, \`code\`, \`key\`, \`value\`, serialized) VALUES
  (0, 'config', 'config_url', '${url}', 0),
  (0, 'config', 'config_ssl', '${ssl_url}', 0);
SQL
    echo "Store URL updated."
}

# Регенерация sitemap.xml при смене URL магазина.
#
# В карте сайта зашиты абсолютные <loc>/hreflang. Файл в .gitignore, задачи в
# планировщике по умолчанию нет — после переезда (локальный стенд -> сервер)
# карта указывала бы на старый хост месяцами. Последний применённый URL храним в
# storage/ (bind mount), а НЕ в oc_setting: сохранение настроек магазина идёт
# через editSetting('config', …), который удаляет все строки code='config'.
ensure_sitemap_matches_url() {
    # Paths are overridable so the case in tools/tests can exercise the state
    # machine without a container (same defaults in production).
    local marker="${SITEMAP_URL_MARKER:-/var/www/storage/.applied_store_url}"
    local generator="${SITEMAP_GENERATOR:-/var/www/html/bin/dockercart_sitemap_generate.php}"
    local effective applied status

    effective="$(store_effective_url)"
    effective="${effective%/}"

    applied=""
    [ -f "$marker" ] && applied="$(tr -d '[:space:]' < "$marker" 2>/dev/null || true)"

    # Ничего не менялось — не трогаем карту (и её mtime).
    if [ "$applied" = "$effective" ]; then
        return 0
    fi

    if [ ! -f "$generator" ]; then
        return 0
    fi

    status=$(MYSQL_PWD="${DB_PASSWORD:-dockercart_password}" mysql -h"${DB_HOSTNAME:-mariadb}" \
        -u"${DB_USERNAME:-dockercart}" --skip-ssl -N -B \
        -e "SELECT COALESCE(\`value\`,'0') FROM \`${DB_PREFIX:-oc_}setting\` WHERE \`key\` = 'module_dockercart_sitemap_status' AND store_id = 0 LIMIT 1" \
        "${DB_DATABASE:-dockercart}" 2>/dev/null || true)

    # Запоминаем ДО генерации: сломанный прогон не должен повторяться на каждом боте.
    if ! printf '%s\n' "$effective" > "$marker" 2>/dev/null; then
        echo "WARNING: cannot write $marker - sitemap regeneration state is lost"
    fi

    if [ "${status:-0}" != "1" ]; then
        echo "Store URL changed ('${applied:-<none>}' -> '${effective}') - sitemap feed disabled, skip regeneration."

        return 0
    fi

    echo "Store URL changed ('${applied:-<none>}' -> '${effective}') - regenerating sitemap.xml in the background..."
    (
        php "$generator" 2>&1
    ) &
}

wait_for_manticore() {
    echo "Waiting for Manticore to be ready..."
    local max_attempts=30
    local attempt=0
    local manticore_host="${MANTICORE_HOST:-manticore}"
    local manticore_port="${MANTICORE_PORT:-9306}"

    until mysql -h"${manticore_host}" -P"${manticore_port}" -e "SHOW TABLES" >/dev/null 2>&1; do
        attempt=$((attempt + 1))
        if [ $attempt -ge $max_attempts ]; then
            echo "WARNING: Manticore did not become available in time — skipping background reindex"
            return 1
        fi
        echo "Manticore is unavailable (attempt $attempt/$max_attempts) - sleeping"
        sleep 3
    done

    echo "Manticore is up and running!"
    return 0
}

initialize_manticore_index() {
    local php_script="/var/www/html/admin/cli/dockercart_search_reindex.php"

    if [ ! -f "$php_script" ]; then
        echo "WARNING: Manticore reindex script not found at $php_script — skipping"
        return
    fi

    if ! wait_for_manticore; then
        return
    fi

    echo "Starting background Manticore reindex..."
    (
        php "$php_script" 2>&1
    ) &
}

# Применяем PHP настройки из переменных окружения (если заданы)
apply_php_settings() {
    local ini_file="/usr/local/etc/php/conf.d/zzz-dockercart-env.ini"

    cat > "$ini_file" <<PHP
[PHP]
; DockerCart runtime overrides from environment variables
memory_limit = ${PHP_MEMORY_LIMIT:-256M}
max_execution_time = ${PHP_MAX_EXECUTION_TIME:-300}
upload_max_filesize = ${PHP_UPLOAD_MAX_FILESIZE:-100M}
post_max_size = ${PHP_POST_MAX_SIZE:-100M}
date.timezone = ${TZ:-UTC}
PHP

    if [ "${STORE_SSL_ENABLED:-false}" = "true" ] || [ "${DOCKERCART_FORCE_SSL:-0}" -eq 1 ]; then
        echo "session.cookie_secure = On" >> "$ini_file"
    fi

    echo "Applied PHP settings from environment (${ini_file})"
}

# Generate rclone config for S3 backups from BACKUP_S3_* env vars.
# Writes /var/www/storage/.rclone.conf (chmod 600) and exports RCLONE_CONFIG.
# No-op when BACKUP_S3_ENABLED != true or required creds are missing.
ensure_rclone_config() {
    local rc_conf="/var/www/storage/.rclone.conf"

    if [ "${BACKUP_S3_ENABLED:-false}" != "true" ]; then
        return 0
    fi

    if [ -z "${BACKUP_S3_BUCKET:-}" ] || [ -z "${BACKUP_S3_ACCESS_KEY_ID:-}" ] || [ -z "${BACKUP_S3_SECRET_ACCESS_KEY:-}" ]; then
        echo "WARNING: BACKUP_S3_ENABLED=true but BACKUP_S3_BUCKET/ACCESS_KEY_ID/SECRET_ACCESS_KEY not set — skipping rclone config."
        return 0
    fi

    echo "Generating rclone config at ${rc_conf}..."
    cat > "$rc_conf" <<EOF
[s3]
type = s3
provider = ${BACKUP_S3_PROVIDER:-Other}
endpoint = ${BACKUP_S3_ENDPOINT:-}
region = ${BACKUP_S3_REGION:-}
access_key_id = ${BACKUP_S3_ACCESS_KEY_ID}
secret_access_key = ${BACKUP_S3_SECRET_ACCESS_KEY}
no_check_certificate = ${BACKUP_S3_INSECURE:-false}
EOF
    chmod 600 "$rc_conf" 2>/dev/null || true
    if [ "$(id -u)" -eq 0 ]; then
        chown www-data:staff "$rc_conf" 2>/dev/null || true
    fi
    export RCLONE_CONFIG="$rc_conf"
    echo "rclone config generated (RCLONE_CONFIG=${rc_conf})."
}

# Настраиваем logrotate и запускаем cron для ежедневной ротации логов
setup_logrotate() {
    if [ -f "/etc/logrotate.d/dockercart" ]; then
        echo "Starting cron daemon for log rotation..."
        cron
    else
        echo "WARNING: logrotate config not found at /etc/logrotate.d/dockercart"
    fi
}

# Emit a loud warning when the stack runs on publicly known default secrets
# (typical when .env is missing and compose fallbacks kick in). start.sh
# generates random passwords into .env on first run; unattended first boot
# (no .env at all) keeps defaults by design, hence warn-only, never abort.
warn_default_secrets() {
	local warned=0

	if [ "${DB_PASSWORD:-dockercart_password}" = "dockercart_password" ]; then
		warned=1
	fi
	if [ "${ADMIN_PASSWORD:-admin123}" = "admin123" ]; then
		warned=1
	fi
	if [ "${REDIS_PASSWORD:-dockercart_redis_pass}" = "dockercart_redis_pass" ]; then
		warned=1
	fi

	if [ "$warned" -eq 1 ]; then
		echo "============================================================"
		echo "WARNING: default secrets detected (no .env with custom values)."
		echo "  The stack is running with publicly known credentials:"
		[ "${DB_PASSWORD:-dockercart_password}" = "dockercart_password" ] && echo "    DB_PASSWORD=dockercart_password"
		[ "${ADMIN_PASSWORD:-admin123}" = "admin123" ] && echo "    ADMIN_PASSWORD=admin123"
		[ "${REDIS_PASSWORD:-dockercart_redis_pass}" = "dockercart_redis_pass" ] && echo "    REDIS_PASSWORD=dockercart_redis_pass"
		echo "  DO NOT use this on a public server. Generate random secrets:"
		echo "    rm .env && make start"
		echo "============================================================"
	fi
}

# Основная логика
# Emit a small diagnostic header so logs show which entrypoint version ran.
# We print the script modification time (as embedded in the image at build time)
# and the current UTC timestamp. This helps quickly identify whether the
# running container uses the updated entrypoint after rebuilds.
script_mtime="$(stat -c '%y' "$0" 2>/dev/null || echo 'unknown')"
echo "Entrypoint: $0 (modified: ${script_mtime})"
echo "Entrypoint started at UTC: $(date -u '+%Y-%m-%d %H:%M:%S')"

echo "Starting DockerCart container..."

# Store URL: derived ONCE here from DOCKERCART_DOMAIN + the public ports + the
# SSL flag (docker/store-url.sh). Everything below — config.php, robots.txt,
# oc_setting.config_url/config_ssl — uses the resolved values, so a leftover
# .env.example placeholder (http://dockercart.local on a real domain) can no
# longer reach the storefront.
resolve_store_urls
echo "Store URL: ${STORE_HTTP_URL} (https: ${STORE_HTTPS_URL}, SSL: ${STORE_SSL_ENABLED}, derived: ${STORE_URLS_DERIVED})"

# Warn about publicly known default secrets before anything else
warn_default_secrets

# Исправляем права на смонтированные volume'ы (первое действие!)
fix_permissions

# Устанавливаем Composer зависимости, если vendor отсутствует (первый запуск / свежий clone)
install_composer_deps

# Backup role: one-shot worker (started by host cron via
# `docker compose run --rm --no-deps backup-worker`). Runs the PHP worker
# directly, then exits. No Apache/OCMOD/Manticore.
if [ "$DOCKERCART_ROLE" = "backup" ]; then
    ensure_app_configs
    wait_for_mysql
    apply_php_settings
mkdir -p /var/www/storage/backup
mkdir -p /var/www/storage/upload
fix_ownership /var/www/storage/upload
fix_group_access /var/www/storage/upload
    ensure_rclone_config
    echo "Starting DockerCart backup worker..."
    exec php /var/www/html/bin/dockercart_backup_s3.php "$@"
fi

# Scheduler role: lightweight startup, no Apache/OCMOD/Manticore
if [ "$DOCKERCART_ROLE" = "scheduler" ]; then
    ensure_app_configs
    wait_for_mysql
    apply_php_settings
    mkdir -p /var/www/storage/logs/scheduler
    echo "Starting DockerCart scheduler..."
    exec php /var/www/html/bin/dockercart_scheduler.php
fi

# Настраиваем ротацию логов (error.log и др.)
setup_logrotate

# Создаем конфиги приложения, если отсутствуют
ensure_app_configs

# Ждем MariaDB
wait_for_mysql

# Инициализация БД (если MariaDB пропустила init из-за существующего volume)
initialize_database || echo "WARNING: Database initialization failed — continuing anyway"

# Apply tracked SQL migrations now that the base schema from init.sql is in
# place. Running them here (inside the apache entrypoint, after initialize_database)
# guarantees the base tables exist before any ALTER/ADD COLUMN migration runs —
# fixing the start.sh race where run-migrations fired a fixed sleep before the
# seed import finished. Idempotent + recorded in oc_schema_migrations, so re-runs
# and the host-side `make migrate` are both no-ops once applied.
if [ -f /var/www/dc-scripts/run-migrations.sh ]; then
	echo "Applying database migrations..."
	/var/www/dc-scripts/run-migrations.sh || echo "WARNING: migrations failed — run 'make migrate' later"
fi

apply_php_settings

ensure_encryption_key

ensure_store_url

# robots.txt: создаётся только если его ещё нет (дальше управляется из админки).
# Стоит после wait_for_mysql/ensure_store_url: пересев смотрит в настройки
# (config_indexing_status) и в итоговый URL магазина; в существующем файле
# правится только устаревшая строка Sitemap.
ensure_robots_txt

# Смена домена/схемы делает sitemap.xml недействительным — перегенерируем
# (фоном, не блокируя Apache): в карте зашиты абсолютные ссылки.
ensure_sitemap_matches_url

# Бутстрап админ-пароля из ADMIN_PASSWORD (плейсхолдер из init.sql)
ensure_admin_password

# rclone config for S3 backup worker (also lets `make shell` users run the
# worker manually; no-op when BACKUP_S3_ENABLED != true).
mkdir -p /var/www/storage/backup
ensure_rclone_config

# Перестраиваем OCMOD модификации (читает XML из БД и файлов, пересоздаёт кэш)
echo "Refreshing OCMOD modifications..."
php /var/www/html/admin/cli/dockercart_modification_refresh.php || echo "WARNING: OCMOD modification refresh failed (non-fatal)"
fix_ownership /var/www/storage/modification
fix_group_access /var/www/storage/modification

# Re-apply ownership/permissions to writable storage subdirs. The OCMOD refresh
# (writes ocmod.log) and any startup error run as root and create root:root files
# (e.g. error.log) that www-data then cannot append to -> "Permission denied" on
# fopen(..., 'a'). Ownership follows the bind-mount owner (fix_ownership), so the
# files stay editable from the host too; storage/.rclone.conf is never touched.
if [ "$(id -u)" -eq 0 ]; then
	for d in logs cache download upload session backup documents modification; do
		if [ -d "/var/www/storage/$d" ]; then
			fix_ownership "/var/www/storage/$d"
			fix_group_access "/var/www/storage/$d"
		fi
	done
fi

# Запускаем фоновую индексацию Manticore (не блокирует Apache)
initialize_manticore_index

echo "DockerCart is ready!"

# Запускаем Apache
exec apache2-foreground
