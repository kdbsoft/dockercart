# 📖 DockerCart Developer Guide

---

## Table of Contents

1. [Getting Started](#1-getting-started)
2. [Architecture](#2-architecture)
3. [Configuration](#3-configuration)
4. [Deployment](#4-deployment)
5. [Development](#5-development)
6. [Scheduler](#6-scheduler)
7. [Backup](#7-backup)
8. [Release Workflow](#8-release-workflow)
9. [Core Updates](#9-core-updates)
10. [Security](#10-security)
11. [Configurable Products & Variants](#11-configurable-products--variants)
12. [Buy X Get Y (BXGY)](#12-buy-x-get-y-bxgy)
13. [Order Multilingual Display](#13-order-multilingual-display)
14. [Order Flow](#14-order-flow)
15. [Product Returns (full / partial / exchange)](#15-product-returns-full--partial--exchange)
16. [Warehouses & Dropshipping](#16-warehouses--dropshipping)
17. [Admin REST API](#17-admin-rest-api)
18. [Webhooks](#18-webhooks)
19. [Product Files (public downloads)](#19-product-files-public-downloads)
20. [Admin Global Search & Manticore Indexing](#20-admin-global-search--manticore-indexing)
21. [Customer (Storefront) REST API](#21-customer-storefront-rest-api)
22. [Landing Page Builder](#22-landing-page-builder)
23. [Blog Post Autosave](#23-blog-post-autosave)
24. [Advanced Description](#24-advanced-description)
25. [Currencies and Exchange Rates](#25-currencies-and-exchange-rates)
26. [Invoices & Revisions](#26-invoices--revisions)
27. [Product Page: Payment & Shipping Methods](#27-product-page-payment--shipping-methods)
28. [Compare with Similar Products (product page)](#28-compare-with-similar-products-product-page)
29. [Price Presentation (PricePresenter)](#29-price-presentation-pricepresenter)

35. [Theme Page Schemes](#35-theme-page-schemes)

---

## 1. Getting Started

### Prerequisites

- Docker & Docker Compose v2 (or Podman Compose)
- Git
- Make

### Installation

```bash
git clone https://github.com/kdbsoft/dockercart.git
cd dockercart
make start
```

On the first run `make start` generates `.env` from `.env.example`. The interactive setup asks for the store domain, the admin email and — because this is an installation (no database volume yet) — the seed mode (`demo` sample catalogue or `clean` empty store); every other value (timezone, project name, ports, admin username) gets a sane default, and all passwords (DB, MariaDB root, Redis, admin, FTP) are generated randomly and written to `.env`. `.env.example` remains the full reference template for manual tuning — edit it (or the generated `.env`) to change anything. For fully automated installs, set `DOCKERCART_NONINTERACTIVE=1` to skip the prompts and just generate `.env` with random secrets (seed mode then stays `demo`).

**Keep `.env` flat (no nested `${VAR}` references).** docker compose expands `MARIADB_USER=${DB_USERNAME}` recursively, but podman-compose (the `docker` shim on podman hosts) does not: the literal string lands in the container env, the mariadb healthcheck runs with an empty user, mariadb never becomes `healthy`, and `up` blocks indefinitely on `depends_on: condition: service_healthy` — the startup appears hung right after the mariadb/redis containers are listed. Old `.env` files that still carry those aliases are healed automatically: `start.sh` (and `make update`) flattens `MARIADB_DATABASE=${DB_DATABASE}` / `MARIADB_USER=${DB_USERNAME}` / `MARIADB_PASSWORD=${DB_PASSWORD}` to the literal `DB_*` values from the same file before reading `.env`, and the setup validator heals before rejecting anything still unresolved. If a value cannot be resolved (its `DB_*` key is missing or empty), fix the `MARIADB_*` lines in `.env` to the plain values from `.env.example` (they must mirror `DB_USERNAME`/`DB_DATABASE`) and re-run `make start`. The mariadb healthcheck resolves its credentials from the container environment at runtime, so it does not depend on compose-side interpolation.

The Compose project name is normalized the same way Compose does (lowercase; only `[a-z0-9_-]` is kept, other characters are dropped) so `start.sh`/`health-check.sh` look for the exact container names Compose creates — underscores are preserved (a checkout in `vorota-shop_com_ua` is project `vorota-shop_com_ua`), never rewritten to `-`.

**`scheduler` / `backup-worker` must not pull their image.** Both reuse the image built by the `apache` service (`<project>_apache:latest`) and therefore carry `pull_policy: never`. compose pulls every service that has `image:` but no `build:` before building (podman-compose ≥ 1.6 explicitly, docker compose v2 in its pre-build pull step), and treats the resulting `pull access denied for <project>_apache` as fatal — on a first boot (no local image yet) `make start` aborted with that error. Services with a `build:` block only get a tolerated warning, which is why `apache` is unaffected. Don't drop `pull_policy: never` from those two services.

**`up --remove-orphans` can delete a container it never recreates (podman-compose 1.6).** When a compose-file/`.env` edit changes the config hash of *some* services, `up` tears down only those — and then its `--remove-orphans` pass removes **every other container of the project**, without comparing them with the compose file (podman_compose.py `compose_down`). The victim (typically `redis`, the one service whose config did not change) is not recreated in the same run, because the create loop skips anything that already existed when `up` started. `apache` then cannot be created: `depends_on` is passed as `--requires=<container>` and podman validates it at create time, so `up` fails with
`Error: "<project>_redis" is not a valid container, cannot be used as a dependency`
(and `nginx` with the same message about `apache`) and exits 125 — while the surviving containers stay healthy, so `docker ps` looks half-green instead of broken. `start.sh` handles it: a failing `up` is no longer fatal, the six containers the stack needs are checked for **existence**, and one plain `up -d --no-build` repairs the stack before the readiness wait (which then runs as usual). If you drive compose by hand, just re-run `up`; `make stop && make start` never hits it (a full teardown recreates everything).

### First Boot

```bash
make start
```

The entrypoint script (`docker/entrypoint.sh`) runs the following on first start:

1. **Config generation** — writes `upload/config.php` and `upload/admin/config.php` from environment variables
2. **Database seeding** — creates the schema (`docker/mysql/init.sql`) and applies pending migrations
3. **OCMOD refresh** — rebuilds modification cache
4. **Search indexing** — builds the Manticore full-text index
5. **Permission setup** — keeps the bind-mounted `upload/` + `storage/` writable by everyone who touches them: owner = host user, group = `staff` (GID 50, shared with `www-data` and the FTP container), dirs `g+rwxs` (SGID, so new files inherit the group), files `g+rw`, nothing world-writable. Only drifted files are rewritten (`resolve_owner()` in `docker/entrypoint.sh`), so in steady state a restart touches no inodes. “Host user” means container root under rootless Podman and the owner of `./upload` under rootful Docker; if the host-side webroot ended up owned by real `root`, fix it once with `sudo chown -R "$USER:" upload storage`.

No web installer is involved — there is no `/install` directory.

The installation run is the only one that asks for the seed mode (it is consumed by the first schema init) and the only one that **prints the admin password**: it is generated into `.env` and echoed once in the start summary. Later starts stay silent — read it with `grep ADMIN_PASSWORD .env`. The **database password is never echoed** in the start summary (only host and user are shown, plus a pointer to `DB_PASSWORD` in `.env`); the wizard prints generated secrets once during the installation run. To install again with a different seed mode run `make clean` and then `make start`.

### Access

- **Storefront:** `http://dockercart.local`
- **Admin panel:** `http://dockercart.local/admin`
- **Credentials:** `ADMIN_USERNAME` / `ADMIN_PASSWORD` from `.env` (random on a fresh install, printed once by `make start`)

### Add-ons

Ready-made extensions for DockerCart are available in the official store:
**https://store.dockercart.net**

Install via admin panel: **Extensions → Installer → upload `.ocmod.zip`**, or
browse **Extensions → Add-ons Store** (`extension/store`), which installs and
updates packages directly.

#### Update badge in the admin sidebar

The sidebar menu item of the Add-ons Store (and the parent Extensions menu)
shows a green badge with the number of installed add-ons that have a newer
version in the store catalog. The badge is computed on every admin page load
from `oc_dockercart_extension_meta` compared against the **local YML catalog
cache** (`storage/dockercart/extension_store/yml_<lang>.xml`) — it never makes
a network request on page load, so it renders instantly but only knows what
the cached catalog snapshot contains.

The cache is kept fresh two ways:

- opening the Add-ons Store page re-fetches the catalog when the cache is older
  than `CACHE_TTL` (30 min), and the page's "refresh cache" button clears it;
- the hourly scheduler task `dockercart_store_cache_warm`
  (`bin/dockercart_store_cache_warm.php`, system task, hidden from the
  scheduler UI) re-fetches the catalog for every admin language, so the badge
  stays current without anyone visiting the store.

On a fresh install where the store page was never opened and the scheduler has
not run yet, the badge stays `0` until the first cache fill.

#### Updating everything at once

The store page header shows **Update All (N)** when at least one installed add-on
has a newer catalog version (hidden for groups without the `modify` permission
on `extension/store`). The button is rendered from
`DockercartExtensionStore::getAvailableUpdates()` — the same list that feeds the
sidebar badge and the per-card *Update* state (highest catalog version per SKU,
name from `oc_dockercart_extension_meta`, catalog name/`<model>` as fallback).

The batch is **browser-driven, not a single server request**: the page walks the
queue and posts every SKU to the regular `extension/store/update` action one at
a time. That keeps one transaction, one file rollback and one error report per
extension, so a broken package in the middle of the queue cannot abort the rest
(the outcome is listed per add-on in the progress modal). Reload the page when
the run finishes — the queue is rendered with the page.

#### Package code: add-ons are prefixed, a theme's code is its directory

A downloaded package is attributed to the store item before a single file is
written: the manifest's `<code>` must belong to the SKU, and two forms are
accepted (`DockercartExtensionStore::expectedCodes()`):

| Package | `<code>` | Controller |
|---|---|---|
| add-on (module, payment, shipping, …) | `dockercart_<sku>` — `dockercart_faq` | `controller/extension/module/dockercart_faq.php` |
| theme | `<sku>` — `boston`, because the code **is** the template directory name | `controller/extension/theme/boston.php` |

`resolvePackageCode()` returns the manifest's code when it matches either form
and the canonical `dockercart_<sku>` otherwise, so a package that belongs to a
different store item still fails `assertPackageMatches()` with *“declares
extension code … but the store item expects …”*. From then on the resolved code
is the only one used: `oc_extension`, the permission grant, the install/update
hook, the `oc_dockercart_extension_meta` row (`update()` and `uninstall()` read
it back from there) and the license row (`activateLicense()` prefers the
installed code, `getMergedOffers()` looks the local license up by it).

A theme consequently keeps its directory name everywhere: `php
module-packager.php boston 1.1` writes `<code>boston</code>` (the packager
refuses a theme package without `catalog/view/theme/boston/`) and
`release/boston.yml` uses `sku: boston`.

#### Minimum DockerCart version (`min_docker_cart_version`)

An add-on declares the platform it needs in **two** places, and both are
enforced:

| Declaration | Read by | Enforced |
|---|---|---|
| catalog offer param `min_docker_cart_version` (the *Min DockerCart Version* badge on the add-on page) | `DockercartExtensionStore::getOfferMinVersion()` | `ControllerExtensionStore::assertCatalogCompatible()` — before the download, in `install()` **and** `update()` |
| `install.xml` `<minDockerCartVersion>` | `DockercartExtensionStore::manifestMinVersion()` (case/`_`-insensitive) | `assertPackageMatches()` on the downloaded archive |

The stricter of the two wins (`strictestRequirement()`): a package may raise the
catalog's bar, never lower it. An **empty** declaration never blocks — legacy
catalog rows and packages predate the check and must stay installable.

`DockercartExtensionStore` stamps every offer and update row with `min_version`
and `compatible` (compared against `platformVersion()`, injectable for tests).
The store cards and the license table replace the *Install*/*Update* button with
a `DockerCart X+` label, the detail modal explains the requirement instead of
offering the action, and the browser-driven **Update All** queue only contains
compatible rows — the sidebar badge still counts every newer release, so an
add-on that is waiting for a platform upgrade stays visible. The server check is
the authority; the UI flags only prevent a pointless download.

Descriptions and version changelogs come from the catalog as rich text. They are
rendered as HTML, filtered through `DockercartExtensionStore::sanitizeHtml()`
(`HTML_ALLOWED_TAGS` allowlist plus event-handler and `javascript:` URL
scrubbing), so formatting shows up instead of escaped markup while scripts are
dropped.

The modal's **What's New** block shows the update path, not the whole history:
`DockercartExtensionStore::getChangelogHtml()` takes the installed version and
the target version (`getCurrentVersion()` — the row the API marks `isCurrent`)
as bounds and lists only the releases in between, newest first. For a fresh
install it shows the target release only. The catalog returns versions
newest-first, so the range is filtered and sorted rather than walked — the old
walk kept emitting releases *older* than the installed one.

Changelogs are localized: the versions come from
`/api/v1/modules/{sku}?lang=<code>` (`getModuleInfoUrl()`), the code resolved by
`DockercartExtensionStore::resolveLanguage()` from the admin language
(`ru-ua` → `ru`). The same language fetches the YML feed, so the description and
the *What's New* block always agree. Without the param the API answers in
English, and since the localized YML changelog is only a fallback for an empty
API row, the modal showed English release notes on a Russian admin.

#### Update hook: re-arming an add-on without a reinstall

A package update replaces the files in place and does **not** run `install()`, so
everything a module wrote into the database once at install time — `oc_event`
listeners, schema columns, scheduler tasks, admin menu entries, setting keys added
by the new version — would otherwise stay at the previous version, and the only
way to apply them would be Extensions → "−" then "+", which drops `oc_setting`
and (for most modules) their tables. The store closes that gap right after the
unpack: `extension/store/update` calls `extension/<type>/<code>/update` **inside
the install transaction**, before the new version is recorded.

The hook is optional and lives in the add-on's own admin controller:

```php
public function update(array $context = array()) {   // from/to version + temp token
    if (!$this->user->hasPermission('modify', 'extension/store') && !$this->user->hasPermission('modify', 'extension/module/dockercart_foo')) {
        return;
    }

    // Idempotent by contract: CREATE TABLE IF NOT EXISTS / ensureSchema(),
    // deleteEventByCode() before addEvent(), registerTask() (an upsert),
    // getSetting() + defaults for missing keys. Never editSetting($code, [...]).
}
```

Rules the platform relies on:

- **Idempotent.** `oc_event` has no unique key, so a listener is deleted by code
  before it is added again — a second run (retry, settings save, manual call) must
  not leave two rows, because `Event::trigger()` executes every match and the
  handler would fire twice.
- **Never rewrite settings.** `editSetting()` deletes every row of the code, so the
  hook merges instead: stored values win, missing keys get their default
  (`getSetting($code) + $defaults`). `editSettingValue()` is an unconditional
  `UPDATE` as well, so default values go through the merge, not through it.
- **`oc_event` only through `ModelSettingEvent`.** The model drops the storefront
  `event.catalog` cache on every write; a raw `DELETE FROM oc_event` leaves the
  storefront dispatching removed listeners until the TTL.
- **Optional and non-fatal.** An add-on without `update()` behaves as before (the
  method is missing, the loader answers `null`). If the hook throws, the update
  still commits — the files are already replaced, so rolling back the transaction
  would leave `installed_version` behind the code on disk — the failure is written
  to the error log and `text_update_sync_failed` is appended to the response
  message (`sync_warning` carries the raw error). `opcache_invalidate()` runs
  before the call so the freshly unpacked controller cannot be served from a stale
  opcode cache (the image sets `opcache.revalidate_freq = 2`).
- **Store path only.** The classic installer (Extensions → Installer,
  `.ocmod.zip`) replaces files without calling the hook; after such an install,
  save the add-on's settings (well-behaved modules re-arm there) or reinstall it.
- **Re-enables disabled listeners.** Like a reinstall, `update()` restores a
  listener an operator disabled in System → Events with `status = 1`.

A module that ships listeners but no hook is invisible to the store's re-arm step
and will keep its installed-version rows — treat `update()` as part of shipping a
new listener, not as an optional extra.

---

## 2. Architecture

### Services Overview

| Container | Image | Role |
|---|---|---|
| `dockercart_nginx` | nginx:alpine | Reverse proxy, TLS termination, static caching, gzip |
| `dockercart_apache` | PHP 8.5 + Apache | Application server, runs DockerCart |
| `dockercart_mariadb` | mariadb:11 | Primary database |
| `dockercart_redis` | redis:7-alpine | Object cache and session store |
| `dockercart_manticore` | manticoresearch:15 | Full-text search engine |
| `dockercart_scheduler` | PHP 8.5 + Apache | Cron dispatcher daemon |

Additional optional services: `dockercart_ftp` (vsftpd), `dockercart_certbot` (Let's Encrypt).

### Network

All containers communicate over a shared bridge network (`dockercart-network`). Nginx is the only container with exposed ports — Apache has no public interface.

### Directory Layout

```
dockercart/
├── docker/                     Docker service configs
│   ├── apache.conf             Apache VirtualHost
│   ├── php.ini                 PHP runtime config
│   ├── entrypoint.sh           Container startup script
│   ├── mysql/
│   │   ├── init.sql            Schema + seed data
│   │   └── migrations/         Incremental SQL migrations
│   ├── manticore/              Manticore Search configs
│   ├── logrotate/
│   │   ├── dockercart          Inside the apache image: storage/logs rotation
│   │   └── nginx               Host template: nginx log rotation
│   └── nginx/                  Nginx configs
│       ├── templates/          nginx.conf.template (rendered at container start)
│       ├── conf.d/             Server blocks + snippets
│       ├── logs/               Access/error logs (bind-mounted, rotated on host)
│       └── ssl/                Self-signed / LE server blocks
├── storage/                    Runtime files (outside webroot)
│   ├── logs/                   Application error logs
│   ├── cache/                  Cache files
│   └── ...                     Session, download, modification, upload
├── upload/                     Application source (mounted as /var/www/html)
│   ├── admin/                  Admin panel (MVC) + REST API controllers/startup
│   ├── api/                    REST API front controller (+ generated config.php)
│   ├── catalog/                Storefront (MVC)
│   ├── bin/                    CLI scripts
│   ├── system/                 Framework libraries
│   └── ...
├── .env.example                Environment template
├── docker-compose.yml          Default stack (standalone)
├── docker-compose.*.yml        SSL, LE, Traefik overrides
├── Dockerfile                  PHP 8.5 + Apache image
└── Makefile                    All commands
```

### Storage Paths

`docker/nginx/templates/nginx.conf.template` is rendered into
`/etc/nginx/nginx.conf` at container start by the official nginx image entrypoint
(`NGINX_ENTRYPOINT_LOCAL_RESOLVERS=1` and `NGINX_ENVSUBST_OUTPUT_DIR=/etc/nginx`
in the compose files). `${NGINX_LOCAL_RESOLVERS}` is read from the container's
`/etc/resolv.conf`, so the `apache` upstream resolver works unchanged under Docker
(`127.0.0.11`) and under Podman rootless (aardvark-dns at the network gateway,
e.g. `10.89.5.1`) — the addresses are runtime-specific, never hardcode them.
Editing the template needs a container recreate (`docker compose up -d nginx`),
not `nginx -s reload`: the rendered file lives in the container filesystem.

All runtime data lives outside the webroot:

| What | Container path | Host path |
|---|---|---|
| Webroot | `/var/www/html` | `./upload` |
| Logs / Cache / Sessions | `/var/www/storage/*` | `./storage/*` |
| nginx access/error logs | `/var/log/nginx/*` | `./docker/nginx/logs/*` |
| Images | `/var/www/html/image` | `./upload/image` |

### Log Files & Rotation

Two independent log streams, rotated by two different mechanisms:

| Stream | Location | Rotation |
|---|---|---|
| App/PHP logs | `storage/logs/*.log` (bind mount) | `logrotate` + `cron` **inside** the apache container (`docker/logrotate/dockercart`, 7 days / 50M, `copytruncate`) |
| nginx access/error | `docker/nginx/logs/*.log` (bind mount) | host `logrotate.timer` (`docker/logrotate/nginx`, 7 days / 100M) |
| nginx http fallback | `/var/log/nginx/access.log` (host: `docker/nginx/logs/access.log`) | same host rule (usually empty — every server block sets its own `access_log`) |
| Apache (image output) | `/dev/stdout` / `/dev/stderr` → Docker json-file | Docker `max-size: 10m` / `max-file: 3` |

nginx logs used to stay inside the container's writable layer: they were lost on
`make restart` and grew without bound (a busy store produced millions of lines,
because the full `$request` was logged including the base64 `?dcf=` catalog-filter
payload). Now:

* `docker-compose.yml` / `docker-compose.traefik.yml` bind-mount
  `./docker/nginx/logs` → `/var/log/nginx`. The directory is gitignored (only
  `.gitkeep` is tracked), so **its owner is not versioned**: after a fresh clone it
  belongs to the deploy user, and the root nginx master cannot create `error.log`
  there (`cap_drop: ALL` leaves it without `DAC_OVERRIDE` in
  `docker-compose.traefik.yml`). The nginx service therefore overrides its
  `entrypoint` to `chown 0:0 /var/log/nginx` (and the existing `*.log` files)
  before `exec /docker-entrypoint.sh nginx -g 'daemon off;'` — `CAP_CHOWN` is
  granted, and no host-side root is needed. Without that, nginx dies with
  `open() "/var/log/nginx/error.log" failed (13: Permission denied)` and
  restart-loops. `docker/nginx/cache` needs no equivalent: it has no tracked file
  at all (`.gitignore` excludes the whole directory), so Docker creates it as
  root — while `logs/.gitkeep` makes git create that directory as the deploy
  user.
* One-time host setup: `make logrotate-install` (= `sudo
  scripts/install-nginx-logrotate.sh`). It renders `docker/logrotate/nginx` with
  the absolute log path and the real container name
  (`NGINX_CONTAINER_NAME` → `COMPOSE_PROJECT_NAME` → `dockercart_nginx`) and
  writes `/etc/logrotate.d/dockercart-nginx`. Rotation uses `nginx -s reopen`
  (`SIGUSR1`) in `postrotate`, so open file descriptors are re-bound and no
  lines are lost — no `copytruncate` and no `create` (nginx creates the new file
  itself with the right owner).
* The log format (`nginx.conf.template`) logs `"$request_method $uri"` plus the
  first 200 characters of the query string (`$log_args`, a `map $args`), so path
  debugging stays possible while a combinatorial flood cannot bloat the file.
  All `access_log` directives are buffered (`buffer=64k flush=1m`): one write per
  64 KB or per minute instead of one per request.
* **Admin session tokens are never logged.** `/admin` URLs carry `user_token`
  (a full admin credential while the session lives), and an admin→admin
  `Referer` carries it too. `nginx.conf.template` maps the query string to `""`
  for `/admin` URIs (`$log_args_allowed`), masks any remaining
  `user_token=***`, and logs the Referer without its query (`$log_referer`).
  The nginx entrypoint keeps the directory `0751` and the files `0640`
  (`umask 027` makes new files after `nginx -s reopen` the same), and app logs
  under `storage/logs` are `0640` (the `Log` class re-applies the mode on open,
  the entrypoint sets the directory to `0750`).
* To empty a log without restarting nginx (one-off cleanup, e.g. right after
  deploying this): `docker exec dockercart_nginx sh -c ': >
  /var/log/nginx/dockercart_access.log'`. nginx opens its logs with `O_APPEND`,
  so subsequent lines start again at offset 0 and no lines are lost. Prefer
  rotation + `nginx -s reopen` for recurring cleanup.
* The log directory belongs to the host: read it on the host (`tail`,
  `zgrep`, log shipping), never via `docker exec` on the `/dev/stdout` symlinks
  (see AGENTS.md).

### Sessions

Session storage is picked per application config (`upload/system/config/{default,admin,api,store_api,catalog}.php`,
adaptors in `upload/system/library/session/{file,db,redis}.php`). All four running
apps read the same `SESSION_ENGINE` from `.env`:

| Application | Adaptor | Lives in |
|---|---|---|
| storefront (catalog) | `SESSION_ENGINE` (default `file`) | `storage/session/<a>/<b>/sess_*` |
| admin panel | `SESSION_ENGINE` (default `file`) | `storage/session/<a>/<b>/sess_*` |
| admin/store API | `SESSION_ENGINE`, but never started (bearer token) | — |
| `SESSION_ENGINE=db` (any app) | `db` | `oc_session` |

`file` is the default because the payload then survives `make restart`/`make update`
and does not depend on Redis — which is cache-only here (`--appendonly no --save ""`,
`allkeys-lru`), so sessions stored there would be lost on restart and evicted under
cache pressure. The storefront used to pin `db` in `system/config/catalog.php`
(stock OpenCart), which cost ~4 database round trips per page view
(read + `GET_LOCK` + `REPLACE` + `RELEASE_LOCK`) and one `oc_session` row per visitor;
it now follows `SESSION_ENGINE` like every other app.

- **Sessions are sharded**, not stored flat: `Session\File::pathFor()` puts a
  session in `storage/session/<a>/<b>/sess_<id>`, where `a`/`b` are the first two
  hex digits of `md5(id)` → 16 × 16 = **256 leaf directories** (the same shape as
  PHP's `session.save_path = "2;/path"`). A busy storefront creates one session
  per client without a cookie, and a flat directory holds as many entries as
  sessions touched within `session.gc_maxlifetime` (86400 s ≈ one day of
  traffic) — fine at 10k, painful at 200k, fatal near a million (the GC's
  `glob()` alone allocates ~20 MB per 200k names). Shard directories are created
  on demand with the umask cleared so every level is group-writable, and they
  inherit setgid from `storage/session` (2775) — `chmod()` is deliberately not
  used, a process outside the directory's group would have it drop the inherited
  setgid bit again.
- Sessions written before the sharded layout (flat `storage/session/sess_*`) stay
  readable: `read()` prefers the shard and falls back to the flat file, and the
  first write that actually changes something moves the session into its shard
  and unlinks the flat copy. Nothing has to be migrated by hand.
- **A missing session is never created by `read()`.** A crawler, probe or
  prefetch arrives without the session cookie, so a file per request is garbage;
  the file appears on the first `write()` that stores something (and a
  `Session::close()` with an empty payload writes nothing at all). Note that a
  rendered storefront page still stores `language`/`currency`/`csrf_token`
  (`common/header.php`), so a cookie-less *browser-like* crawler still ends up
  with one small session file per request — that is what the sharding bounds.
- Every adaptor holds a per-session lock for the request (`flock`, MySQL
  `GET_LOCK`, Redis `SET NX`), waits `LOCK_TIMEOUT` (10 s) and then proceeds
  unlocked rather than hanging; a read-only request never writes back.
- Session files are created `0640` (owner + group, never world) because the
  payload is auth state; `www-data` reaches them through the `staff` group, see
  the permission invariant in `docker/entrypoint.sh`.
- `read()` refreshes the file mtime, so `session.gc_maxlifetime`
  (`docker/php.prod.ini`, 86400 s) is an **idle** timeout, not an absolute one.
- Expiry is enforced by the `session_gc` scheduler task
  (`bin/dockercart_session_gc.php`, hourly, `is_system = 1` → hidden from the
  scheduler UI, registered by `docker/mysql/migrations/20261127_session_gc_task.sql`),
  not probabilistically inside a request: globbing the whole session directory
  in a random page view is an O(number of sessions) latency spike, and the
  `oc_session` purge used to scan a table with no index on `expire`. The task
  cleans **both** stores (the `oc_session` part is a no-op unless
  `SESSION_ENGINE=db`) and **both file layouts** — the legacy flat files at the
  top of `storage/session` plus `<a>/<b>/sess_*` — one glob level at a time so
  the peak memory stays at a single level's worth of names. Because of that,
  `session.gc_probability = 0` in the production ini;
  set it back to `1` only if you run without the scheduler container. Locked
  session files are never collected, and `oc_session.expire` is indexed
  (`idx_session_expire`, migration `20261128_session_expire_index.sql`) so the
  DB part stays cheap.
- **The guest-cart recovery cookie is not the session id.** `Cart\Cart` keeps a
  guest's cart when the session id rotates (login, browser restart) through the
  `guest_cart` cookie, which carries a random 256-bit token — never `OCSESSID`.
  `Dockercart\Security\GuestCart` stores only the SHA-256 of the token in
  `oc_guest_cart` (`token_hash`, `session_id`, `date_modified`) and maps it to
  the session that last owned the cart: one primary-key `SELECT` on requests
  that carry the cookie, a write only when the session id changed. The cookie is
  `HttpOnly` + `SameSite=Lax`, and `Secure` follows `Request::isSecure()` (the
  actual request scheme: `HTTPS=on/1` or `X-Forwarded-Proto: https`, never
  `config_ssl`/`DOCKERCART_SSL_ENABLED`). This closes the chain *storefront XSS →
  read a cookie → replay it as `OCSESSID` → admin panel*, because the storefront
  and the admin panel share the session name and storage. The legacy
  `cart_session` cookie is read once, migrated and expired. Tokens are purged by
  the `cart_gc` worker (30 days, `oc_guest_cart`); the APIs drop both cookies
  before `Cart\Cart` is constructed.

---

## 3. Configuration

### Environment Variables

All settings are defined in `.env` — generated interactively on the first `make start` (domain, timezone, passwords, admin account); missing keys are asked for on subsequent startups. `.env.example` is the full reference template for manual configuration.  
`upload/config.php` and `upload/admin/config.php` are **generated at container start** by `docker/entrypoint.sh` — never edit them directly.

#### Database

| Variable | Default | Description |
|---|---|---|
| `DB_HOSTNAME` | `mariadb` | Database host |
| `DB_USERNAME` | `dockercart` | Database user |
| `DB_PASSWORD` | — | Database password |
| `DB_DATABASE` | `dockercart` | Database name |
| `DB_PORT` | `3306` | Database port |
| `DB_PREFIX` | `oc_` | Table prefix |
| `MARIADB_ROOT_PASSWORD` | — | Root password (initial setup) |
| `MARIADB_CONFIG_SIZE` | `s` | InnoDB profile: `s` (4GB), `m` (8GB), `l` (12GB) |
| `MARIADB_MEM_LIMIT` | `1g` | MariaDB container memory limit — `1g` matches the default `s` profile (512M buffer pool); raise it when selecting `m` (2G buffer pool) or `l` (4G) |

#### Application

| Variable | Default | Description |
|---|---|---|
| `DOCKERCART_URL` | derived (`http://DOCKERCART_DOMAIN[:DOCKERCART_HTTP_PORT]`) | Store base URL. **Derived** — set it only when the store answers under a different host than the domain |
| `DOCKERCART_HTTPS_URL` | derived (`https://DOCKERCART_DOMAIN[:DOCKERCART_HTTPS_PORT]`) | HTTPS counterpart; derived the same way |
| `DOCKERCART_SSL_ENABLED` | derived from the start mode (`--ssl`/`--le` → `true`) | Makes the app emit `https://` URLs (`HTTP_SERVER`/`HTTPS_SERVER`, `config_ssl`) |
| `DOCKERCART_DOMAIN` | `dockercart.local` | Public store host — the single place the store URL is configured |
| `DOCKERCART_SEED_MODE` | `demo` | What a **fresh install** seeds: `demo` (sample catalogue) or `clean` (empty store). Asked by the setup wizard on install; ignored once a database volume exists |
| `ADMIN_USERNAME` | `admin` | Default admin username |
| `ADMIN_PASSWORD` | `admin123` | Default admin password |
| `ADMIN_EMAIL` | `admin@example.com` | Default admin email |
| `PHP_MEMORY_LIMIT` | `256M` | PHP memory limit |
| `PHP_UPLOAD_MAX_FILESIZE` | `100M` | Max upload size |
| `PHP_POST_MAX_SIZE` | `100M` | Max POST size |
| `PHP_MAX_EXECUTION_TIME` | `300` | Max execution time (s) |
| `IMAGE_MAX_DIMENSION` | `2560` | Max image dimension (px); `0` disables |
| `TZ` | `UTC` | Timezone |

### Store URL derivation

The store URL is **derived**, not configured: `docker/store-url.sh` resolves
`STORE_HTTP_URL` / `STORE_HTTPS_URL` / `STORE_SSL_ENABLED` from
`DOCKERCART_DOMAIN` + `DOCKERCART_HTTP_PORT` / `DOCKERCART_HTTPS_PORT` (80/443
omitted) + the TLS flag, and every consumer uses that one function:

| Consumer | Uses it for |
|---|---|
| `docker/entrypoint.sh` | `HTTP_SERVER`/`HTTP_CATALOG`/`HTTPS_SERVER`/`HTTPS_CATALOG` in the generated `config.php`, the seeded `robots.txt` sitemap (repaired on boot when it still carries the placeholder host) |
| `start.sh` | the start summary (`Site:`/`Admin:`) and the pre-flight hints |
| `health-check.sh` | which URL `/health` is probed on (`make doctor`) |

An explicit `DOCKERCART_URL`/`DOCKERCART_HTTPS_URL` in `.env` wins, **except**
when it points at the `.env.example` placeholder (`dockercart.local`) while
`DOCKERCART_DOMAIN` names another host — a leftover placeholder must never be
propagated to a real domain. That rule is what healed installs whose `.env`
still carried `DOCKERCART_URL=http://dockercart.local` after the wizard had
already written the real domain: the storefront emitted `http://dockercart.local`
images on an HTTPS page (mixed content → "Not secure") and links to an
unresolvable host. `start.sh` also comments such a line out of `.env`
(`heal_placeholder_env_urls`) instead of only warning about it, so the stale
value stops being passed by every later `make restart`. A real explicit URL is
operator-owned and stays untouched.

The derived URL is also what the `Sitemap:` line in `robots.txt` must carry — see
[robots.txt](#robotstxt): a line pointing at the placeholder host, or at the
store's own host over the wrong scheme/port (a file written before TLS was
switched on), is normalised to the effective store URL at boot and on the
Indexing page, never left advertising `http` on an HTTPS store.

`DOCKERCART_SSL_ENABLED` is derived from the start mode: the TLS compose
overrides (`docker-compose.ssl.yml`, `docker-compose.le.yml`,
`docker-compose.traefik.ssl.yml`, `docker-compose.traefik.le.yml`) set it to
`true` literally, so a stale `false` in an old `.env` cannot switch https URL
generation off. With TLS on, `config.php` gets `HTTPS_SERVER=https://…` and the
`HTTP_*` twins mirror it as a compatibility shim. For the main store
(`store_id = 0`) `config_url` / `config_ssl` are seeded from those constants by
`upload/system/config/default.php`; they are **not** read from or written to
`oc_setting` (legacy rows are removed by
`20261226_remove_store_url_settings.sql`), so `config_ssl` cannot drift from the
generated URL. Additional stores (`store_id > 0`) keep their own `oc_store` /
`oc_setting` URL rows. `config_ssl` is what builds **every** image/logo/asset
URL on an https page (`ModelToolImage`, `common/header`), so an http value there
is a page full of blocked images. `HTTP_SERVER`, `HTTP_CATALOG` and `HTTPS_*`
all receive that same effective URL; with TLS off all four are the http base.

`config.php` carries the resolved URLs as literals (the entrypoint injects them
into marker slots), so CLI workers in other roles (`scheduler`, `backup-worker`)
load the same file without needing URL environment variables.

#### Canonical host (www → apex)

`DOCKERCART_DOMAIN` (the apex host) is the canonical origin: `www.<domain>`
answers with a **301** to `<scheme>://<domain><path?query>`, in every start
mode, so both hosts never serve the same page (duplicate content for crawlers)
and sessions/cookies/redirects stay on one host.

- **Standalone / nginx directly:** the `$www_apex_host` map lives in
  `docker/nginx/templates/nginx.conf.template` and every server block
  (`docker/nginx/conf.d/dockercart.conf`, `docker/nginx/ssl/dockercart.ssl.conf`,
  `docker/nginx/ssl/dockercart.selfsigned.conf`) issues the 301. The map keeps a
  non-standard port (`www.host:8080` → `host:8080`), restricts the host charset
  (a malformed `Host` is never echoed into `Location`), and exempts the ACME
  HTTP-01 path so a `www` challenge is answered directly.
- **Traefik mode:** the apex router matches the bare `Host(...)` only, so every
  `docker-compose.traefik*.yml` adds a `<router>-www` router plus the
  `<router>-www-to-apex` `redirectregex` middleware (301, scheme `http` in
  HTTP mode, `https` in the TLS overrides; TLS overrides reuse the apex
  `tls.certresolver` for the www router too). Run `make restart` after pulling
  this change so Traefik sees the new labels and nginx re-renders the template.
- **TLS:** `https://www…` redirects only after the certificate covers `www`.
  Standalone LE adds `www.<domain>` to the SAN when it resolves to the same
  addresses as the apex (`start.sh`, `domain_ipv4_list`); a missing/unrelated
  www record is left out so it cannot fail the apex ACME order. Traefik LE asks
  the resolver for the www router's certificate on its own (give `www` a DNS
  record pointing at the host).

#### Request-scheme URLs

For the main store both `config_url` and `config_ssl` are seeded from the
generated `config.php` constants and therefore mirror its effective URL (https
when TLS is on, http otherwise); additional stores keep their own per-store
`config_url` / `config_ssl` rows. The generated `config.php` constants
`HTTP_SERVER`/`HTTP_CATALOG` mirror their `HTTPS_*` twins as a compatibility
shim: both carry the https base when TLS is enabled and the http base otherwise
(legacy code still concatenates `HTTP_*` directly). New code must not concatenate those constants directly into rendered
URLs — on an HTTPS page that emitted `http://…` (mixed content: blocked AJAX
load-more, video, images, Swagger assets, email links). The pure helper
`Dockercart\Catalog\StorefrontUrl::base()`
(`upload/system/library/dockercart/catalog/storefront_url.php`) picks the base
matching `Request::isSecure()` (`HTTPS=on/1` or `X-Forwarded-Proto: https`),
falls back to the catalog/server constants when the store settings are empty,
always ends with `/`, and upgrades a stale `http://` configuration for a secure
request.

`Controller` and `Model` expose the matching wrappers:
`storefrontBaseUrl()` (request-scheme storefront base, used by all listing
load-more controllers, media/logo/video/image URLs, admin storefront previews
and the image models), `publicStorefrontBaseUrl()` (prefers the configured
https base — emails, order links, API base URLs) and, on controllers,
`panelBaseUrl()` (admin panel assets and `<base href>`).
`tools/tests/cases/storefront_url.php` pins the helper, the wrappers and the
absence of raw `HTTP_*`/`HTTPS_*` URL concatenation in the controllers/models.

#### Cache & Redis

| Variable | Default | Description |
|---|---|---|
| `CACHE_ENGINE` | `redis` | `redis` or `file` |
| `SESSION_ENGINE` | `file` | Session adaptor for every app (storefront, admin, APIs): `file` (persistent in `storage/session`, pruned hourly by the hidden `session_gc` scheduler task), `redis` (cache-only Redis loses sessions on restart) or `db` (`oc_session`). See [Sessions](#sessions) |
| `REDIS_HOSTNAME` | `redis` | Redis host |
| `REDIS_PORT` | `6379` | Redis port |
| `REDIS_PASSWORD` | — | Redis password |
| `REDIS_MAXMEMORY` | `256mb` | Redis maxmemory limit |

`Cache::set($key, $value, $expire = null)` honours the third argument (it used
to be dropped by every adaptor, so *everything* lived exactly `cache_expire` =
3600 s — a 5-minute dashboard block and the 1-day auto-renew marker included).
Omit it to get `cache_expire`; pass seconds for anything shorter or longer.
Redis writes with `SETEX` (value + TTL in one command).

`Cache::delete($key)` takes a **prefix** — `delete('layout')` removes every
`layout.…` entry, `delete('*')` clears the whole `CACHE_PREFIX` namespace — and
returns the number of dropped entries. The Redis adaptor walks the keyspace with
`SCAN` and ends the walk only when the **cursor** returns to `0`: an empty batch
is normal in the middle of a walk (the buckets visited so far simply held none of
the matching keys), and phpredis under the default `SCAN_NORETRY` never returns
`false` to say "done". A loop that trusted the batch size therefore stopped at
the first empty batch and left the rest of the prefix in place — with a few
thousand keys in `db0` a prefix was skipped at random, so an admin save (or a
deploy's `bin/dockercart_cache_bust.php`) reported success while the storefront
kept the stale entry for the whole TTL. Keys are collected first (SCAN may repeat
a key, and its iteration guarantee only covers a stable keyspace) and deleted in
`DEL` chunks of 1000. `tools/tests/cases/cache_delete_scan.php` replays the walk
against a scripted client.

**What is cached on the storefront** (each entry is dropped by the admin model
that writes the table — add the `cache->delete()` when you add a writer):

| Key | Read by | Dropped by |
|---|---|---|
| `layout.route.<store>.<md5(route)>`, `layout.modules.<id>.<md5(position)>` | the four layout columns on every page — the SQL is `'route' LIKE route`, a scan + filesort | `admin/model/design/layout.php`, `setting/store.php`, `setting/module.php` (they write `layout_module`) |
| `module.<module_id>` | every module instance on a page | `admin/model/setting/module.php` |
| `banner.<id>.<language>` | home page banners | `admin/model/design/banner.php`, `localisation/language.php` |
| `extension.<type>` | checkout totals / shipping / payment lists | `admin/model/setting/extension.php`, `setting/event.php`, `module/dockercart_compare.php` |
| `event.catalog` | the event dispatcher, once per request | `admin/model/setting/event.php` |

**Not cached on purpose:** customer groups (a stale `discount_percent` /
`markup_percent` is a wrong price, and the row is read twice per request at
most — `ProductPricingCalculator` already memoizes it) and `oc_setting` (the
store-settings form rewrites ~100 keys per save via `editSetting`, so no
invalidation hook can be trusted).

A **migration** cannot call an admin model, so `bin/dockercart_cache_bust.php`
drops those five prefixes whenever `scripts/run-migrations.sh` (entrypoint,
`make migrate`, `make start`) or `update.sh` applied at least one file: a deploy
never serves a pre-migration layout or listener list. It never flushes the whole
database — the same Redis may hold sessions (`SESSION_ENGINE=redis`).

`tools/tests/cases/reference_data_cache.php` **scans `upload/`** for SQL that
writes one of these tables and fails when a writer does not call
`cache->delete('<prefix>')`, so a new writer cannot silently bypass
invalidation; the expected writer set is pinned there as well.

#### SSL / Let's Encrypt

| Variable | Default | Description |
|---|---|---|
| `SSL_DOMAIN` | `DOCKERCART_DOMAIN` | Override for the LE certificate host (only needed when it differs from the store domain) |
| `SSL_EMAIL` | `ADMIN_EMAIL` | Override for the ACME account email |
| `LETSENCRYPT_ENABLED` | `false` | Enable LE mode |
| `LETSENCRYPT_DATA_DIR` | `./docker/letsencrypt` | ACME state persistence |
| `CERTBOT_RENEW_INTERVAL` | `24h` | How often the certbot container checks for renewal |
| `RENEW_NGINX_RELOAD_INTERVAL` | `6h` | How often nginx reloads to pick up renewed certificates |
| `TRAEFIK_CERTRESOLVER` | `letsencrypt` | Traefik mode only: name of the ACME `certificatesResolvers` entry in the **external** Traefik that issues the store's certificate (must match, or no cert is issued). `start.sh` verifies it against the running Traefik's `--certificatesresolvers.<name>.*` flags and aborts on a mismatch |

`SSL_DOMAIN` / `SSL_EMAIL` are optional overrides: unset (or left at the
`.env.example` placeholder) `start.sh` derives them from `DOCKERCART_DOMAIN` /
`ADMIN_EMAIL`, so the certificate name is configured in exactly one place. Only
standalone LE validates the domain (a public FQDN is required, local-only names
like `dockercart.local` are rejected up front); Traefik LE just warns, because
Traefik's own ACME client does the validation.

Renewal flow: the certbot container runs `certbot renew --webroot` every
`CERTBOT_RENEW_INTERVAL`; nginx has no deploy-hook (the certbot image has no
nginx/docker CLI) and instead reloads itself every `RENEW_NGINX_RELOAD_INTERVAL`,
so a renewed certificate goes live within that interval. The HTTP-01 challenge
is served on both ports 80 and 443 (`location ^~ /.well-known/acme-challenge/`
in `docker/nginx/conf.d/dockercart.conf` and `docker/nginx/ssl/dockercart.ssl.conf`),
because LE follows redirects to HTTPS.

#### Scheduler

| Variable | Default | Description |
|---|---|---|
| `SCHEDULER_ENABLED` | `true` | Enable scheduler daemon |
| `SCHEDULER_POLL_INTERVAL` | `60` | Poll interval (seconds) |
| `SCHEDULER_MEM_LIMIT` | `512M` | Worker memory limit |
| `SCHEDULER_CPUS` | `1.0` | Worker CPU limit |
| `SCHEDULER_WORKER_TIMEOUT` | `3600` | Max worker runtime (s) |

#### S3 Backup

| Variable | Default | Description |
|---|---|---|
| `BACKUP_S3_ENABLED` | `false` | Enable S3 backup |
| `BACKUP_S3_SCHEDULE` | `0 2 * * *` | Cron schedule |
| `BACKUP_S3_PROVIDER` | — | rclone provider (AWS, Minio, etc.) |
| `BACKUP_S3_ENDPOINT` | — | S3-compatible endpoint |
| `BACKUP_S3_BUCKET` | — | Bucket name |
| `BACKUP_S3_ACCESS_KEY_ID` | — | Access key |
| `BACKUP_S3_SECRET_ACCESS_KEY` | — | Secret key |
| `BACKUP_S3_PATH` | `dockercart/backups` | Object key prefix |
| `BACKUP_S3_RETENTION_DAYS` | `7` | Retention period |
| `BACKUP_S3_REGION` | — | S3 region |
| `BACKUP_S3_INSECURE` | `false` | Skip TLS verification |

#### FTP (optional)

| Variable | Default | Description |
|---|---|---|
| `FTP_PORT` | `21` | FTP control port |
| `FTP_USER` | `images` | FTP username |
| `FTP_PASS` | — | FTP password |
| `FTP_PASV_ADDRESS` | — | Passive mode address (public IP/domain) |

### robots.txt

`robots.txt` is managed from the admin at **System → Indexing** (`setting/indexing`).
The page has a master "Enable indexing" switch (on by default) and an editor for the
`robots.txt` contents; saving writes `/var/www/html/robots.txt` immediately. Switching
indexing off makes the file disallow the whole store (`Disallow: /`).

The file is only *seeded* with a default template by `ensure_robots_txt()` in
`docker/entrypoint.sh` on first boot (sitemap URL from the derived store URL —
the https one when TLS is enabled, see [Store URL derivation](#store-url-derivation)); once it exists it is never overwritten on restart, so admin
edits survive. The seed honours the **indexing switch**: with
`config_indexing_status = 0` a missing file is recreated as `User-agent: *` /
`Disallow: /` instead of the allow template (otherwise losing the file — it is in
`.gitignore`, so it does not travel with the code — would silently re-enable
indexing). It runs after `wait_for_mysql`, because it reads settings and the
resolved URL. The same default template lives in
`ControllerSettingIndexing::defaultRobotsTxt()` — keep the two in sync.

**The `Sitemap:` line follows the store URL, it is never configured twice.** A
file seeded before the operator's domain was in place used to keep
`Sitemap: http://dockercart.local:8080/sitemap.xml` forever — the storefront was
fine on the real domain while every crawler was sent to a host nobody can
resolve. The same held for a line written over http before TLS was switched on:
the store served https pages while advertising its sitemap as http.

A Sitemap line is rewritten to `<store URL>/sitemap.xml` (scheme **and** port,
so an HTTPS store never advertises http) when its host is the placeholder host
or the store's own host:

- on container boot, `store_robots_fix_sitemap()` (`docker/store-url.sh`) repairs
  that line of the existing file — nothing else is touched, and an already
  canonical file is left byte-identical (stable mtime/owner);
- on the admin page, `Dockercart\Seo\Robots::normalise()` rewrites it in the
  editor (so the page shows what saving writes) and on save, which also keeps
  `oc_setting.config_indexing_robots` in step with the file. The page uses the
  **https** base (`config_ssl`, falling back to `config_url`) when the store has
  one.

A Sitemap pointing at any *other* host chosen by the operator (a CDN, an
alternate domain) is never touched. `tools/tests/cases/robots_sitemap.php` keeps
the bash and PHP implementations byte-identical.

### sitemap.xml

`sitemap.xml` is generated by `upload/bin/dockercart_sitemap_generate.php`
(scheduler task `dockercart_sitemap_generate`, or run it by hand in `make shell`
after changing the domain). `<loc>` entries, their hreflang alternates and the
sitemap index all carry the **effective** store URL — for the main store both
`config_url` / `config_ssl` mirror the effective `config.php` URL, while
`Dockercart\Seo\StoreUrl::base()` still prefers an https base when one is
configured for an additional store. Building them from an http-only base put
`http://` URLs into the sitemap of an HTTPS store, i.e. a redirect hop for
every crawler.

---

## 4. Deployment

### Makefile Targets

| Command | Action |
|---|---|
| `make start` | Start the stack (interactive mode picker: Standalone/Traefik × none/self-signed/LE) |
| `make start ARGS="..."` | Start non-interactively, passing `start.sh` flags (e.g. `--traefik --le`) |
| `make ftp` | Attach FTP to running stack |
| `make stop` | Stop containers |
| `make restart` | Restart all containers |
| `make logs` | View logs |
| `make logs-follow` | Tail logs |
| `make logrotate-install` | Install the host logrotate rule for `docker/nginx/logs` (uses sudo) |
| `make doctor` | Read-only diagnostics: containers, restart loops, HTTP `/health`, DB, PHP, storage, Traefik ACME resolver, the served edge certificate **and the domain check below**. Safe to run any time (it changes nothing) |
| `make retarget-check` | Read-only domain audit: what still points at another host after a domain change (see [Moving the store to another domain](#moving-the-store-to-another-domain-local--server)) |
| `make shell` | Bash into app container |
| `make mariadb` | MariaDB CLI |
| `make migrate` | Apply SQL migrations |
| `make backup` | Dump database to `./backups/` (keeps the newest `BACKUP_KEEP`, default 5) |
| `make restore` | Restore database dump |
| `make transfer` | Copy the whole project + DB to another server over SSH (rsync, or scp fallback) |
| `make clean` | Remove all volumes (destructive) |

### Moving the store to another domain (local → server)

The store URL is **derived** (see [Store URL derivation](#store-url-derivation)), so a
domain change heals most things on the next boot — but not everything. This is the whole
procedure.

**1. Copy the data.**

```bash
make backup                       # on the source: backups/backup_YYYYmmdd_HHMMSS.sql
# on the target, after `git clone` + the .env from step 2:
rsync -a source:/srv/dockercart/upload/image/ ./upload/image/   # media: NOT in git
cp source:/srv/dockercart/backups/backup_<stamp>.sql backups/
make restore                      # restores the newest dump in ./backups/
```

Never copy `storage/` wholesale (sessions, cache, logs, OCMOD modifications) — only
`upload/image/` is content. The database dump carries `config_encryption`, which must stay
the one that encrypted the stored webhook/API secrets: do not regenerate it. For a full
server-to-server move (including `.env`, media and the database) use
[`make transfer`](#moving-the-store-to-another-server-make-transfer) instead of the
manual steps below.

**2. Fix `.env`** (three keys, nothing else):

```bash
DOCKERCART_DOMAIN=store.example.com   # the real domain
DOCKERCART_HTTP_PORT=80               # NOT 8080 from the local stand
DOCKERCART_HTTPS_PORT=443             # NOT 8443
#DOCKERCART_URL=                      # leave unset: derived (a leftover dockercart.local
#DOCKERCART_HTTPS_URL=                #  line is commented out by start.sh automatically)
```

**3. Start in the right mode**, so TLS and the Traefik labels follow the new domain:

```bash
make start            # pick e.g. 6) Traefik HTTPS (Let's Encrypt)
# or: make start ARGS="--traefik --le"
```

**4. Audit what is still baked in** — content is the only part that does not follow:

```bash
make retarget-check   # read-only, also part of `make doctor`
```

It reports, per section, everything that does not match the store URL and what to do about
it: the local `:8080` port trap, an explicit `DOCKERCART_URL` that wins over the domain, a
stale `robots.txt`/`sitemap.xml`, the stored robots body (`config_indexing_robots`),
multistore rows in `oc_store` (not synced by the entrypoint), webhook endpoints
created on the local stand, and content columns
(`*_description.description`, `oc_landing_block_description.content`, …) that mention an old
host. Exit code is non-zero when something must be fixed.

| Baked in | Follows the domain? | Fix |
|---|---|---|
| `config.php` | yes, on boot | — |
| `robots.txt` Sitemap line | yes, on boot (placeholder, scheme and port are normalised) | — |
| `sitemap.xml` | yes, on boot **if** the URL changed (regenerated in the background) | `php /var/www/html/bin/dockercart_sitemap_generate.php` to do it now |
| `oc_setting.config_indexing_robots` | no (only its Sitemap line follows) | System → Indexing → Save |
| `oc_store.url`/`ssl` (multistore) | no | Settings → Stores |
| Webhook subscription URLs | no | Integrations → Webhooks: disable/recreate |
| Pasted absolute links in descriptions | no | rewrite by hand (the check lists table.column) |
| `oc_order.store_url` | no | left alone on purpose (order history) |
| `oc_api_idempotency` | no | test/API replay records; safe to prune |

**5. Re-check.** `make retarget-check` until it prints `✓ Nothing points at another host.`,
then `make doctor` for the containers/certificate side.

### Moving the store to another server (`make transfer`)

For a full server-to-server move (code, media, persistent storage and the database) run
one command **on the source server**. It only copies the files, `.env` and a fresh database
dump; it does **not** start the stack or restore the database on the target:

```bash
make transfer user@host:/srv/dockercart
make transfer TARGET=user@host:/srv/dockercart   # equivalent form

# with server-specific .env overrides:
make transfer user@host:/srv/dockercart \
  DOMAIN=shop.example.com HTTP_PORT=80 HTTPS_PORT=443 MODE=le
```

Prerequisites:

- SSH access from the source to `TARGET` (an SSH key is recommended; password auth works
  too, but may prompt several times).
- `bash` and `find` on the target; for the `scp` fallback also `tar` and `gzip`. Docker,
  Compose and `make` are not needed on the target for the transfer itself.
- An empty (or not yet existing) target directory; `FORCE=1` allows writing into a
  non-empty one (it overwrites files and the copied dump is added to `backups/`).
- Both `make transfer user@host:/path` and `make transfer TARGET=user@host:/path` are
  accepted.
- The source stack running (the database is dumped via `make backup`).

The script chooses `rsync` when it is installed on both servers; otherwise it falls back
to `scp` (a `tar.gz` archive over `scp`). Override the detection with
`TRANSPORT=rsync|scp`.

Server-specific `.env` values can be changed in the same command; the source `.env` is
never modified, the overrides are applied to a temporary copy that replaces `.env` on the
target so it is ready for the first start (which you run separately):

| Option | Effect on the target `.env` |
|---|---|
| `DOMAIN=shop.example.com` | Sets `DOCKERCART_DOMAIN`; drops explicit `DOCKERCART_URL`/`DOCKERCART_HTTPS_URL` and `SSL_DOMAIN` so URLs and the certificate follow the new domain |
| `HTTP_PORT=80`, `HTTPS_PORT=443` | Set `DOCKERCART_HTTP_PORT` / `DOCKERCART_HTTPS_PORT`; drop explicit URL overrides so the URL is derived from domain + ports |
| `MODE=...` | `http`, `ssl`, `le`, `traefik`, `traefik-ssl` or `traefik-le`: sets `DOCKERCART_COMPOSE_FILES` + `DOCKERCART_LAST_START_MODE`, drops `DOCKERCART_SSL_ENABLED` and explicit URLs. Omitted = reuse the source mode |
| `PROJECT=myshop` | Sets `COMPOSE_PROJECT_NAME`, `DOCKERCART_NETWORK` (`myshop-network`) and `DOCKERCART_ROUTER_NAME` |
| `CERTRESOLVER=le` | Sets `TRAEFIK_CERTRESOLVER` (Traefik LE mode) |
| `EMAIL=admin@shop.example.com` | Sets `ADMIN_EMAIL` and `SSL_EMAIL` |
| `ENV_SET="KEY=value KEY2=value"` | Extra arbitrary `.env` keys (values without spaces; applied last, so it wins) |

Without any of these options `.env` is copied as-is (domain, ports, passwords and start
mode preserved). When moving a local stand that used `DOCKERCART_HTTP_PORT=8080` to a
server on 80/443, pass `HTTP_PORT=80 HTTPS_PORT=443` too — an omitted port keeps the
source value.

What is transferred:

- the whole project tree, including `.git`, local changes and `.env` (copied verbatim);
- `upload/image`; `storage/vendor`, `storage/download`, `storage/documents`,
  `storage/fonts`, `storage/dockercart`, `storage/modification`;
- a fresh database dump from `make backup` (written to the target's `backups/`, mode 0600).

What is not transferred: `node_modules/`, `.cache/`, old `backups/`, `storage/cache/`,
`storage/session/`, `storage/logs/`, `docker/nginx/logs/` (the directory and its
`.gitkeep` are kept) and `docker/nginx/cache/` (runtime cache owned by the container's
nginx user with mode `0700`, unreadable by the host deploy user — Docker recreates it on
the target). MariaDB is moved as a logical dump, not by copying its volume;
Redis and Manticore are rebuilt on the target.

The transfer finishes after copying the files and dump. It does not launch anything on
the target, so the database is not restored automatically. To finish, log in to the
target and start the stack in the mode recorded in `.env` (or pass `ARGS=...` explicitly),
restore the newest dump, then stop and start once more:

```bash
ssh user@host
cd /srv/dockercart
make start                 # choose the mode prepared in .env, or pass ARGS="--traefik --le"
make restore               # restores the newest backups/backup_*.sql
make stop && make start    # clears Redis and rebuilds Manticore from the restored DB
```

If the target server needs a different domain, ports or mode, pass `DOMAIN=...`,
`HTTP_PORT=...`, `HTTPS_PORT=...` and/or `MODE=...` to `make transfer` so the target `.env`
is rewritten before the first start. Content, webhooks and other absolute URLs stored in
the database still need the audit: run `make retarget-check` on the target and follow the
checklist in [Moving the store to another domain](#moving-the-store-to-another-domain-local--server).
Finish with `make doctor` on the running target.

### Standalone Mode

The default deployment. Nginx binds to `DOCKERCART_HTTP_PORT` (80) and optionally `DOCKERCART_HTTPS_PORT` (443). If `DOCKERCART_URL` is not set, `start.sh` derives it from `DOCKERCART_DOMAIN` + the HTTP port automatically, so a non-default port (e.g. `8080`) just works — internal links, `config_url`, `robots.txt` and `config.php` all include the port. On a clean install the default port is 80 (no prompt). To use a non-default port, either set `DOCKERCART_HTTP_PORT` in `.env` and run `make restart`, or set `DOCKERCART_URL` explicitly (e.g. `http://shop.local:8080`) — an explicitly set URL always wins and `start.sh` never rewrites `.env` (a left-over `dockercart.local` placeholder is the one exception: it is dropped from `.env`).

```bash
make start               # interactive: pick Standalone HTTP / self-signed / Let's Encrypt
make start ARGS="--ssl"  # HTTPS with self-signed certificate
make start ARGS="--le"   # HTTPS with Let's Encrypt (requires public DNS + port 80/443 access)
```

The certificate host is `DOCKERCART_DOMAIN` (with `SSL_DOMAIN` acting as an optional
override, see the env table above). When Let's Encrypt is selected and the configured
domain cannot pass ACME validation (e.g. the `dockercart.local` default), an
interactive `make start` asks for the public domain right there and saves it to `.env`;
a non-interactive run fails with an explanation instead of starting a stack whose
certificate can never be issued.

### Traefik Mode

Use when you already run Traefik as an external reverse proxy. Requires an existing `traefik` Docker network.

```bash
make start ARGS="--traefik"        # HTTP
make start ARGS="--traefik --ssl"  # HTTPS (self-signed)
make start ARGS="--traefik --le"   # HTTPS (Let's Encrypt)
```

#### Real client IP behind the proxy

nginx trusts `X-Forwarded-For` only from private/loopback networks
(`set_real_ip_from 10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`,
`127.0.0.1/32`, `::1/128`, `real_ip_recursive on`; see
`docker/nginx/templates/nginx.conf.template` → *Real client IP*). Traefik
connects from a private docker network, so `$remote_addr` — and therefore
everything the application sees as the client — becomes the real visitor.

- Without it, every request looked like it came from the Traefik container:
  the per-IP `limit_req` zones degraded to one global bucket and the admin API
  key IP allowlist (and audit logs) saw the proxy address, so both could be
  bypassed by any client.
- A direct client on the published port keeps its own address and cannot forge
  `X-Forwarded-For` (its address is not a trusted proxy).
- If your proxy lives on a **routable** network (or you front the stack with a
  CDN that connects from a public range), add that CIDR to the list — or replace
  it — and reload nginx (`docker compose exec nginx nginx -s reload`). Do not add
  `0.0.0.0/0`.
- Some containers (image resizing, the scheduler) talk to Apache directly and
  are unaffected; the API key allowlist always sees what nginx forwards.

In `--le` mode Traefik runs the ACME client itself: the nginx router is tagged
`tls.certresolver=<TRAEFIK_CERTRESOLVER>` (default `letsencrypt`, see
`docker-compose.traefik.le.yml`).
That name must exist as a `certificatesResolvers` entry in the **external** Traefik's
static config, and `DOCKERCART_DOMAIN` must resolve to this host on ports 80/443.
A name mismatch is silent from Traefik's side — it logs `Router uses a nonexistent
certificate resolver` and keeps serving its default self-signed certificate — so
`start.sh` reads the running Traefik's `--certificatesresolvers.<name>.*` arguments
before starting and **aborts** when `${TRAEFIK_CERTRESOLVER}` is not among them.
When the Traefik container is not visible from this host (different host, socket
proxy, file-based config) the check only warns, and the certificate is verified
after start-up instead (see [TLS / 526 troubleshooting](#tls--526-troubleshooting)).
Set `TRAEFIK_CERTRESOLVER` in `.env` whenever your Traefik calls the resolver
something else.

### TLS / 526 troubleshooting

Cloudflare in front of the stack turns an origin-certificate problem into an
opaque `Error code 526` ("invalid SSL certificate"). `make doctor` runs every
check below in one pass; the table maps a symptom to the check that names the
cause.

| Symptom | Cause | Check | Fix |
|---|---|---|---|
| `Error code 526`, site reachable over HTTP | Traefik serves its **default self-signed** certificate because the router's resolver does not exist or ACME never succeeded | `openssl s_client -connect <origin>:443 -servername <domain> </dev/null \| openssl x509 -noout -subject` → `CN=TRAEFIK DEFAULT CERT`; `docker logs <traefik> 2>&1 \| grep -i 'certificate resolver\|acme'` | `make doctor` (prints the resolvers the proxy defines), then set `TRAEFIK_CERTRESOLVER` to one of them and `make restart` |
| Cloudflare edge certificate valid, origin still 526 | `TRAEFIK_CERTRESOLVER` ≠ the proxy's `certificatesResolvers.<name>` | `docker inspect <traefik> --format '{{json .Args}}' \| grep -o 'certificatesresolvers\.[A-Za-z0-9_-]*'` | same as above; `start.sh` refuses to start on a mismatch (`SKIP_TRAEFIK_RESOLVER_CHECK=1` overrides) |
| nginx restart-loops / 502 / 521 even with a valid certificate | `docker/nginx/logs` is not writable by the container's root (host bind mount owned by the deploy user, `cap_drop: ALL` without `DAC_OVERRIDE`) | `docker logs <nginx> --tail 5` → `open() "/var/log/nginx/error.log" failed (13: Permission denied)` | nothing to do on the host: `make restart` recreates nginx and its entrypoint takes ownership of the directory |
| ACME challenge never completes although the domain resolves | port 80 blocked, or Cloudflare "Always Use HTTPS" redirects the challenge away | `curl -sI http://<domain>/.well-known/acme-challenge/probe` answers from the origin (404), not with a redirect | allow HTTP to the origin (Traefik solves HTTP-01 on its own `web` entrypoint); the path is exempt from the antibot map and served by `location ^~ /.well-known/acme-challenge/` (`docker/nginx/conf.d/dockercart.conf`, `docker/nginx/templates/nginx.conf.template`) |

Verified on a Cloudflare-proxied instance: **HTTP-01 works through the CF proxy**
(the challenge path is not redirected and reaches Traefik), so DNS-01 and
Cloudflare Origin Certificates are *not* required. The zone's SSL/TLS mode must
be **Full (strict)** — "Flexible" produces a redirect loop or error 521 even
with a perfectly valid Let's Encrypt certificate on the origin.

### FTP Add-on

The FTP server (vsftpd) provides chrooted access to `./upload/image` for external image management.

```bash
make ftp
```

**Security notes (behaviour is unchanged on purpose).** The FTP profile is a
compatibility feature for shops whose image workflow depends on it, so the
defaults stay as they are and the risk is documented instead:

| Property | Current default | Risk / mitigation |
|---|---|---|
| Transport | plain FTP (`FTP_PORT=21`), `FTP_TLS` off | Credentials and files cross the network in clear text. Use it only on a trusted network/VPN, or publish it through a firewall allowlist (never on a public IP without `FTP_TLS`). |
| Write root | `./upload/image` inside the webroot | Uploaded files are reachable at `/image/...`. Both front ends refuse to execute PHP there (`docker/apache.conf` `<Directory /var/www/html/image>` + `php_admin_flag engine off`, nginx `location ~ ^/image/.*\.(php|phtml|phar)$ { deny all; }`), and `tools/tests/cases/image_php_guard.php` fails the build if that regresses. Still treat the directory as untrusted input: images are served from the store origin. |
| Permissions | `FTP_LOCAL_UMASK=000`, `FTP_FILE_OPEN_MODE=0777` | Files written by the FTP user are group/world-writable so the panel can edit them as `www-data`. This is why nobody else should be able to log in to the host: any local user could modify a served image/HTML fragment. |
| Password | generated by the setup wizard into `.env` (`FTP_PASS`) | Rotate it with `make ftp` after removing the container; do not reuse the admin/DB password. |

The FTP container is optional (`profiles: ftp`), so it does not run unless
`make ftp` is used. On a production store the safer pattern is SFTP/rsync over
SSH to the host, or the panel's own file manager (which is permission-checked).

---

## 5. Development

### MVC Conventions

The codebase follows OpenCart 3 MVC patterns:

| Layer | Catalog (frontend) | Admin |
|---|---|---|
| Controller | `catalog/controller/{section}/{name}.php` | `admin/controller/extension/module/{name}.php` |
| Model | `catalog/model/{section}/{name}.php` | `admin/model/extension/module/{name}.php` |
| View | `catalog/view/theme/dockercart/template/{section}/{name}.twig` | `admin/view/template/extension/module/{name}.twig` |
| Language | `catalog/language/en-gb/{section}/{name}.php` | `admin/language/en-gb/extension/module/{name}.php` |

Language files must be kept in sync across all locales (`en-gb`, `ru-ua`, `uk-ua`, etc.).

### Code Style (PHP)

- **Indentation:** tabs (not spaces) — enforced by `.php-cs-fixer.php`
- **Strict types:** `declare(strict_types=1);` at the top of new files
- **Model loading:** use `$this->load->model()` — never instantiate directly
- **Language loading:** use `$this->language->load()` before `$this->language->get()`
- **Database:** access via `$this->db->query()` — never raw `mysqli_*` or PDO

### Static Analysis

```bash
# PHP syntax check (CI: runs on push to main + PRs)
find upload -type f -name "*.php" ! -path 'storage/vendor/*' -print0 | xargs -0 -P4 php -l -n

# PHPStan (level 1)
./storage/vendor/bin/phpstan analyze -a ./storage/vendor/autoload.php --no-progress

# PHP-CS-Fixer (tabs)
./storage/vendor/bin/php-cs-fixer fix --dry-run --diff
```

### Frontend

- **JavaScript:** ES6+ vanilla JS — no jQuery in storefront code
- **CSS:** Tailwind CSS 3 — build with `npm run build:css`, watch with `npm run watch:css`
- **Icons:** Lucide icons — not Font Awesome
- Compiles to `upload/catalog/view/theme/dockercart/stylesheet/tailwind.css`
- **Voice search** (Web Speech API): microphone button on catalog search inputs (header + results page),
  injected script `upload/catalog/view/javascript/dockercart_voice_search.js` via the
  `catalog/view/common/header/after` event. Toggle: admin → Search module → Autocomplete → "Enable Voice Search".
  Recognized phrase fills the input and fires an `input` event (autocomplete picks it up); no auto-submit.
  Works in Chrome/Edge/Safari over HTTPS; hidden in unsupported browsers

### Theme branding (logos & favicon)

`extension/module/dockercart_theme` (Extensions → Modules → *Theme Settings*) is the
single source of branding: `dockercart_theme_logo_light` (header, checkout, light
sections and outgoing mail), `dockercart_theme_logo_dark` (dark header/footer
surfaces only — never falls back to the light logo) and
`dockercart_theme_favicon_master` (storefront favicon, admin favicon, landing/layout
builders; an empty master falls back to the pre-module
`theme_dockercart_favicon_master`). `Dockercart\Theme\Branding`
(`upload/system/library/dockercart/theme/branding.php`) owns the keys, the
missing-file degradation and the image URL; the store forms no longer carry
`config_logo` / `config_icon`, and
`docker/mysql/migrations/20261226_remove_store_logo_icon.sql` deletes their stale
`oc_setting` rows (no backfill — re-upload in Theme Settings). Branding is global:
all stores share the active theme's logos and favicon; when no logo is set the
mail header falls back to the store name text. Guarded by
`tools/tests/cases/theme_branding.php` and `theme_logo_variants.php`.

The optional **logo text** (`dockercart_theme_logo_text`, `{"<language_id>":"..."}`)
is a Google-style brand lockup: the text sits to the right of the logo in the
storefront header, footer and checkout. `Dockercart\Theme\LogoText`
(`upload/system/library/dockercart/theme/logo_text.php`) owns the per-language
resolution with a first-non-empty fallback; `common/header`, `common/footer` and
`checkout/dockercart_checkout` publish the resolved string as `logo_text` for
both the bundled free theme and installed paid themes. Guarded by
`tools/tests/cases/logo_text.php`.

### Theme settings & the brand colour (paid themes only)

`extension/module/dockercart_theme` (Extensions → Modules → *Theme Settings*) owns the
`dockercart_theme` settings group. Its **brand colour** (`dockercart_theme_brand_color`, one
hex value) is a paid-theme feature: the form marks it with a `PRO` badge, a state note naming
the active theme, and applies it on the storefront **only** when the active theme directory is
not the bundled `dockercart` one — that free theme hard-codes Tailwind's blue palette, which
is exactly what the note says.

- `Dockercart\Catalog\BrandColor` (`upload/system/library/dockercart/catalog/brand_color.php`)
is the single source of truth: it normalises the stored value to `#rrggbb` (3- and 6-digit
spellings, anything else is rejected), derives the tokens and answers the free-theme question
(`FREE_THEME_DIRECTORY`).
- Tokens a theme consumes: `--dc-brand`, `--dc-brand-hover` (12 % darker),
`--dc-brand-soft` (10 % colour + 90 % white) and `--dc-brand-contrast` (`#ffffff` or `#111827`
by WCAG relative luminance).
- Delivery is theme-agnostic: the static event `view/common/header/after` →
`event/theme_brand/after` (`upload/system/config/catalog.php`) injects one
`<style id="dc-brand-tokens">` before `</head>`, so an installed paid theme needs no template
change and the free theme never receives it. An empty (or invalid) value emits nothing.
- The admin form mirrors the derivation in JavaScript for the live preview; the server value
is the source of truth. `tools/tests/cases/brand_color.php` pins the spellings, the palette,
the free-theme rule, the event registration, the admin field/PRO note and the language parity.

Its sibling directly below the brand colour, **category images in the menu**
(`dockercart_theme_menu_category_images`, `0|1`, default off), follows the same
paid-theme rule via `Dockercart\Catalog\MenuCategoryImages`
(`upload/system/library/dockercart/catalog/menu_category_images.php`), which delegates
the free-theme exclusion and the directory resolution to `BrandColor`. When the option
is on and the active theme is paid, the `common/menu` controller and the mobile tree in
`common/header` add an 80×80 `category.image` thumbnail to every category node (top
level, children, grandchildren) and pass `menu_category_images_enabled` to the
templates; the templates render that thumbnail *instead of* the small category `icon`.
A category without its own `image` falls back to the first product photo in the category
(`getFirstProductImageByCategoryId`, the same fallback as the category page), and the
Dallas/Boston flat mega-menu image cards use `image/category-placeholder.svg` when
neither exists. The effective flag is part of both tree cache keys
(`category.menu.tree.v6.*`, `category.mobile.tree.v5.*`), so toggling the setting applies
immediately instead of after the TTL. Paid-theme authors consume
exactly that contract: `category.image` is non-empty only under this gate. On the bundled
free theme the value is saved but never applied — the menu keeps showing the icons.
`tools/tests/cases/theme_menu_category_images.php` pins the gate spellings, the admin
wiring, the cache keys and the template surfaces.

### Admin language fields

- Multi-field language sections in core admin forms use the shared **`.dc-lang-tabs`
  component**: one language is visible at a time, with a tab strip above the panes. The
  component lives in `upload/admin/view/stylesheet/dockercart_language_tabs.css` and
  `upload/admin/view/javascript/dockercart_language_tabs.js`, both loaded by
  `upload/admin/view/template/common/header.twig` (CSS after `dockercart_dcx_ui.css`, JS after
  `dockercart_language_inline.js`). This covers store settings (`setting/setting.twig`,
  `setting/store_form.twig`), product/category/manufacturer/information, customers, blog,
  modules, payment/shipping, warehouse and repeatable rows.
  - Markup contract: `ul.dc-lang-tabs[role="tablist"][data-lang-tabs-group="…"]` → `li.dc-lang-tabs__item`
    → `a.dc-lang-tabs__link[role="tab"][aria-controls][aria-selected][data-language][data-lang-tabs-target]`,
    with `.lang-code` badge (`language.name|upper|slice(0,3)`: `ENG`, `УКР`, `РУС`), `.lang-name` label and
    optional `.dc-lang-tabs__count`; panes are `div.tab-content.dc-lang-tabs__panes` →
    `div.tab-pane.dc-lang-tabs__pane[role="tabpanel"][data-language]`.
    Do **not** use `.nav-tabs` (redefined globally with `!important`), `.dc-lang-pane` or
    `data-lang-code`/`data-lang-name` on component panes.
  - Each tab has a quiet `--dc-gray-100` surface; the active tab switches to the Dockercart
    `--dc-primary-light` tint with a primary border and merges with the content frame so the tabs
    and the fields read as one language section. The strip is inset from the left edge of the frame. The content in
    `.dc-lang-tabs__panes` has the visible border and padding, so it is obvious which fields belong
    to the tab; the shared field containers cancel their flex gap above it so no empty strip appears
    between the tabs and the frame. The product media gallery already sits inside `.dc-lang-frame`,
    so its inner panes drop the duplicate frame.
  - Render the tab strip only when `languages|length > 1`; with one language there is one
    active pane and no navigation. `body.single-language .dc-lang-tabs` also hides the strip.
    Inactive panes are never disabled, so every language field stays in the form and reaches POST.
    The component has no `fade` class (instant switch, no height jump) and uses only `--dc-*` tokens.
  - Clicking a tab switches every `.dc-lang-tabs` with the same `data-lang-tabs-group` (default
    `default`), updates `.active` and `aria-selected`, and remembers the chosen language for the
    session in `sessionStorage` (`dc_admin_lang_tabs:<group>`; storage errors are ignored).
    ArrowLeft/ArrowRight move focus, Home/End jump to the first/last tab, Enter/Space activates.
    For dynamically inserted forms/rows call `window.DockercartLanguageTabs.init(root)` after
    appending; programmatic switching uses
    `window.DockercartLanguageTabs.activate(group, languageId)` and dispatches
    `dc:lang-tab-change` on `document` with `{ group, languageId }` in `event.detail`.
  - Repeatable rows (review criteria, shop-feature cards, theme header/footer links) each
    get their own tab strip with a unique `data-lang-tabs-group` (for example
    `criteria-{row}`, `shop-feature-{row}`, `theme-header-link-{row}`) and initialize the new
    row with `DockercartLanguageTabs.init(row)`; this keeps rows from synchronizing each other.
  - Multiple sections in one form may share a group on purpose: store settings use
    `store-settings` for both store details and invoice seller details so both follow the
    selected language. The information builder CTA lives outside the panes so it stays
    visible on every tab; the settings meta-title-from-name switch instead mirrors under
    the Meta Title it controls in every pane (one logical switch, synced mirrors, hidden
    per-language flags emitted once).
  - Banner slides (`banner`) and product media (`product-images`, including the **All languages**
    tab) use the same component; slide counts use `.dc-lang-tabs__count`.
- **Simple per-field translations stay compact inline rows** (`dc-lang-input` with only the
  language code inside the input and the full name in a Bootstrap tooltip, e.g. attributes,
  options, localisation forms). The legacy stacked-pane mechanism (`dc-lang-pane` with
  `data-lang-code` / `data-lang-name` and `upload/admin/view/javascript/dockercart_language_inline.js`)
  remains supported as a fallback for simple/third-party templates; the script badges fields,
  groups variants by field name and handles rows added later via `MutationObserver`. Component
  panes never carry `dc-lang-pane` or `data-lang-*`, so the inline script ignores them.
- **TinyMCE fields:** rich-text fields inside language tabs (classic Description,
  module editors) use the same `.dc-lang-tabs` component with one editor visible at a time.
  The Advanced Description editor is shared across the outer language tabs: it moves into the
  active language pane and its localized fields refresh to that language when the tab changes
  (no nested tab strip), so its JSON keeps every language's content. On `dc:lang-tab-change`
  TinyMCE saves and safely resizes editors inside the newly active pane; TinyMCE 8 has no
  `Editor#resize()`, so the guard/`ResizeEditor` fallback is required. The shared Show/Hide
  classic-copy button still toggles the classic body of its language pane.
- **Blocks with no translated field are rendered once, outside the panes** — the information
  builder CTA sits above `.dc-lang-tabs__panes`, not inside the first language pane, so it
  remains visible on every language tab. The settings «Same as Store Name» switch is the
  deliberate exception: it belongs to the Meta Title field, so a synced mirror sits under
  that field in every pane (a single copy above the tab strip read as belonging to Store
  Name, and one in the first pane would vanish on every other tab). A row-global named
  field (`sort_order`) belongs outside the pane loop; otherwise only the last copy would reach
  POST. `tools/tests/cases/admin_language_panes.php` pins these rules.
- Page Builder / landing-page language tabs are a separate subsystem and are unchanged.

### Database Migrations

- **Location:** `docker/mysql/migrations/`
- **Naming:** `YYYYMMDD_short_description.sql`
- **Idempotency:** use `CREATE TABLE IF NOT EXISTS`, `ADD COLUMN IF NOT EXISTS`
- **Charset:** `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`
- **Apply:** `make migrate` (runs against running MariaDB container)
- **Regenerate base schema:** `make dump-init`

### Custom Files & Upgrade Safety

To keep `make update` working smoothly, your git repo must stay clean. For your own files (controllers, models, templates, language files, etc.) use prefixes that are already ignored by `.gitignore`:

| Prefix | Example |
|---|---|
| `custom_` | `custom_checkout.twig`, `custom_controller.php` |
| `dockercart_custom_` | `dockercart_custom_shipping.php` |
| `dc_custom_` | `dc_custom_payment.php` |

These files won't appear in `git status` — the repo stays clean and `make update` won't block.

**Alternative:** for files you can't rename, use `.git/info/exclude` — a local-only gitignore that never enters the repository:

```bash
echo "my-custom-extension.php" >> .git/info/exclude
```

**Important:** `make update` only checks `--untracked-files=no`, so untracked (new) files are fine. Modified tracked files (core edits) will cause an error — don't edit core files directly, use OCMOD or event hooks instead.

---

## 6. Scheduler

The scheduler daemon (`upload/bin/dockercart_scheduler.php`) is a generic cron dispatcher. It reads scheduled tasks from the `oc_dockercart_scheduler_task` table and spawns workers on schedule — there are no hardcoded handler classes.

### How It Works

1. The daemon polls `oc_dockercart_scheduler_task` every `SCHEDULER_POLL_INTERVAL` seconds
2. When a task is due, it forks a worker process with the configured `workerCommand`
3. Workers run with `SCHEDULER_WORKER_TIMEOUT` max execution time
4. Task execution history is logged

### Registration API

Extensions register tasks at install time via the `DockercartScheduler` library:

```php
$this->load->library('dockercart/scheduler');

// Singleton task
$this->dockercart_scheduler->registerTask(
    'currency_refresh',
    'Currency Refresh',
    'php /var/www/html/bin/currency_refresh.php',
    '0 */6 * * *',
    true
);

// Per-profile task (e.g., per-profile import)
$this->dockercart_scheduler->registerProfileTask(
    'import_profile',
    5,
    'Import Profile #5',
    'php /var/www/html/bin/import.php --profile=%d',
    '0 3 * * *',
    true
);
```

| Method | Use case |
|---|---|
| `registerTask($type, $name, $workerCommand, $schedule, $enabled)` | Singleton tasks |
| `unregisterTask($type)` | Remove all rows for a type |
| `registerProfileTask($type, $sourceId, $name, $workerCommand, $schedule, $enabled)` | Per-profile tasks |
| `unregisterProfileTask($type, $sourceId)` | Remove a specific profile row |

The `%d` placeholder in `workerCommand` is substituted with `source_id` at runtime.

### Management

```bash
make scheduler-logs       # Follow scheduler logs
make scheduler-restart    # Restart scheduler container
make scheduler-reload     # SIGHUP — reload code without restart
make scheduler-status     # Check if running
```

System tasks (`is_system = 1` rows) are not listed in Tools → Scheduler — they
are infrastructure, registered by migrations and meant to stay on the schedule
the migration sets: `webhook_deliver` (every minute), `webhook_cleanup` (daily),
`session_gc` (hourly, see [Sessions](#sessions)), `cart_gc` (hourly, guest carts
and stale checkout claims — see [Storefront cache](#cache--redis)), `backup_s3`
(host cron only).

---

## 7. Backup

### Local Backups

```bash
make backup   # Dumps database to a timestamped .sql file; keeps the newest
              # BACKUP_KEEP dumps (default 5), older ones are deleted
make restore  # Restores from a dump file
```

The dump is written with `umask 077` and re-chmodded to `0600`: it contains every
customer record, order and password hash, so it must not be world-readable. Store
backups outside the webroot; only `backups/` on the host is used by
`make restore` (`ls -t backups/*.sql | head -1`).

### S3 Backup (optional)

Off by default. Provides one-shot `tar.gz` backup of the database, uploaded images, downloads, and modifications to S3 or S3-compatible storage.

**Architecture:**

- **Worker:** `upload/bin/dockercart_backup_s3.php` — PHP CLI, runs in the `backup-worker` Compose service (profile: `backup`, never started by `make start`)
- **Trigger:** host cron → `COMPOSE_PROFILES=backup docker compose run --rm --no-deps backup-worker`
- **S3 client:** rclone (installed in Dockerfile), config at `/var/www/storage/.rclone.conf` generated at container start
- **Staging:** `/var/www/storage/backup/` — local tar.gz deleted after successful upload
- **Retention:** deletes S3 objects older than `BACKUP_S3_RETENTION_DAYS` (default 7)

**Setup:**

1. Set `BACKUP_S3_ENABLED=true` and all `BACKUP_S3_*` vars in `.env`
2. `make start` (builds image with rclone)
3. `sudo ./install-backup-cron.sh` (writes `/etc/cron.d/dockercart-backup`)

```bash
# Manual one-shot
make backup-s3
```

---

## 8. Release Workflow

Releases are automated from `main` via `semantic-release`.

### Conventional Commits

Commit messages must follow the [Conventional Commits](https://www.conventionalcommits.org/) specification:

```
feat: add product label field
fix: resolve cache invalidation on price update
feat!: breaking API change
```

### Automated Release

On push to `main`, semantic-release:

1. Determines the next version from commit messages
2. Generates `CHANGELOG.md`
3. Updates `VERSION` and `package.json`
4. Creates a Git tag (`vX.Y.Z`)
5. Publishes a GitHub Release

### Preview

```bash
npm run release:dry-run
```

---

## 9. Core Updates

The built-in `make update` command pulls new code and applies migrations — a single command to upgrade your store.

### What It Does

```bash
make update
```

1. **Lock** — prevents concurrent updates via `.update.lock`
2. **Git fetch + fast-forward pull** — pulls changes from `origin` into your current branch
3. **Apache recreation** — recreates the container to refresh bind mounts (single-file mounts such as configs, and to pick up the new image when the Dockerfile changed)
4. **OCMOD refresh** — rebuilds modification cache for the new code
5. **SQL migrations** — applies any pending migrations from `docker/mysql/migrations/`

### Safety Checks

- **Clean repo required (with one exception):** modified tracked files outside `upload/` block the update. Commit or stash them first, or use `ALLOW_DIRTY=1 make update` to skip the check. The GUI updater (`admin/cli/dockercart_update.php`) copies `upload/` directly into the bind mount without advancing git HEAD, which leaves those paths "dirty": modified, deleted (the GUI pruner removes files upstream still ships) and untracked (files the release adds). `make update` automatically reconciles exactly those GUI-managed paths before pulling — it resets tracked `upload/*` changes in a single `git checkout` (retrying if the IDE holds `.git/index.lock`), restores deleted tracked files, and removes untracked `upload/*` files that upstream provides. Untracked files that upstream does **not** ship are left alone, so **running the GUI updater and then `make update` works without manual cleanup**. Untracked `upload/*` files whose content differs from upstream are copied to `storage/dockercart_update/backup/reconcile-<timestamp>/` before removal; `storage/dockercart_update/manifest.json` (written by the GUI) identifies GUI copies.
- **Detached HEAD:** not supported — you must be on a branch.
- **Diverged branches:** if local and remote have diverged, manual intervention is required.

### Deployment provenance

Both update paths write a small record into `storage/dockercart_update/` (bind-mounted, visible to both the host and the container), so each side knows what the other did:

- `deployed.json` — written by whichever path deployed last: `{ "source": "gui" | "git", "remote", "branch", "sha", "version", "deployed_at" }`. The GUI worker resolves `sha` with `git ls-remote` (provider-agnostic; no local `.git` needed), so the record identifies the exact commit even when the branch has since moved.
- `host-git.json` — written by `make update` on every run: `{ "origin", "branch", "head", "version", "checked_at" }`.

`make update` reads `deployed.json` before reconciling and logs a warning when the GUI deployed from a different repository/branch than the git checkout; it also uses the recorded `sha` as an exact reference when comparing GUI-copied files.

**The update source is fixed, not configurable.** The GUI downloads only `https://github.com/kdbsoft/dockercart`; its branch is read from `host-git.json`, which `start.sh` writes on every boot and `make update` refreshes on every run. `main` is the fallback when the record is missing or has no branch (e.g. a tarball install or detached HEAD). `Dockercart\UpdateSource` is the single resolver used by the admin model, the scheduled version check and `admin/cli/dockercart_update.php` (which takes no source arguments). The admin **System → Update** page shows this source read-only and warns when the host git checkout differs — e.g. the checkout is a fork, where `make update` would deploy different code. There is no repository/branch form: pointing the updater at an arbitrary repository would let it download and execute arbitrary code.

### Skip Migrations

If you only want to pull code without touching the database:

```bash
SKIP_MIGRATIONS=1 make update
```

### What to Check After Update

1. Review `upload/VERSION` to confirm the new version
2. Check the [changelog](https://dockercart.net/changelog) for breaking changes
3. Verify the storefront and admin panel load correctly

Full script: `update.sh`

### Automatic Update-Availability Check

The admin "System Update" page and the header update-bell show whether a newer version is available. The remote version/changelog are cached in `oc_setting` (keys `dockercart_update_*`) by a background scheduler task `dockercart_update_check` → `bin/dockercart_update_check.php`, running hourly.

Admin page loads and the header update-bell **only read the cache** — they never make a network request, so views are never blocked on the remote repo. The "Check" button on the update page forces a fresh network fetch (`refreshUpdateInfo()`) and updates the cache. If the scheduler is disabled, the cache simply goes stale until a manual "Check" or scheduler re-run.

If network fetching fails (e.g. no outbound internet / DNS), the worker writes the reason to its log (`docker/scheduler/...` or `make scheduler-logs`) — e.g. `Resolving timed out` — so an empty changelog is diagnosable rather than mysterious.

---

## 10. Security

### Reporting Vulnerabilities

Report security issues via email to **security@dockercart.net**.  
You will receive an acknowledgement within 48 hours.

See [`SECURITY.md`](../SECURITY.md) for the full policy.

### Hardening Checklist

- Change all default passwords in `.env` before production use
- Restrict admin panel (`/admin`) by IP allowlist or VPN
- Remove MariaDB port mapping in production (or bind to `127.0.0.1`)
- Always use HTTPS in production
- Keep base images updated: `docker compose pull && docker compose up -d`
- Ensure `./storage/` is not publicly accessible — it also holds the session
  store (`storage/session/<a>/<b>/sess_*`, authentication state; files are created
  `0640`, the entrypoint strips world access from older ones — flat *and*
  sharded, hence no `-maxdepth` in that `find`)
- Image execution is disabled in Apache — do not remove this restriction
- `upload/image` must contain media only: `tools/tests/cases/image_php_guard.php`
  fails when a `*.php`/`*.phtml`/`*.phar` appears there or when either front end
  stops denying execution below `/image/`
- `make backup` writes the dump `0600` (`umask 077`); a dump contains every
  customer record, order and password hash

### Request integrity (CSRF, cookies, escaping)

- **Every state-changing storefront request carries a CSRF token.**
  `common/header` publishes the session token as `window.dcCsrfToken`; the
  one-page checkout template adds `X-CSRF-Token` to every non-GET `ajax()` call
  and `checkout/dockercart_checkout` validates it (`hasValidCsrf()`, body key
  `csrf_token` or the header) in `customer`, `shipping_address`,
  `payment_address`, `shipping_method`, `payment_method` (set branch), `coupon`,
  `voucher`, `reward`, `updateCart`, `abandoned` and `confirm`. `confirm` is
  **POST-only** — a GET never creates an order. The Call-for-Price modal
  (`extension/module/dockercart_cfp_request/request`, which creates a real
  order) is POST-only, CSRF-checked and session-throttled (5 / 10 min).
- **Custom CSS/JS is a superuser capability.**
  `extension/module/dockercart_theme` lets only `Cart\User::isSuperuser()`
  (`user_group_id = 1`) write `dockercart_theme_custom_css`/`_js`; every other
  role sees the fields read-only and a save copies the stored values back
  (`editSetting()` replaces all rows of the code). The code runs in every
  storefront visitor's browser, which is exactly how an injected script would
  read an admin session.
- **Impersonation requires `modify customer/customer`.** `customer/customer/login`
  no longer relies on the list's `access` permission: a read-only role
  (e.g. accountant) gets the permission page, and both the allowed and the
  denied attempt are written to `storage/logs/error.log`. The row icon is hidden
  when `can_login` is false.
- **Customer passwords are Argon2id everywhere.** The admin customer model now
  writes `password_hash(..., PASSWORD_ARGON2ID)` with `salt = ''`, like the
  storefront; legacy salted-SHA1 hashes still verify and are upgraded on login.
- **JSON requests are escaped like form posts.** The REST APIs bypass
  `Request::clean()`, so free-text fields are escaped on write and decoded on
  read (`Dockercart\Api\Serializer`). Product identifiers (`model`, `sku`, `upc`,
  `ean`, `jan`, `isbn`, `mpn`) are escaped with their column budget;
  `no_html` rejects `<`/`>` and control characters; `image` must be a relative
  media path (`path` rule, no scheme, no `..`); `tracking_number` is limited to
  `[A-Za-z0-9._|/-]`.
- **CSV exports are formula-injection safe.** Every export goes through
  `Dockercart\Admin\Csv` (`cell()/line()/write()`), which prefixes a cell that
  starts with `=`, `+`, `-`, `@`, TAB or CR with an apostrophe.
- **Demo seed data is for evaluation only.** `DOCKERCART_SEED_MODE=demo` (the
  default) installs demo customers with the published password `demo123` and
  leaves the customer API enabled for one of them. The wizard warns and asks for
  an explicit confirmation when the domain is not local (``*.local``,
  `*.test`, `localhost`, private/loopback IPs); `start.sh` warns again on a
  fresh install. Set `DOCKERCART_SEED_MODE=clean` for a real store —
  `docker/mysql/clean_demo.sql` removes all demo content (catalogue,
  information pages, customers and orders) but keeps the configured payment
  and shipping methods (Cash on Delivery, Bank Transfer, Standard/Express
  Shipping, Local Pickup) so checkout works out of the box.

### Admin Roles & Permissions

Admin users belong to a group (`oc_user_group`). A group stores two route lists in
`oc_user_group.permission` (JSON): `access` (the page may be opened, checked by
`admin/controller/startup/permission.php`) and `modify` (changes may be saved).

**Administrator is an implicit superuser.** `Cart\User::hasPermission()` returns `true`
for `user_group_id = 1` regardless of the stored JSON, so every page — including pages
added by future updates — is available to it and no “add the route to the admin group”
migration is needed. The group cannot be deleted.

**Standard roles come from templates.** `upload/system/library/dockercart/roles.php`
(`DockercartRoles`) is the single source of truth for the ready-made role sets: sales
manager, support operator, content manager, SEO/marketer, courier, storekeeper and
accountant (read-only). Create them with **Users → User Groups → “Create standard roles”**:
the action is idempotent and matches existing groups by `oc_user_group.template_code`,
so renaming a group never produces a duplicate. A template can also be applied to any
group in its edit form (“Role Template”), after which the permissions can be tuned by hand.

**Action-level permissions (capabilities).** Instead of a third permission list, a
capability is a pseudo route stored in the `modify` list and checked with
`Controller::userCanModify()`, which accepts the parent route as an alternative:

| Capability | Route | Allows |
| --- | --- | --- |
| Order status | `sale/order/status` | `sale/order/addHistory`, `sale/order_detail/addHistory` |
| Shipments / tracking | `sale/order/shipment` | `sale/order_detail/addShipment`, `deleteShipment`, tracking-number `updateField` |

So a group holding `modify` on `sale/order` keeps full control, while a Courier group
holds only the two capabilities: it can move an order through its status flow and add a
tracking number, but cannot delete orders, edit prices, take payments or issue refunds.
Read-only roles get `access` without `modify`; the order pages then hide the editing
affordances (`can_edit` / `can_status` / `can_shipment` flags).

**When you add a new admin controller**, add its route to the templates in
`DockercartRoles::templates()` so the standard roles can reach it. Routes under
`startup/*`, `event/*` and `mail/*` are not navigable pages, are never permission
checked, and are hidden from the group form.

---

## 11. Configurable Products & Variants

Configurable products (a.k.a. "combined variants") allow a single product to have
multiple purchasable variants defined by axis options (e.g. Size × Color). This is
the DockerCart equivalent of OpenCart's product options, but with a dedicated variant
layer that holds its own SKU, price, stock, and image per combination.

### Data Model

| Table | Purpose |
|---|---|
| `oc_product_configurable` | Per-product configurable flag + `default_variant_id` (single source of truth for default) |
| `oc_product_configurable_option` | Axis options for a product (e.g. Size, Color) |
| `oc_product_variant` | One row per purchasable variant: SKU, price, quantity, image, `variant_hash` |
| `oc_product_variant_value` | Maps a variant to its axis option values (one row per axis) |
| `oc_dockercart_product_variant_customer_group_price` | B2B price override per variant + customer group |
| `oc_dockercart_product_variant_special` | Per-variant special prices (customer group, priority, date range, auto-renew) |

### variant_hash — O(1) Variant Resolution

`oc_product_variant.variant_hash` is a denormalized string built from the variant's
option value IDs, ordered by option ID and joined with `-` (e.g. `"123-456"`).

- **Built by:** `ProductConfigurable::buildVariantHash()` / `buildVariantHashFromValues()`
- **Maintained on:** `addVariant()`, `updateVariant()` (when `values` change)
- **Rebuilt by:** `rebuildVariantHashes($product_id)` — called after `setConfigurableOptions`
- **Unique index:** `ux_product_variant_hash (product_id, variant_hash)` — prevents duplicates
- **Used by:** `resolveVariant()` — single SELECT with unique index instead of N subselects

Changing the hash format is a **breaking change** that requires `rebuildVariantHashes()`
on all configurable products.

### Default Variant

The default variant is stored exclusively in `oc_product_configurable.default_variant_id`.

- Set via `setDefaultVariant($variant_id)` (admin AJAX action `setDefault`)
- When the default variant is deleted, a new default is auto-selected: first active
  variant by `sort_order ASC, variant_id ASC`
- The legacy `oc_product_variant.is_default` column was removed in migration
  `20260721_drop_is_default.sql`

### Axis Option Prices

For axis options (options used as variant axes), `product_option_value.price` is always
`0`. The real price lives on `product_variant.price`. This is enforced by:

1. `setConfigurableOptions()` zeroes existing POV prices when an option becomes an axis
2. Admin UI renders axis POV price/points/weight fields as `readonly` with a lock icon
3. `dcValidateAxisPrices()` JS handler zeroes any non-zero axis price on form submit
4. Migration `20260721_zero_axis_pov_prices.sql` cleans up legacy non-zero values

### B2B / Customer Group Prices

`ProductConfigurable::getAggregatedPriceRange($product_id, $customer_group_id)` accepts
an optional customer group ID. When provided, it `LEFT JOIN`s
`dockercart_product_variant_customer_group_price` and uses `COALESCE(cgp.price, pv.price)`.

The storefront (`product/product.php`) and cart (`cart.php`) both pass
`config_customer_group_id` so B2B customers see their negotiated variant prices.

### Variant Specials

Configurable products support per-variant special prices via the
`oc_dockercart_product_variant_special` table (managed in the admin Variants tab).

- Each variant can have multiple special price entries (different customer groups,
  priorities, date ranges).
- Specials are evaluated with `ORDER BY priority ASC, price ASC LIMIT 1` (same as
  `oc_product_special` for simple products).
- A variant special replaces the variant's effective price only when the special
  price is **lower** than the effective price (base variant price or B2B
  customer-group override).
- The storefront product page and cart both apply variant specials.

---

## 12. Buy X Get Y (BXGY)

BXGY promotions give customers a discount on a reward product when they buy a
qualifying trigger product. Rules are configured per-product in the admin
product edit form under Pricing → Promotions, similar to Gift Promotions.

### Data Model

Table `oc_product_bxgy`:

| Column | Type | Description |
|---|---|---|
| `product_bxgy_id` | INT PK | Auto-increment |
| `product_id` | INT | Trigger product (what the customer buys) |
| `reward_product_id` | INT | Reward product (gets the discount) |
| `trigger_quantity` | INT | How many trigger products to buy (default 1) |
| `discount_type` | ENUM | `free` or `percentage` |
| `discount_value` | DECIMAL | Discount value (0 for free, 50 for 50%) |
| `date_start` | DATE | Start date (0000-00-00 = always) |
| `date_end` | DATE | End date (0000-00-00 = always) |
| `auto_renew` | TINYINT | Auto-renew when expired |

### Calculation Logic

Library: `system/library/bxgy.php`

1. Collect all active BXGY rules for products currently in the cart.
2. Count total trigger product quantities.
3. For each reward product in the cart, find all applicable rules.
4. Select the **best single rule** (highest discount) — rules do not stack on
   the same reward product.
5. Apply discount: `min qualifying, trigger_sets × price` for free, or
   `min qualifying, trigger_sets × price × (value/100)` for percentage.

### Cart Integration

- `bxgy.php` library is loaded by `cart.php` controller.
- Per-item BXGY discounts are passed to the cart and checkout templates.
- Discounted items show: original price (strikethrough) + discounted price +
  BXGY badge.
- Total BXGY discount appears as a line in cart totals (via total extension).

### Admin UI

- Open product → Pricing → Promotions → Add → Buy X Get Y.
- Each BXGY card has: Reward Product (autocomplete), Trigger Quantity,
  Discount Type (Free/Percentage), Discount Value, Date Range, Auto-renew.

---

## 13. Order Multilingual Display

Orders snapshot localized strings at checkout time on the customer's language:
`oc_order.payment_method` / `shipping_method`, `oc_order_product.name`,
`oc_order_option.name` / `value`, `oc_order_total.title`. The snapshot is the
historical record (emails and invoices use it as-is) and is never rewritten —
but it is not translated when the viewer uses a different language.

### Resolution Layer (`system/library/order_localizer.php`)

`OrderLocalizer` re-resolves the snapshot into the **display language**
(`config_language_id`: admin UI language in admin, customer's current storefront
language in catalog) at render time, falling back to the stored snapshot when the
referenced entity or translation is gone:

| Method | Resolves from | Fallback |
|---|---|---|
| `paymentMethodTitle($order)` | `payment_code` → the extension's declared checkout methods (`Dockercart\PaymentMethods`, `getCheckoutMethods()` on its admin model) → `title`; a **pseudo** code (no dot) → the module pack (see the notes) | stored `payment_method` |
| `shippingMethodTitle($order)` | `shipping_code` → the extension's declared quotes (`Dockercart\ShippingMethods`, `getCheckoutQuotes()` on its admin model) → `title` + `delivery_time`; a pseudo code → the module pack | stored `shipping_method` |
| `paymentEntryTitle($payment)` | like `paymentMethodTitle` but for `oc_order_payment` rows | stored |
| `productName($order_product)` | `oc_product_description.name` by `product_id` | stored `name` |
| `optionName($order_option)` | `product_option_id` → `oc_option_description.name` | stored `name` |
| `optionValue($order_option)` | `product_option_value_id` → `oc_option_value_description.name` for select/radio/checkbox/color/image; free text (text/date/file) kept as stored | stored `value` |
| `totalTitle($total, $shipping_title)` | `shipping` → resolved shipping method; `sub_total/total/handling/low_order_fee/credit` → `text_*` keys from `extension/total/{code}`; `product_bundle` → `text_bundle_discount` from `checkout/cart` (the bundle total has no extension pack of its own); `coupon/reward/voucher` → same key + parenthesized token re-extracted from the stored title. Language files live in `catalog/language/`: in admin the resolver reads them directly for the display language, in catalog the session `Language` object is the storefront language | stored `title` |
| `countryName($order, $type)` / `zoneName($order, $type)` | `oc_country_description` / `oc_zone_description` by `{payment\|shipping}_country_id` / `_zone_id` (`COALESCE` to `oc_country.name` / `oc_zone.name`; table presence checked via `information_schema`, cached) | stored `_country` / `_zone` snapshot |
| `historyComment($entry)` | checkout-time `order_payment_method` marker (`comment_key` + `comment_params.code`) → re-renders `title` + `description` of the declared checkout method in the display language | `null` → caller uses stored comment |

Notes:

- `tax` total titles fall back to the stored snapshot: the tax rate id is not
  stored in `oc_order_total`, so the per-language `oc_tax_rate.name` is
  unreachable retroactively.
- Renamed/deleted products and options show the current translation in the
  display language, falling back to the order-time snapshot.
- Order status names were already multilingual (`oc_order_status` is
  `PRIMARY KEY (order_status_id, language_id)`, joined on the viewer's language).
- A **pseudo** code is a payment/shipping code the storefront writes itself
  instead of a payment/shipping extension: a call-for-price request
  (`cfp_request`), a 1-click checkout (`oneclickcheckout`), a storefront-written
  shipping method. Its snapshot carries the *customer's* language, so the
  resolver re-renders it from the module pack:
  - an explicit `OrderLocalizer::PSEUDO_PAYMENT_METHODS` entry wins when the
    pack key is not the standard one — `cfp_request` maps to
    `text_request_order` in
    `catalog/language/{code}/extension/module/dockercart_cfp_request.php`;
  - any other code **without a dot** is resolved by convention:
    `extension/module/<code>` → `heading_title`, then the platform prefix
    `extension/module/dockercart_<code>` (e.g. `oneclickcheckout` →
    `dockercart_oneclickcheckout`). The module ships `heading_title` in its
    storefront packs; the code is sanitized before it is used in a path. The
    file is read directly — the panel's `Language` object already holds other
    packs, so a missing pack must not be answered from its `heading_title`;
  - a **dotted** code is a real extension quote and is never treated as a
    module; an unknown code keeps the stored snapshot as before.
  The panel (latest orders, order list, order details, CSV export) and the
  customer's account pages share the resolver.
- A grouped payment or shipping method's contract (`getCheckoutMethods()` /
  `getCheckoutQuotes()`) lives on the extension's **admin** model, so the panel
  always re-localizes the title. The storefront account page resolves it only
  when the extension publishes the same hook from its catalog model; otherwise
  it keeps the stored snapshot (which is already in the order's own language).
  The bundled Universal Payment and Universal Shipping modules publish both
  hooks, so the demo store stays localized on the storefront as well.

### Surfaces

Resolution is applied in **controllers** (display layer) only — models keep
returning raw snapshots for reports and emails:

- Admin: `sale/order_detail` (detail, print, invoice — the bulk
  `printSelected` switches to the invoice language **before**
  `buildPrintData()`, so the PDF labels and the resolved names share one
  language; timeline; payments; address country/zone via `formatAddress`),
  `sale/order` (list, CSV export, the payment/shipment modals and
  `formatOrderAddress()` for the quick-edit/API address response), `sale/return`
  (list column, CSV export, form product rows), `warehouse/supplier_orders`
  (dropship list), `extension/dashboard/recent` (cards + product names),
  `extension/dashboard/dockercart_top_products` (its cache key follows
  `config_language_id`).
- Catalog: `account/order` (methods, products, options, totals, payments,
  address country/zone, order history comments **and** the structured
  `text_payment_note_*` notes), `account/return` (return product name).
- Reports (`extension/report/*`) keep the raw snapshots — they aggregate rows
  across orders and languages by design.
- The admin REST API (`/v1/orders`, store API) returns the stored snapshots as
  data — it is not a display surface and never translates them.
- Emails (`mail/order.php`) are unchanged — they use the order's own language.

### Structured Timeline Notes

Auto-generated admin notes («Payment received…», «Order total changed…»,
reversals) are stored with an i18n key so they render in the viewer's language:

- Migration `20260801_order_history_i18n.sql` adds
  `oc_order_history.comment_key` (varchar) and `comment_params` (mediumtext JSON)
  to `oc_order_history` — both idempotent, safe to re-run.
- `ModelSaleOrder::addOrderNote($order_id, $comment, $notify = false,
  $comment_key = '', $comment_params = [])` keeps the formatted text in
  `comment` (legacy display + email paths) and stores key + params alongside.
- Timeline rendering (`order_detail::getTimeline` →
  `renderTimelineComment()`) re-renders `sprintf(language->get($key), ...$params)`
  when a key exists; legacy rows without a key show the stored text as before.
- Note keys live in `admin/language/{en-gb,ru-ua,uk-ua}/sale/order.php`
  (`text_payment_note_*`, `text_payment_reversal_comment`,
  `text_overpayment_reversal_comment`). Keep all three locales in sync when
  adding new keys. The customer-facing subset is mirrored in
  `catalog/language/{en-gb,ru-ua,uk-ua}/account/order.php`
  (`text_payment_note_*`), and `account/order` renders `comment_key` +
  `comment_params` exactly like the admin timeline — the panel writes the note
  in its own language, the customer reads it in theirs.
- Manual notes/comments typed by an admin are free text and are never
  translated.
- The checkout (`extension/payment/dockercart_universal` `confirm()`) writes the
  selected payment method as an order history entry with
  `comment_key = 'order_payment_method'` and `comment_params = {code}` (the
  formatted title+description stays in `comment` as fallback). The timeline and
  the customer's order history render it through `OrderLocalizer::historyComment()`
  in the viewer's language; legacy entries without the marker show the stored
  text. `ModelCheckoutOrder::addOrderHistory()` (catalog) accepts the extra
  `$comment_key` / `$comment_params` arguments.
- Only one status entry is written per status change: when the payment `confirm()`
  runs with the same status the checkout already recorded (the common case where
  the payment method's order status equals the store default), the payment method
  is appended as a **note** (`addOrderNote()`, `order_status_id = 0`) instead of a
  second status record — the timeline then shows the single "Pending" entry plus a
  note with the payment method, not a duplicated status.
- Admin Order Details status changes go through the order flow (see
  [Order Flow](#14-order-flow)): the flow action buttons / "Change status"
  block call `addHistory`, which appends a timeline record only when the
  transition succeeds. Editing other order fields via panel save never adds
  a status record.

## 14. Order Flow

The order flow is a **configurable status workflow** built on top of the
existing `oc_order_status` catalogue — no separate state machine engine.
Operators move orders through the flow from the order details page; the
flow itself is edited on the **System → Order Flow** page.

### Configuration (`oc_setting`, store 0)

Two JSON settings define the flow:

| Setting | Meaning | Default |
|---|---|---|
| `config_order_flow_steps` | Ordered chain of status IDs. New orders start at the first step and advance one step at a time. | `["1","132","133","128","129"]` (Pending → Confirmed → Packing → Shipped → Delivered) |
| `config_order_flow_transitions` | Extra allowed transitions, map of `from status ID → [to status IDs]`, in addition to "forward to next step". | `{"1":["130","131"],"131":["130","132"],"132":["130","134"],"133":["130","134"],"128":["130","134"],"129":["134"]}` (Awaiting Payment as a side status from Pending back to Confirmed, Cancelled from every stage, Refunded after Confirmed) |

Rules:

- A step may always move **forward to the next step**; everything else
  (cancellation, refund, skips, backwards moves) must be listed as an extra
  transition.
- A status with **no outgoing transitions** (no next step, no extras) is
  terminal — it ends the flow (e.g. Cancelled/Refunded).
- Statuses not present in the chain are not reachable by the flow at all.
- When `config_order_flow_steps` is empty/absent the flow is **disabled** and
  any transition is allowed (backwards compatible with custom setups).

### Enforcement

`admin/model/sale/order.php addOrderHistory()` validates every transition
against the configured flow (`system/library/order_flow.php`, class
`OrderFlow`) and returns `false` when the move is not allowed. The AJAX
endpoints `sale/order/addHistory` and `sale/order_detail/addHistory` surface
the rejection as `error_invalid_transition`.

- **Override**: passing `override = true` skips validation entirely (timeline
  "Add History" form, "Change status" block on the order page). This is the
  escape hatch for exceptions; it is the same mechanism as before the flow.
- Re-setting the current status is a no-op and never blocked.
- Stock/commission side effects are untouched: they still follow
  `config_processing_status` / `config_complete_status` (the migration adds
  Packing to the processing statuses so stock is subtracted when an order
  enters Packing or Shipped).

### Order page UI

A horizontal stepper bar (`sale/order_flow_stages.twig`) renders under the
page header from the configured chain, with the current stage highlighted and
buttons for every allowed transition. Clicking a button opens a small modal
(comment + notify customer). Terminal transitions (Cancelled/Refunded) ask for
explicit confirmation. The free-form status select is still available: click
the **Order Status** value in the Order Details sidebar card (it is underlined
to signal it is clickable) to open the select with a "Force" checkbox that
bypasses validation. There is no separate "Change status" button.

Clicking the **Payment Method** / **Shipping Method** values in the same card
edits them in place — the select replaces the value, the change is saved
immediately (`sale/order_detail/updateField`, code first so the shipping quote
is recalculated server-side) and Enter/Escape/blur cancels. No Edit mode needed;
the same selects are still part of the Edit-mode form and its Save button.

The shipping list and the recalculation are contract-based: a grouped shipping
module publishes its quotes with a public `getCheckoutQuotes()` on its **admin**
model, and a quote for an existing order with a public
`getQuoteForOrder(array $order_info, float $subtotal, float $weight): ?array`
(`['cost' => float|null, 'title' => string]`, store currency).
`Dockercart\ShippingMethods` is the only caller
(`upload/system/library/dockercart/shipping_methods.php`), so
`ModelSaleOrder::recalculateShipping()` / `previewShippingQuote()` no longer
name an extension. A module without `getQuoteForOrder()` keeps the old
behaviour: the shipping line is not recalculated and the quote preview reports
unavailable.

The product card modal (order contents → click a product) makes its image
clickable: a lightbox with the whole gallery opens, loaded lazily from the
bundled Magnific Popup (`admin/view/javascript/jquery/magnific`). It shows the
**original uploaded file** — the same URL the storefront product page opens
(the popup image size settings were dropped in `0afaff87`); the lightbox is
stacked above the card overlay (`.mfp-*` z-index overrides in
`sale/order_detail.twig`) and Escape closes only the lightbox.

### Shipments (tracking numbers)

Order tracking lives in `oc_order_shipment` / `oc_order_shipment_item`
(migration `20260802_add_order_shipments.sql`). One row = one tracking
number; items store how much of each order product goes with that number,
so **partial shipments** are just several rows for the same order:

- The **Shipments** sidebar card lists every tracking number with its items,
  plus a shipping progress bar per product (shipped / ordered).
- The **transition modal** shows a tracking-number field and per-product
  quantities (pre-filled with the remaining amount) when the target status
  equals `config_order_flow_shipping_status` (default `128` Shipped; set on
  the System → Order Flow page). Confirming creates the shipment first and
  then moves the order status.
- Additional partial shipments can be added any time from the Shipments card
  (e.g. while the order is already Shipped).
- `oc_order.tracking_number` is kept in sync as a `|`-joined aggregate of all
  shipment tracking numbers (used by the order list / print views); deleting
  a shipment or an order product rebuilds it.

### Notes

- The default chain uses statuses `1, 132, 133, 128, 129` (131 Awaiting
  Payment is a side status, not a step); 132 (Confirmed), 133 (Packing) and
  134 (Refunded) are added by migration `20260801_add_order_flow.sql`. All
  three are plain `oc_order_status` rows — they can be renamed/translated in
  Localisation → Order Statuses and even removed from the flow without code
  changes.
- Admin-created custom statuses work unchanged: they are simply not part of
  the chain, so they require override to be set.
- The configurator (`sale/order_flow` controller + `sale/order_flow.twig`)
  validates submitted statuses against `oc_order_status` and writes the
  settings idempotently (`INSERT IGNORE`-style; re-running `make migrate`
  never clobbers your customizations — the seed only applies when the keys
  are absent).

## 15. Product Returns (full / partial / exchange)

Returns are multi-item entities (`oc_return_product` per returned order line,
migration `20260803_add_return_products.sql`) with a return **type**, a
**refund amount** and a **refunded** flag:

| Type | Meaning |
|---|---|
| `full` | Everything is returned. On completion the order is moved to the Refunded order status (134) |
| `partial` | Part of the items / quantities is returned; the order keeps its status |
| `exchange` | Items are returned to stock, no money is refunded (price difference is settled manually via the order's payment journal) |

### Workflow

- **Create from the order page**: the "More actions" menu on the order
  details page links to `sale/return/add&order_id=...`, which pre-fills the
  customer data and the order's line items (checkbox + quantity per item,
  unit price from the order).
- **Refund**: a "Refund money" checkbox plus the refund amount (JS
  auto-calculates: `full` → paid amount, `partial` → sum of selected items,
  `exchange` → 0). The amount is capped at `paid_amount`.
- **Completion** (return status → Complete, 3) automatically:
  1. restocks every returned item (`oc_product.quantity`, variant-aware),
  2. creates a reversal in the order's payment journal
     (`oc_order_payment`, `addOrderRefund()`, capped at `paid_amount`) and
     marks the return `refunded`, and
  3. for `full` returns, moves the order to the Refunded order status (134)
     via `addOrderHistory(..., override=true)`.
  Re-running the completion (already Complete) does nothing — restock/refund
  are guarded by the status change and the `refunded` flag.
- The admin return form still supports the legacy single-product path
  (manual product/model/quantity) when no order items are available.

### Catalog side

`catalog/model/account/return.php addReturn()` now also writes the returned
line into `oc_return_product` (linked to `oc_order_product`, including
variant and price), so customer-created return requests show full item
details in admin.

### Notes

- The return status machine is unchanged (Pending / Awaiting Products /
  Complete) — the money movement is tied to **Complete**, not to the action.
- `oc_return_action` (Refunded / Credit Issued / Replacement Sent) remains a
  descriptive field.
- Emails to the customer still go through the `admin_mail_return` event when
  a return history entry is added with `notify = 1`.

---

## 16. Warehouses & Dropshipping

Multi-warehouse stock, self-pickup and dropshipping (migration
`20260823_00_warehouses.sql`, core library `system/library/dockercart_warehouse.php`).

### Data model

| Table | Purpose |
|---|---|
| `oc_warehouse` | Warehouse registry: type (`physical`/`virtual`/`dropship`), `is_default`, `priority`, `status`, address + geo, `prepare_days`, `low_stock`, self-pickup (`allow_pickup`, `pickup_cost`, `pickup_note`), dropship supplier block |
| `oc_warehouse_schedule` | 7-weekday open flag per warehouse (`day_of_week` 1=Mon..7=Sun) |
| `oc_warehouse_schedule_window` | Multiple pickup windows per weekday (`time_from`/`time_to`) |
| `oc_warehouse_holiday` | `warehouse_id` 0 = shared holiday for all warehouses; `is_open` marks a "working holiday" |
| `oc_warehouse_stock` | **Source of truth**: `warehouse_id` × `product_id` × `variant_id` (0 = base), `quantity`, `unlimited` (dropship), `lead_time` override |
| `oc_warehouse_stock_movement` | Journal: signed `quantity`, `type` (`inbound`/`outbound`/`adjustment`/`transfer_in`/`transfer_out`/`order_subtract`/`order_restock`/`return`), `reference`, `order_id`, `transfer_id`, `user_id`, `comment` |
| `oc_warehouse_transfer` / `_item` | Transfers between warehouses; `status` `pending → in_transit → completed/cancelled`; stock moves on `completed` |

Existing tables altered:

- `oc_stock_reservation` + `warehouse_id` — holds are scoped to the warehouse
  the line was allocated to.
- `oc_order_product` + `warehouse_id`, `warehouse_name`, `estimate_date`
  (snapshot per line), and dropship-supplier fields `supplier_status`,
  `supplier_ordered_date`, `supplier_tracking`, `supplier_cost`.

`oc_product.quantity` / `oc_product_variant.quantity` remain the denormalised
**SUM cache** across warehouses (rewritten on every mutation via
`recomputeTotals()`). All legacy reads (cart, lists, sorting, `hasStock`,
badges) keep working. A dropship `unlimited` line contributes the sentinel
`999999`.

### Allocation

`DockercartWarehouse::allocate($lines)`:

- candidates = active warehouses whose `available ≥ qty` (dropship rows
  participate only when `config_warehouse_dropship_checkout`), ordered
  `priority DESC, sort_order ASC, id ASC`.
- Default is **one warehouse per order**: the first candidate covering the
  whole cart wins.
- `config_warehouse_split_allowed=1` falls back to per-line allocation.
- A forced warehouse (pickup choice, or a seller move) is preferred.
- Returns `[line_key => warehouse_id]` + per-line estimated ship dates.

`available = stock − SUM(active holds for that warehouse)`, with dropship
rows returning `+INF`. Forced pickup (`pickup@W`) recomputes allocation onto
that warehouse.

### Schedule, holidays & estimates

- `isWorkingDay(warehouse, dt)`: a specific holiday beats a shared holiday,
  else the weekday schedule row; no row → default open Mon–Sat.
- `estimateShipDate(warehouse, line, from)`: advance `prepare_days + lead_time`
  **working days**, skipping closed days and holidays.
- `nextPickupSlot(warehouse, from)`: nearest open day + window for self-pickup.

### Checkout & orders

- Reservation holds are scoped per warehouse (`dockercart_stock_reservation`
  `reserve()` threads `warehouse_id` through each line); the availability
  check locks the stock row `FOR UPDATE`, so two concurrent checkouts of the
  last unit serialize instead of both holding it.
- **Per-method hold window.** A payment method can carry its own window in the
  checkout quote: `reserve_minutes` (absent/`null` = the store-wide
  `config_stock_reserve_minutes`, `0` = do not hold stock for this method,
  `N` = hold for N minutes). `DockercartStockReservation::resolveTtlMinutes()`
  is the only reader — the one-page checkout, the storefront API (which
  hydrates the checkout row's method before re-holding) and the checkout model
  all pass it the session `payment_method`, so a grouped gateway
  (Card / Apple Pay / installments) gets per-method holds from its own catalog
  model. The old `getMethodTtlMinutes()` (a universal-only DB lookup) is gone;
  a module that declares nothing keeps the global window.
- Order creation (`catalog/model/checkout/order.php addOrder()` / `editOrder()`)
  snapshots `warehouse_id`/`name`/`estimate_date` into `oc_order_product`.
- Stock is **subtracted / restocked via `adjustStock()`** on the order line's
  warehouse (processing/complete → subtract, reversal → restock; returns use
  the original `oc_order_product.warehouse_id`). This is the **single write
  path** — the legacy direct `oc_product`/`oc_product_variant` cache updates
  were removed, so the caches always equal the warehouse sums and can never
  drift (the daily audit only confirms the invariant). Non-tracked lines
  (`subtract = 0`, e.g. preorders) are skipped via
  `DockercartWarehouse::tracksStock()`.
- Admin can move a line to another warehouse in order detail → `moveStock()`
  + a movement journal entry (reference = order number) + updated snapshot.
- Enabling `config_warehouse_enabled` backfills `oc_order_product.warehouse_id
  = 0` rows onto the default warehouse so restocks/returns of pre-enable
  orders land on an explicit warehouse.

### Catalog-side quantity edits

Every catalog editor routes its quantity through the warehouse layer
**regardless of `config_warehouse_enabled`** (the flag only controls
allocation/UI, not the write path):

- product form / list inline-edit (`ModelCatalogProduct`) and variant qty
  (`ProductConfigurable::updateVariantQuantity` / `addVariant` /
  `updateVariant`) call
  `DockercartWarehouse::setTotalQuantity($product_id, $new_total, $variant_id)`
  — with warehouses backed by a single "default" row this behaves like the
  legacy field; with multiple warehouses the difference vs the current
  `oc_warehouse_stock` sum is applied as an `adjustment` movement
  (`reference` `product-form` / `product-inline` / `variant-form`) on the
  **default warehouse first**; when a negative delta saturates that row at 0
  the remainder is spread over the other warehouses, so the requested total
  is always reached (returned by the method) — never silently dropped.
  Caches recompute afterwards.
- deleting a variant purges its stock rows + holds always (no ghost
  quantities, also when warehouses are off), and its promo rows
  (`dockercart_product_variant_customer_group_price` / `_special` / `_discount`) —
  the last three also carry `fk_*_variant` CASCADE
  (`migrations/20261207_variant_promo_fk.sql`), because `fk_pv_product` drops the
  variants with the product row and the PHP cleanup can no longer enumerate their
  ids: `deleteProduct()` therefore calls `deleteAllVariants()` **before** deleting
  the product row;
- deleting a **product** purges them too (`deleteProduct()`), including the
  `variant_id = 0` head row that `deleteAllVariants()` never touches — a
  leftover row is not harmless: the matrix lists it with a blank name, editing
  that cell journals a movement and publishes `stock.changed` for a product
  nobody can fetch, and the warehouse card counts it. FK `fk_ws_product` /
  `fk_sr_product` (`migrations/20261207_warehouse_stock_product_fk.sql`) is the
  second-level guard for direct SQL deletes (no FK on `variant_id`: `0` is the
  head-row sentinel, so it would reject every simple product). The movement
  journal is **not** cascaded — it is history, like `oc_order_product`. Late
  movements into a vanished position are refused (`DockercartWarehouse::exists()`)
  instead of re-creating a row: an order line reassigned to another warehouse
  answers `text_warehouse_move_failed`, an in-flight transfer with such a line
  cannot be completed until it is removed. A product restored from the recycle bin
  comes back **under its original `product_id`** together with its warehouse rows
  (§33), so the quantity cache is re-derived from them and no backfill is needed;
- the product form shows a hint under Qty linking to the stock card modal.

Multi-warehouse distribution stays a Warehouses-section task: catalog edits
only ever move the default-warehouse line.

### Absolute per-warehouse writes

A position is written absolutely — "warehouse W must hold N of
product/variant V" — through `DockercartWarehouse::setWarehouseQuantity()`
(the counterpart of the delta-based `adjustStock()`). It clamps the quantity
at 0, computes `delta = N − stored`, writes `unlimited`/`lead_time` **only
when the option key is present and not null** (an import feed without that
column must not clear a manual dropship flag), journals one `adjustment`
movement for a real quantity change (so `stock.changed` and the audit keep
their single write path) and recomputes the denormalised caches. A missing
row is created only for `N > 0` or `unlimited = true`; writing the same
value and flags twice is a no-op (`changed = false`, no movement). The head
row (`variant_id = 0`) of a configurable product is refused with
`reason = 'configurable_head'` — no exception, the caller decides whether it
is an error or a line to skip.

```php
$result = $warehouse->setWarehouseQuantity($warehouse_id, $product_id, $variant_id, 12, [
    'reference' => 'excel-import:41',   // lands in oc_warehouse_stock_movement
    'user_id'   => $user_id,
    // omit `unlimited`/`lead_time` (or pass null) to keep the stored values
]);

// repeat with the same arguments: ['changed' => false, 'delta' => 0.0] — nothing written
```

The method opens its own transaction. **Inside an existing transaction use
`setWarehouseQuantityWithoutTransaction()`** — it neither opens a transaction
nor recomputes totals (a batch caller recomputes once per product afterwards);
a nested `START TRANSACTION` would implicitly commit the outer one. The admin
stock matrix and its CSV import use exactly these two variants (`reference`
`admin-cell` / `admin-csv`).

### Availability display

- Admin stock matrix (Warehouses → Stock) shows **Qty / Reserved / Available**
  per cell; the product card modal and the product form Qty area show the
  same three numbers (`available = quantity − active holds`, unlimited rows
  render ∞).
- The product card modal: opened from a matrix row it labels the cell as
  `On warehouse "<name>"`; opened without a warehouse context it renders a
  **per-warehouse breakdown** (simple products) or a **per-variant**
  breakdown (configurable products — their head row has no stock of its own,
  so a plain "total" would be a misleading zero).
- For simple products the modal offers **Set total stock**: routed through
  `setTotalQuantity()` (rebalance semantics) so the field in the product form
  stays in sync. The product form Qty field is **read-only for configurable
  products** (stock is managed per variant in the inventory block / variant
  matrix) and editable for simple ones.
- **Manual legacy backfill**: the stock screen's *Recalculate totals*
  materialises cache-only leftovers (simple products and active variants
  with `subtract=1` + `quantity>0` that have no `oc_warehouse_stock` rows
  yet) onto the default warehouse, journaled as `recalculate-backfill`
  movements. It runs only when a human clicks the button — read paths never
  write.
- Storefront product page subtracts other buyers' active checkout holds from
  the displayed "In stock" figure (listings keep the plain cache badge —
  holds expire within the reserve window anyway).

### Self-pickup

The `dockercart_warehouse_pickup` shipping extension offers one quote per
warehouse with `allow_pickup=1` that covers the cart. Choosing it forces the
allocation to that warehouse. Quoted title includes address/phone and the
nearest pickup slot.

### Admin section

Top-level **Warehouses** menu (ACL `warehouse/*`): warehouse CRUD (incl.
schedule + holidays + pickup + dropship), stock matrix with AJAX cell editing,
movement journal + per-position running balance, transfers, and dropship
supplier orders (deadlines + CSV export). Supplier Orders rows carry an inline
per-unit **purchase price** (`oc_order_product.supplier_cost`, store default
currency; empty = not set) saved via `updateLine()` `action=set_cost`.

The **Analytics** page has a *Dropshipping Supplier Profit* report
(`extension/report/supplier_profit`): revenue = Σ `order_product.total`,
purchase = Σ `supplier_cost × quantity` over lines with a known price; lines
without a price are excluded from purchase/profit and shown in a separate
"No Price" column. Filters: order-date range + supplier status.

### Configuration

`config_warehouse_enabled`, `_split_allowed`, `_stock_display`, `_show_pickup`,
`_estimate_enabled`, `_dropship_checkout` (seeded in the migration, editable in
Settings → Options → Warehouses). A daily scheduler task `warehouse_audit`
(`bin/dockercart_warehouse_audit.php`) recomputes the caches and self-heals
drift; the stock screen offers a manual "Recalculate totals" run.

---

## 17. Admin REST API

A bearer-token API for the admin panel: catalog (products, categories,
manufacturers), orders, customers, returns, warehouses/stock, blog and reference
data. It is an **admin** API — every request runs as an admin principal built
from an API key, so permissions, order-flow rules, warehouse movements and
everything else behave exactly like an operator in the panel.

### Public surface

```
GET    /api/v1/products?search=iphone&limit=20
POST   /api/v1/products                  { "model": "...", "descriptions": { "en-gb": { "name": "..." } } }
GET    /api/v1/orders/123                (lines, totals, history, payments)
POST   /api/v1/orders/123/history        { "order_status_id": 132, "comment": "Confirmed", "notify": true }
PATCH  /api/v1/products/42/stock         { "quantity": 25 }
GET    /api/v1/customers?email=…         (profile, addresses, order/reward aggregates)
GET    /api/v1/returns?status_id=1       (return requests)
POST   /api/v1/returns                   { "order_id": 123, "products": [{ "order_product_id": 456, "quantity": 1 }], "return_reason_id": 1 }
GET    /api/v1/warehouses                (all warehouses, disabled ones flagged)
GET    /api/v1/warehouses/1/stock        (quantity, reserved, available per product/variant)
POST   /api/v1/stock/adjustments         { "adjustments": [{ "warehouse_id": 1, "product_id": 42, "delta": -3 }] }
GET    /api/v1/meta/languages            (codes for `descriptions`)
GET    /api/v1/meta/return-statuses      (ids for returns, with `-reasons` and `-actions`)
```

Customers, returns and warehouses reuse the panel's own permission routes
(`customer/customer`, `sale/return`, `warehouse/warehouse`, `warehouse/stock`), so
the standard roles (sales manager, storekeeper, accountant, …) already grant the
matching read/write access without a second permission model. Customer
credentials (`password`, `salt`, `token`, `code`, `ip`, `cart`, `wishlist`,
`remember_token`) are never part of a representation.

Returns are created **from an order**: the client sends the order line ids and
quantities, and the contact details, product name/model, price and variant are
snapshotted from `oc_order_product` (the same auto-fill the panel form does). A
return does not move stock or money when it is created — that happens on
completion (`POST /v1/returns/{id}/history` reaching the Complete status), which
restocks the lines through the warehouse layer, refunds `amount` once and moves a
`full` return's order to Refunded. `restock` cannot be disabled from the API.

Stock is only ever written through the warehouse layer: `PATCH
/v1/products/{id}/stock` sets an absolute total, while `POST /v1/stock/adjustments`
applies **signed deltas as one atomic batch** (1–100 lines, movement type
`adjustment`, `reference`/`comment` land in `oc_warehouse_stock_movement`). If a
delta would take a warehouse row below zero the whole batch is rolled back and
answered `409 insufficient_stock` with the offending lines in `fields` — an
external system can never believe stock moved when it did not. `GET
/v1/warehouses/{id}/stock` exposes `quantity` (physical), `reserved` (active
reservations) and `available` (`null` for unlimited dropship rows).

Full reference: **System → API → Documentation** in the panel (a standalone
Swagger UI page, served from `upload/api/openapi.json`; the panel session is
required, so the API surface is not advertised publicly). `GET /v1/meta/sections` returns every
endpoint together with the permission it requires.

Conventions:

- success `{"data": …}` (collections add `"meta": {"page","limit","total","pages"}`)
- failures are **RFC 9457 problem documents** (`Content-Type: application/problem+json`):
  `{type, title, status, detail, instance, code, request_id, fields?}` — `type` is a
  stable URN (`urn:dockercart:api:error:validation_failed`), `code` repeats its last
  segment, `fields` maps 422 problems per field, `request_id` matches the journal.
  Statuses: `401` invalid/expired/revoked key, `403` permission, `404` unknown
  resource, `405` wrong method, `409` idempotency conflict, `412` stale `If-Match`,
  `422` validation, `428` missing `If-Match` (strict mode), `429` rate limit,
  `503` API disabled. A refused stock adjustment is `409 insufficient_stock` and a
  refused order transition `409 invalid_transition`.
- dates ISO-8601, money fixed point strings with 4 decimals
- multilingual fields are keyed by **language code** (`en-gb`, `ru-ua`, `uk-ua`),
  not by `language_id`
- `PUT` replaces the document (relations missing from the body are removed, like
  saving the panel form), `PATCH` merges into the current document
- order status changes always follow the configured order flow: `override` is
  rejected (`422`) and a refused transition answers `409 invalid_transition`
- free-text fields are escaped on write and decoded on read (the API bypasses
  `Request::clean()`): product `model`/`sku`/`upc`/`ean`/`jan`/`isbn`/`mpn` use
  `Serializer::encodeTextWithin()`, descriptions and comments the same, and the
  response is plain text again. `no_html` additionally rejects control
  characters; `image` (main and gallery) must be a relative media path (letters,
  digits, space, `_ - . /`, no scheme, no `..`); `tracking_number` accepts only
  `[A-Za-z0-9._|/-]`
- pagination: `?page=1&limit=20` (max 100) + per-resource filters;
  `?language=ru-ua` switches the language used for joined descriptions

### Concurrency control (ETag / If-Match)

Every single-resource GET returns a strong `ETag` (sha1 of the exact
representation). Clients that edit data should:

1. `GET /v1/products/42` → keep `ETag`;
2. send it back as `If-Match: "<etag>"` on `PUT`/`PATCH`/`DELETE`;
3. on `412 Precondition Failed` re-read the resource and re-apply the change.

`If-Match: *` only requires the resource to exist. `If-None-Match` on GET answers
`304 Not Modified` with the current ETag (cheap polling). A missing `If-Match` is
tolerated by default for one-way integrations; set
`config_api_require_if_match=1` (System → API → Keys → API settings) to reject such
writes with `428 Precondition Required`. nginx appends `-gzip` to the ETag of a
compressed response — the API strips that suffix (and `W/`) before comparing, so
echoing the header verbatim works.

### Retries (Idempotency-Key)

POST endpoints accept an optional `Idempotency-Key` header (8–128 printable ASCII
chars, unique per API key + endpoint):

```bash
curl -X POST https://shop.example/api/v1/products   -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json"   -H "Idempotency-Key: 7b1f0c42-import-2026-10-21-01"   -d '{"model":"SKU-1","descriptions":{"en-gb":{"name":"Imported"}}}'
```

The first request executes and its answer is stored for 24 h
(`oc_api_idempotency`); a retry with the same key **and the same body** replays
that answer verbatim (`201`, `Idempotent-Replay: true`) instead of creating a
second product. The same key with a different body answers
`409 idempotency_conflict`; a concurrent retry while the first is still running
gets `409 idempotency_in_progress` (5 minute lock).

Every answer is stored, including problem documents: a retry of a request that
failed with `422`/`404`/`409`/`412` replays the same error (with its
`application/problem+json` content type) instead of holding a lock that blocks
the client for five minutes. Only 5xx answers are not stored — that request's
row (and its lock) is deleted, so a retry really executes again.

### Free text, HTML and escaping

Both APIs must escape free text **themselves**: the panel theme runs with Twig
autoescape off and relies on escape-on-input (`Request::clean()` applies
`htmlspecialchars()` to every posted value), and the REST APIs bypass
`Request::clean()` because a JSON body would be mangled. The convention is the
same one the product/category payloads always used:

- on write — `Serializer::encodeText()` (or `encodeTextWithin()` /
  `encodeTextWithinBytes()` when the column has a budget: the value is validated
  on its **escaped** length, exactly like a panel form);
- on read — `Serializer::decodeText()`, so a client sees the plain text it sent
  and a `GET → PUT/PATCH` round trip never double-escapes.

Applies to every free-text field that the panel renders unescaped: order and
return comments (order timeline, return form/history), blog comment author/text,
blog author name/bio, webhook name, and every customer address (`oc_address`,
`oc_address` snapshots in `oc_api_checkout`, `oc_order` contact/address
columns). A new API field that ends up in a template belongs on this list —

```php
// write
['comment' => Serializer::encodeTextWithinBytes('comment', $value, 65535)]
// read
['comment' => Serializer::decodeText($row['comment'])]
```

`custom_field` values are the one remaining exception (they are stored as a
JSON blob and this theme never renders them); audit that before exposing them.

### Documentation & discovery

`GET /api/v1/openapi.json` — the only unauthenticated endpoint; returns the
OpenAPI 3.0 document (cacheable: `ETag` + `max-age=300`, `304` on
`If-None-Match`). Swagger UI in the panel (**System → API → Documentation**, the
`setting/api_docs` access permission) renders exactly that document, so an
integrator and the panel never drift apart.

The documentation is a **standalone page** (its own document, no panel chrome):
Swagger UI brings its own stylesheet and does not belong into the panel
layout. The page still requires the panel session, so the API surface stays
undiscovered from the outside — only the OpenAPI document itself is public.

### Checkout flow

The API places orders through the **same pipeline** as the one-page checkout, in
the same steps, so an order created by an app is indistinguishable from one
created in the browser.

#### The cart is the customer's cart

`Cart\Cart` keeps lines in `oc_cart` keyed by `(customer_id, session_id)` and its
constructor re-points every row of the customer onto the session id of the
current request. The store API therefore starts the session with a **stable
per-customer scope id** (`oc_customer.api_cart_scope`, generated on first use from
`random_bytes()`, `stp` + 28 hex = 31 chars so `Session::start()` accepts it):

- the API cart and the browser cart are two views of **one** cart — whichever
  side touches it last moves the rows onto its own id;
- the same id keys the `oc_session` row that holds the applied **coupon**,
  **gift voucher** and **reward points**, which is exactly where the storefront
  total extensions read them from;
- the id is a real session id, so it is random and never derived from the
  customer id; guest-cart cookies (`guest_cart`, and the legacy `cart_session`)
  are dropped before `Cart\Cart` is constructed and never sent back.

`startup/store_api` only does this for `/v1/cart*` and `/v1/checkout*` — the
read-only endpoints stay sessionless.

#### Steps

| Step | Call | What it does |
|---|---|---|
| 1 | `POST /v1/cart/items` | validates visibility, call-for-price, configurable variant, stock, minimum quantity/step and the option contract (same rules as `checkout/cart.php::add`), then writes the line |
| 2 | `POST /v1/checkout` | opens `oc_api_checkout`: addresses (inline or `{"address_id": N}`, `"save": true` stores it), contact fields defaulted from the customer record, `agree`, comment — and takes a **stock hold** |
| 3 | `GET /v1/checkout/{id}` / `PATCH` | returns the full state: cart, `totals`, `shipping_methods`, `payment_methods`, the selected codes and `missing[]` — the list of what still blocks the order: `cart`, `stock`, `agree`, `payment_address`, `shipping_address`, `shipping_method`, `payment_method` |
| 4 | `PATCH` with `shipping_code` / `payment_code` | re-resolves the chosen code against the quotes that are available **right now** (a stale code is `422`) and applies the method's stock-hold window |
| 5 | `POST /v1/checkout/{id}/confirm` | re-holds the cart, builds the order from the cart + session and calls `ModelCheckoutOrder::addOrder()` → `201` + the order representation + `Location: /store-api/v1/orders/{id}` |

`confirm` is the only way to create an order (there is no `POST /v1/orders`), it
accepts an `Idempotency-Key`, and the order write is protected by the same
`oc_order_claim` double-submit guard as the storefront. `missing` is answered as
`422 validation_failed` (per field); an empty cart or an unfulfillable line is
`409 cart_empty` / `409 insufficient_stock`.

After a successful confirm the cart is emptied, the checkout session and the
order claim are dropped, the coupon/voucher/reward state is cleared and the
stock holds stay **bound to the order** (they are released when the order is
cancelled or its stock is subtracted — the same lifecycle as the browser
checkout).

#### Reuse, not duplication

Everything runs the storefront implementation:

| Piece | Source |
|---|---|
| cart, pricing, BXGY, reservations | `Cart\Cart`, `ProductPricingCalculator`, `DockercartStockReservation` |
| totals pipeline | `upload/catalog/model/extension/total/*` |
| shipping quotes / payment methods | `upload/catalog/model/extension/{shipping,payment}/*` |
| order write, webhooks, claim, hold binding | `upload/catalog/model/checkout/order.php` |
| warehouse allocation, ship estimates | `DockercartWarehouse` |

The catalog models are loaded through `Dockercart\Api\CatalogModels`, which
requires the catalog file and registers it under the admin loader key. Only
routes whose class name is unique may be loaded that way — `ModelCatalogProduct`,
`ModelSettingExtension`, the localisation models and `ModelToolImage` exist in
both trees, so the API uses the admin model or raw SQL for those. Two small
consequences: `upload/admin/model/setting/extension.php` also carries
`getExtensions()` (the catalog models call it), and the admin
`language/<locale>/extension/total/*.php` files carry the storefront strings
(`text_sub_total`, `text_total`, …) that the totals models emit as titles.

Not applied: the one-page checkout's display overrides (custom method titles,
per-method field visibility). Prices, totals and availability are identical.

#### Address book & reference data

`/v1/addresses` is the customer's `oc_address` book (ownership enforced, ids
from another account are `404`); a checkout address can reference one by id.
`PUT`/`DELETE` honour `If-Match` like the admin API. `/v1/meta/countries` and
`/v1/meta/countries/{id}/zones` provide the dictionary an address form needs.

### Authentication & keys

Keys are managed in **System → API → Keys** (the sidebar nests them under
*System → API*):

- the plain token (`dcapi_…`) is displayed **once**, on create/rotate; only its
  SHA-256 hash is stored (`oc_api_key.token_hash`), so a database dump cannot be
  replayed;
- send it as `Authorization: Bearer <token>` (or `X-Api-Key: <token>`); tokens in
  the query string are rejected on purpose (they would leak into access logs);
- optional expiry date, IP allowlist (IPs/CIDR, v4 + v6) and per-minute rate
  limit; `0` rate limit falls back to the global value;
- revoke (`status = 0`) or rotate at any time — both take effect immediately.

**A key belongs either to an admin user or to nobody** (`oc_api_key.user_id`):

- `user_id > 0` — the key is owned by a person. It acts with the permissions of
  the **current** group of that user, so moving the user to another role
  immediately changes what the key may do. A disabled or deleted owner
  invalidates the key (`401 token_revoked`); deleting the user removes the key.
- `user_id = 0` — a shared key that uses the group stored in
  `oc_api_key.user_group_id`.

**Permissions always come from an admin user group**: GET endpoints require the
group's `access` permission on the route, write endpoints its `modify`
permission. So `oc_user_group.permission` stays the single source of truth and
the standard roles (`DockercartRoles`) can be reused as-is. Order endpoints also
honour the capabilities `sale/order/status` and `sale/order/shipment`.

The keys of a user are managed **in the user form itself** (Users → Users →
edit): the panel shows an *API keys* card with the keys of that user and
buttons to create, rotate, revoke, enable and delete them. The card appears
when the operator has the `setting/api_key` access permission (the actions need
`modify`), so a support operator can hand out a token without leaving the
user.

The panel pages of the API are **not** part of any standard role template
(`DockercartRoles`) — by default only the Administrator reaches them. Grant
`setting/api_key` explicitly (access + modify) if another role should manage
keys; that role then also gets the *API keys* card of the user form.

Global switches (**System → API → Keys → API settings**, saved with
`updateSetting('config', …)`): `config_api_status` (kill switch → `503`, the API
is **fail-closed**: requests are only served when the setting is `1`),
`config_api_rate_limit` (default per-key limit), `config_api_anon_rate_limit`
(per-IP budget for requests without a usable key, default 60 — it bounds the key
lookup and blocks unauthenticated flooding), `config_api_log_retention_days`
(journal retention) and `config_api_require_if_match` (mandatory `If-Match`,
strict optimistic locking).

### Request journal

Every **authenticated** request is journalled in `oc_api_log` (key snapshot,
method, path, status, duration, IP, request-id, error code) and shown in
**System → API → Request log**. A request that never resolves a key is not
journalled at all: the table is keyed by `api_key_id` (the panel's per-key
counters read it) and an unauthenticated client must not be able to insert one
row per request — nginx already logs those `401`s, and the per-IP budget
(`config_api_anon_rate_limit`) caps the attempts. An *invalid, expired or
revoked* key is journalled (the row is security evidence).
Rows are trimmed by age by the `api_log_cleanup` scheduler task
(`bin/dockercart_api_log_cleanup.php`, daily, which also expires
`oc_api_idempotency` rows). The journal is security evidence: it is *not* removed
when a key is deleted.

### Deliberately not exposed

- **Store settings** — no `PATCH /settings` and no settings write at all: a partial
  `editSetting('config', …)` wipes ~100 store options (see AGENTS.md), so the API
  stays out of that surface. Only read-only dictionaries are published
  (`/v1/meta/…`). The panel's API key page itself saves its three options with
  `updateSetting()`.
- **Stock columns** — nothing writes `oc_product.quantity` / `oc_product_variant.quantity`
  directly. `PATCH /v1/products/{id}/stock` goes through
  `DockercartWarehouse::setTotalQuantity()` and `POST /v1/stock/adjustments` through
  `DockercartWarehouse::adjustStockBatch()` (the warehouse layer owns the value and
  the cache), and product create/update routes `quantity` through the same layer via
  `ModelCatalogProduct`.
- **Variants** — read-only (`GET /v1/products/{id}/variants`) and built with
  `ProductConfigurable` (axes, `getVariants()`, aggregated price/stock), so it matches
  the storefront (enabled variants only). The `variant_hash` is derived from the
  option axes: axes, hash rebuilds and axis-option pricing (always `0`) stay panel
  operations. `editProduct()` already excludes axis options from its
  delete/insert pass, so an integration cannot corrupt them through `options`.
- **Order-flow `override`** — not accepted (see above); the capability scope for
  status changes remains `sale/order/status`.

### Implementation map

| Path | Role |
|---|---|
| `upload/api/index.php` | front controller (`start('api')`) |
| `upload/api/config.php` | generated by `docker/entrypoint.sh` (requires `admin/config.php`, defines `DIR_API`) |
| `upload/system/config/api.php` | app config: pre-actions without `startup/login` + `startup/permission` |
| `upload/admin/controller/startup/api.php` | path → route, bearer auth, JSON body, rate limit, JSON error/fatal handlers, journal |
| `upload/admin/controller/api/**` | resource controllers (they call the admin models) |
| `upload/system/library/dockercart/api/**` | `Routes` (endpoint + permission whitelist), `KeyRepository`, `Principal`, `Response` (envelopes, ETag, 304), `Idempotency`, `Error` (RFC 9457 codes), `Validator`, `Serializer`, payload mappers |
| `upload/system/library/dockercart/product_rules.php` | product field rules shared by the panel form and the API |
| `upload/api/openapi.json` | OpenAPI 3.0 document (served at `/api/v1/openapi.json` and to the docs page) |
| `upload/admin/view/javascript/swagger-ui/` | vendored Swagger UI bundle (no CDN) |

The `api` application reuses the **admin MVC tree** (`DIR_APPLICATION` =
`upload/admin/`), so `$this->load->model('catalog/product')` resolves to the
admin models — the same code the panel runs. Panel HTML controllers are *not*
called as API handlers; only the endpoints that already have a JSON contract
(`sale/order/addHistory`, `sale/order/quickEdit`) are reused through
`$this->load->controller()`.

### Web server routing

nginx rewrites `/api/<path>` to `/api/index.php?_route_=/<path>` (`location ^~
/api/`, `rewrite … break`). Apache also maps the path at the **virtual-host**
level, because the webroot `.htaccess` (generated from the SEO settings)
overrides `<Directory>` rewrites. `upload/api/config.php` and
`docker/apache.conf`/`docker/entrypoint.sh` changes need `make restart` (image
rebuild); nginx config is bind-mounted and only needs a reload.

### Extending

1. add the endpoint + required permission to `Dockercart\Api\Routes::TABLE`;
2. add the controller action in `upload/admin/controller/api/…` and do the work
   through the admin model;
3. document it in `upload/api/openapi.json` (the docs page and
   `/api/v1/openapi.json` pick it up automatically), including the `ETag`
   header on reads and `If-Match`/`Idempotency-Key` parameters on writes;
4. if the resource is a new admin section, add the route to the matching
   `DockercartRoles` template so standard roles can reach it.

`GET /v1/meta/sections` is generated from `Routes::TABLE`, and
`upload/api/openapi.json` must list exactly the same method/path pairs — a quick
check while reviewing an endpoint change:

```bash
php -r '$s=json_decode(file_get_contents("upload/api/openapi.json"),true); echo count($s["paths"]), " paths\n";'
```


---

## 18. Webhooks

Outbound event notifications next to the pull REST API: integrations receive
`order.created`, `order.status_changed` and `stock.changed` instead of polling
(`/v1/orders`, `/v1/warehouses/{id}/stock`).

### Outbox, not inline sending

The event is written to `oc_dockercart_webhook_delivery` **inside the business
transaction** (`Dockercart\Webhook\Dispatcher::emit()`), together with the data
change. Nothing is sent from the request: a `COMMIT` without a send can be
retried, a send without a `COMMIT` loses the event.

- the dispatcher never opens a transaction (MySQL would implicitly commit the
  caller's one), never does HTTP and never throws — a webhook problem can never
  roll back an order or a stock movement (errors go to `storage/logs/webhook.log`);
- the row stores the **exact JSON body** that is sent, so a retry (or a
  subscription edit) cannot change what the receiver gets;
- fan-out (subscriptions + filters) is evaluated at emit time;
- `INSERT IGNORE` on `(subscription_id, event_id)` keeps a re-emitted event from
  being delivered twice.

### Emit anchors (single choke points)

| Event | Emitted from |
|---|---|
| `order.created` | `catalog/model/checkout/order.php::addOrder()` before `COMMIT` (never the duplicate-claim path) |
| `order.status_changed` | `admin/model/sale/order.php::addOrderHistory()` and `catalog/model/checkout/order.php::addOrderHistory()`, before `COMMIT`; only for a real `from ≠ to` change with `to > 0` |
| `stock.changed` | `DockercartWarehouse::journalMovement()` — the only place that writes `oc_warehouse_stock_movement`, so every path (order/return/transfer/adjustment/API batch/audit backfill) emits |

`stock.changed` uses `movement_id` as `version` and the admin stock matrix
(`ModelWarehouseStock::setCell()`, `applyCellUpdates()`, backfills) now journals
through the same method instead of inserting movement rows itself.

### Delivery contract

```
POST <subscription url>
Content-Type: application/json; charset=utf-8
User-Agent: DockerCart-Webhook/1.0
X-DockerCart-Event: order.status_changed
X-DockerCart-Event-Id: evt_01J…
X-DockerCart-Delivery-Id: 42
X-DockerCart-Timestamp: 1792588800
X-DockerCart-Signature: sha256=<hmac>
X-DockerCart-Attempt: 1

{"id":"evt_01J…","type":"order.status_changed","occurred_at":"2026-10-21T10:15:00Z",
 "data":{"order_id":1234,"store_id":0,"from_status_id":132,"to_status_id":133,
         "override":false,"source":"admin","is_cancelled":false,"is_final":false,
         "is_terminal":false,"version":88123}}
```

- **Signature**: `sha256=` + `hash_hmac('sha256', $timestamp . '.' . $raw_body, $secret)`
  (verify against the raw body, not a re-serialized array). Retries get a fresh
  timestamp/signature, the same body and the same `event_id`. Reject stale
  timestamps (≤ 5 min is a sane window).
- **Idempotency**: `event_id` is in the body and the header. Duplicates are
  expected; deduplicate by it.
- **Ordering is not guaranteed.** `occurred_at` plus `data.version`
  (`oc_order_history.order_history_id` / `oc_warehouse_stock_movement.movement_id`)
  lets a receiver drop stale events.
- **Thin payload by default.** With `full_payload = 1` order events add
  `data.object` (order header, products + options, totals, payments). It is
  **PII-free** by design: no name/e-mail/phone/addresses and no free-text
  comments — fetch those through `GET /api/v1/orders/{id}`, which is permission
  checked and journalled.
- **Language.** The payload contains no UI strings: the only human-readable
  text in `data.object` (product names, option values, total titles, payment
  method) is the snapshot saved when the order was created, i.e. historical data
  in the **customer's** language — it is never re-translated (that would rewrite
  an invoice). `data.object.language_id`, `language_code` and `language_name`
  tell the receiver which language that snapshot is in; show it as-is or
  localize on your side. The event *catalogue* in the panel
  (System → API → Webhooks) is translated into the operator's language, while
  `GET /v1/webhooks/events` serves the canonical English descriptions (the API
  and its OpenAPI document are English by contract).
- Wildcard `order.cancelled` does not exist: it is `order.status_changed` with
  `is_terminal: true` (and `is_cancelled` from `config_cancelled_status`).

### Retries, failures, auto-disable

Worker: `bin/dockercart_webhook_deliver.php`, system scheduler task
`webhook_deliver` (`* * * * *`, hidden from the scheduler UI). Each run recovers
stale `sending` rows, claims a bounded batch with a conditional `UPDATE`
(`status → sending`, `attempts + 1`, `locked_until`), sends sequentially and
journals status/response/duration.

| Answer | Result |
|---|---|
| `2xx` | `delivered`, `consecutive_failures` reset |
| `408`, `425`, `429`, `5xx`, timeout, DNS/connect error | retried |
| other `4xx` | `failed` at once (retrying cannot help) |
| `410 Gone` | subscription disabled immediately (`disabled_reason = gone`) |

Retry delays are `1 m / 5 m / 30 m / 2 h / 12 h`; after
`config_webhook_max_attempts` attempts (default 6 = first + 5 retries) the row
becomes `failed`. `config_webhook_disable_after` consecutive `failed`
deliveries (default 4) disable the subscription (`repeated_failures`) and cancel
its pending rows — visible in the panel with the reason. Test events
(`webhook.test`) are delivered through the same path but never count towards
auto-disable.

### SSRF protection

Subscription URLs are untrusted input:

- syntax checked at save time — `http`/`https` only, ports 80/443, no
  `user:pass@`, hostname must be a plain hostname or an IP literal (decimal/hex
  IPv4 spellings are refused);
- **re-resolved at send time** (A + AAAA); every address must be public —
  loopback, private, link-local, CGNAT, ULA, documentation and NAT64 blocks are
  rejected (`last_error = ssrf_blocked`);
- the validated address is pinned with `CURLOPT_RESOLVE` (so DNS cannot be
  re-bound between check and request), redirects are not followed, proxy env
  vars are ignored, TLS verification stays on, connect timeout 3 s and the total
  timeout comes from `config_webhook_timeout` (default 10 s).

`WEBHOOK_ALLOW_PRIVATE=1` in the worker's (and, while creating a subscription,
the panel's) environment bypasses the address *and* port checks for local
development (`php -S 127.0.0.1:9999 receiver.php`). It is never read from the
database and only the worker sends.

### Subscriptions & secrets

`oc_dockercart_webhook_subscription` holds `url`, `events` (JSON, wildcards
allowed), `filters` (JSON), `full_payload`, `status`, the failure counters and
`created_by_api_key_id` / `created_by_user_id`.

Secrets are `whsec_` + 64 hex, encrypted with `config_encryption` (AES-256-GCM,
`system/library/encryption.php`) and returned **once** — on create and on rotate.
`GET` exposes only `secret_hint` (first 10 chars). A missing/rotated encryption
key makes deliveries fail with `secret_unavailable` rather than send unsigned.

Filters are matched against top-level `data` keys at emit time: scalar = exact,
array = any-of, scalar filter against an array value = membership (e.g.
`{"warehouse_ids": 2}` matches an order created on warehouse 2). Only keys from
the event catalogue are accepted, so a typo answers `422` instead of producing a
subscription that never fires.

### Panel & API

Panel: **System → API → Webhooks** (list, create/edit, enable/disable, rotate
secret, send test event, delete, global settings) and **System → API → Webhook
log** (journal with filters, payload, receiver response and "Retry" for failed
rows). Both are administrator-only until a group is granted
`setting/webhook` / `setting/webhook_log`.

API (`/api/v1`, documented in the OpenAPI document):

```
GET    /v1/webhooks                     POST /v1/webhooks
GET    /v1/webhooks/events
GET    /v1/webhooks/{id}                PUT/PATCH/DELETE /v1/webhooks/{id}
POST   /v1/webhooks/{id}/rotate         POST /v1/webhooks/{id}/test
GET    /v1/webhooks/{id}/deliveries
GET    /v1/webhook-deliveries/{id}      POST /v1/webhook-deliveries/{id}/retry
```

The requested `webhooks:read` / `webhooks:write` scope is the panel's own
permission model: reads need the group's `access` on `setting/webhook`, writes
its `modify`. `test` and `retry` answer `202` (queued) — delivery always happens
in the worker — and `409` when the subscription is disabled or the delivery is
not `failed`.

### Settings (`oc_setting`, code `config`)

| Key | Default | Meaning |
|---|---|---|
| `config_webhook_status` | `1` | kill switch; `0` keeps queueing but sends nothing |
| `config_webhook_timeout` | `10` | total HTTP timeout per attempt (s) |
| `config_webhook_max_attempts` | `6` | attempts per delivery (first + 5 retries) |
| `config_webhook_disable_after` | `4` | consecutive failed deliveries → auto-disable |
| `config_webhook_log_retention_days` | `30` | journal retention (`0` = keep forever) |

They are saved with `updateSetting('config', …)` (never `editSetting`, which
wipes the other store settings). Journal cleanup runs daily
(`bin/dockercart_webhook_cleanup.php`, task `webhook_cleanup`) and also removes
rows whose subscription no longer exists.

### Tests

The webhook system is covered by a dependency-free suite (`make test`, no DB/network):

| Case file | Guards |
|---|---|
| `tools/tests/cases/webhook_events.php` | catalogue contract, wildcards, filter matching/normalization |
| `webhook_dispatcher.php` | fan-out, filters, thin/full payloads, swallowed DB errors, **no** nested transaction/HTTP |
| `webhook_delivery.php` | backoff table, failure classification, limit clamping |
| `webhook_ssrf.php` | URL syntax and IPv4/IPv6 blocking matrix, dev override |
| `webhook_order_payload.php` | full payload shape, no PII, snapshot language metadata |
| `webhook_secret.php` / `webhook_signature.php` | AES-GCM storage, HMAC contract |
| `webhook_ulid.php` | id format, uniqueness, time ordering |
| `webhook_model.php` | panel/API validation matrix, ciphertext never leaves the model |
| `webhook_localization.php` | `en-gb`/`ru-ua`/`uk-ua` key parity, placeholders, no English fallbacks |
| `webhook_api_routes.php` | routes↔OpenAPI parity, permissions, `$ref` resolution |
| `webhook_migration.php` | idempotent SQL, settings/scheduler wiring, additive-only |
| `webhook_emit_anchors.php` | emit before `COMMIT`, real-change guards, single stock journal writer |

### Implementation map

| Path | Role |
|---|---|
| `upload/system/library/dockercart/webhook/events.php` | event catalogue, wildcard + filter matching |
| `…/dispatcher.php` | outbox writer (`emit()`), request-level subscription cache |
| `…/delivery.php` | row format, backoff table, retry reset, test enqueue |
| `…/signature.php` | HMAC over `timestamp.body` |
| `…/sender.php` | curl POST, IP pinning, response cap |
| `…/ssrf.php` | URL and DNS/IP validation |
| `…/secret.php` | secret generation + AES-GCM storage helpers |
| `…/ulid.php` | `evt_…` event ids |
| `…/order_payload.php` | PII-free full order object |
| `upload/admin/model/setting/webhook.php` | subscriptions + journal + validation (shared by panel and API) |
| `upload/bin/dockercart_webhook_deliver.php` | delivery worker |
| `upload/bin/dockercart_webhook_cleanup.php` | journal retention |
| `docker/mysql/migrations/20261025_webhooks.sql` | tables, settings, scheduler tasks |

### Extending (roadmap events)

The catalogue in `webhook/events.php` already lists the planned events
(payments, shipments, products, returns, customers, transfers, dropship,
reviews, price, config) with `implemented => false`. Adding one:

1. flip `implemented` to `true` (and adjust `data_fields`/`filter_fields`);
2. call `(new \Dockercart\Webhook\Dispatcher($this->registry))->emit('<type>', $data, $options)`
   **inside** the transaction, right after the data write and before `COMMIT`,
   with the version id captured from `getLastId()` at that moment;
3. wrap any insert+update pair that currently has no transaction so the event
   and the data commit together;
4. document it in `docs/guide.md` and in the OpenAPI `WebhookEvent` example list.

---

## 19. Product Files (public downloads)

Attach any number of files to a product — PDF instructions, manuals, datasheets,
certificates — and show them in a public "Files" block on the product page.
Unlike the built-in OpenCart `download` (which is purchase-gated and only appears
in the customer account), these files are free for every visitor.

### Data model

| Table | Purpose |
|---|---|
| `oc_product_file` | one row per attachment: `storage_key`, `original_name`, `file_size`, `mime_type`, `sort_order`, `status`, `downloads_count`, `date_last_downloaded`, `date_added` |
| `oc_product_file_description` | localized title per `language_id` |

The physical payload lives **outside the webroot** in
`DIR_STORAGE . Dockercart\Catalog\ProductFiles::STORAGE_DIR`
(`documents/product/`) under a random key
(`bin2hex(random_bytes(16)) . '.<ext>'`). It is never served by a direct URL —
`upload/catalog/controller/product/product_file.php` streams it with
`Content-Disposition: attachment` and `X-Content-Type-Options: nosniff`, and only
for an enabled file of an enabled product. A disabled file (or the file of a
disabled product) is not downloadable.

### Admin

The product form shows a **Files** field inside the **Media** panel
(`catalog/product_form.twig`):

* upload via AJAX (`catalog/product/fileUpload`) — the payload is written to
  storage immediately and the returned metadata is kept in hidden inputs; the DB
  row is written on save;
* remove via AJAX (`catalog/product/fileDelete`) — a persisted file is deleted by
  id (row + payload), a not-yet-saved upload only by storage key;
* title per language (`en-gb`/`ru-ua`/`uk-ua`), sort order and status.

Both AJAX actions reuse the `catalog/product` permission, so no new role route is
required. On save, `ModelCatalogProduct::addProduct()` / `editProduct()` delegate to
`ModelCatalogProductFile::saveFiles()`, which reconciles the submitted rows
(update kept, insert new, delete missing — payload included). Deleting a product
removes its files (the payload copy parked in the recycle bin keeps them
recoverable, see §33), and copying a product duplicates the payloads (a copy gets its
own storage key, so the two products never share a file).

Uploads use a **hard allowlist** (documents, raster images, archives and
drawings: PDF, DOC/DOCX, XLS/XLSX, PPT/PPTX, ODT/ODS/ODP, RTF, TXT, CSV,
JPG/PNG/GIF/WEBP/BMP/TIFF, ZIP/RAR/7Z, DWG/DXF, EPS/AI/PSD) — the global
`config_file_ext_allowed` / `config_file_mime_allowed` lists are intentionally
**not** used, so a permissive global setting cannot open a hole. On top of the
extension check the controller:

* detects the real content type with `finfo` (the client-sent mime is ignored)
  and rejects active content (`text/html`, `image/svg+xml`, JS, shell, executables, ...);
* rejects a `text/*` payload under a non-text extension (a renamed script);
* rejects any payload carrying a PHP tag or a shebang;
* keeps a dangerous-extension denylist as a second line of defence;
* respects `config_file_max_size`.

Product files are never served from the webroot and are always sent with
`Content-Disposition: attachment` + `X-Content-Type-Options: nosniff`, so even an
accepted document cannot execute in the browser.

### Storefront

`ModelCatalogProductFile::getFiles()` returns enabled files titled in the current
language (falling back to the original filename). The product controller exposes
them as `product_files` with a download `href`; `product.twig` renders a "Files"
tab entry and the list section. `product/product_file/download` increments
`downloads_count` and stamps `date_last_downloaded`.

### Tests

`tools/tests/cases/product_file_model.php` guards the storage-key format, the
save/reconcile contract, payload deletion (including path-traversal safety) and
the copy behaviour.

---

## 20. Admin Global Search & Manticore Indexing

The panel header search box (`common/admin_search` + `common/admin_search/suggest`)
queries Manticore, not SQL. Every searchable entity is a separate RT index declared
in `docker/manticore/manticore.conf` and populated by the search module.

| Type | Index | Multilingual | Admin route (permission gate) |
|---|---|---|---|
| `product` | `products` | yes (`id = product_id * 100 + language_id`) | `catalog/product` |
| `category` | `categories` | yes | `catalog/category` |
| `manufacturer` | `manufacturers` | no | `catalog/manufacturer` |
| `information` | `information` | yes | `catalog/information` |
| `blog` | `blog_posts` | yes (`id = post_id * 100 + language_id`) | `extension/module/dockercart_blog_post` |
| `order` | `orders` | no | `sale/order` |
| `customer` | `customers` | no | `customer/customer` |

`ModelCommonAdminSearch` owns the type → index → permission map (`$permissions`,
`getIndexName()`, `isMultilingualIndex()`); `ControllerCommonAdminSearch::getAvailableTypes()`
hides a type whose route the current user cannot `access`. Results carry a deep link
into the matching edit page (`buildEditLink()`), and `suggest()` feeds the header
autocomplete (icons in `common/header.twig` → `getLucideIcon()`).

### Keeping an index in sync

* **On write:** `oc_event` rows route model `after` triggers to
  `ControllerExtensionModuleDockercartSearch::event*()` handlers, which re-index the
  affected document(s) for every language. Blog posts use
  `admin/model/extension/module/dockercart_blog_post/{addPost,editPost,deletePost,copyPost}/after`
  (migration `20261028_blog_search_index.sql`).
* **Full rebuild:** `php /var/www/html/bin/dockercart_search_reindex.php`
  (`ModelExtensionModuleDockercartSearch::reindexAll()` truncates and repopulates every
  index). It runs at first boot and as the daily `manticore_search_reindex` scheduler
  task, and is also exposed as the module's **Reindex** button.

### Search terms and `Request::clean()`

OpenCart's `Request::clean()` runs `htmlspecialchars($value, ENT_COMPAT)` over every
`$_GET`/`$_POST` value, so a controller never sees what the visitor typed:
`Dell XPS 13 — 8 ГБ / 13"` arrives as `… 13&quot;`. Searching the escaped text matches
nothing — Manticore splits the token `13&quot;` into `13 & quot & ;` (`&` is the AND
operator) and, because adjacent terms are ANDed, the whole query silently returns zero.
The SEO canonical redirect (`startup/seo_url`) had the mirror problem: it re-encoded the
escaped value, so every redirect added an entity layer (`13"` → `13&quot;` →
`13&amp;quot;`) and the destination page could never recover the inch mark.

`Dockercart\Request\Query` (`system/library/dockercart/request/query.php`) is the single
boundary: `decode()` for a term read from `$this->request->get[...]` (the storefront
Manticore override, the autocomplete endpoint, admin `searchEntity()`), `build()` for the
query string of a redirect. Note that `product/search.php`'s local `html_entity_decode()`
only covered the SQL path — the Manticore override reads the raw request value, which is
exactly how the two disagreed. Do not hand-roll `urlencode($this->request->get[...])` in
a redirect; `tools/tests/cases/search_query_encoding.php` pins the helper, the call sites
and the generated MATCH expression.

### Storefront: a searched variant label opens that variant

The indexer writes `products.variant_labels` (`"<name> — <values joined by ' / '>"` plus the
bare and the compact forms, per language), so a query like
`Adidas Ultraboost Light — Серебро / S` finds the product through a *variant* term. The
result card then deep-links to that variant (`…/variant-706`) instead of the default one:
`ModelExtensionModuleDockercartSearch::resolveVariantByQuery()` scores the query tokens
against each variant's option-value names and returns the best one as
`matched_variant_id` (used by the search page and the header autocomplete).

The matching rules are in `Dockercart\Search\VariantLabel` and they are not obvious:

* **a single character is a size, matched as a whole label word** — substring matching
  makes `S` hit `Silver` and `L` hit `Light`, every colour/size variant scores the same and
  the tie goes to whichever row sorts first (that is how `… — Серебро / S` used to open the
  **L** variant);
* longer tokens stay infix/separator-insensitive (`128gb` → `128 GB`), because customers
  drop spaces the index keeps;
* a query token that is a **whole word of the product title** is satisfied for every
  variant but never scores, so a bare product-name query cannot deep-link to a random
  variant;
* when tokens still tie (`12` is in both `12 GB` and `12 months`), the variant whose
  label spells the query's value tokens in order wins (`matchesSequence()`).

`tools/tests/cases/search_variant_label.php` pins the rules; a full sweep (every demo
product × variant × language) resolves 771/771 labels after the fix (667/771 before it).

### Attributes declared but never written

A column may exist in `manticore.conf` without the indexer ever sending it — Manticore fills
it with the type default (`0`) on every `REPLACE`. That is not a cache of product data and
must not become one: **a search attribute has to answer a query the search path actually
runs** (a filter, a sort or a display field read from the result row).

The `products` table carries one such column today: **`special` is declared but never
written**. Special prices live per customer group (`oc_product_special.customer_group_id`)
and per variant, so a single float can only describe one group — the indexer used to write
the cheapest match of *any* group, which is wrong for everyone else. It was also dead: the
search path sends `store_ids`/`language_id`/`status`/`category_id`/`manufacturer_id` and
`date_available` filters, sorts by `price`/`sort_title`/`sort_model`/`rating`/`date_added`
(OpenCart's `sort`/`order` keys are mapped in `applySort()`) and the result rows are used
for `id` — cards are built from `ModelCatalogProduct`, which resolves price/special per
group. Do **not** re-add it (and do not add a `sort=special` option without a per-group
index): drop the column together with the next Manticore restart.

`tools/tests/cases/search_index_fields.php` pins this: every `$doc` key of `index*()` must be
declared in the matching table, and `products` may declare exactly one column it never
writes (`special`).

### Adding a searchable entity

1. Declare the RT table in `docker/manticore/manticore.conf` (fields + attrs +
   morphology/`min_infix_len`). The runtime `CREATE TABLE` fallback cannot set table
   options on this Manticore build, so the config is the source of truth — a
   **manticore restart** is required to create/alter the table.
2. Add `index*` / `delete*` / `reindex*` methods to
   `ModelExtensionModuleDockercartSearch`, wire them into `reindexAll()` /
   `applySchemaUpdates()` and the CLI output.
3. Register the `after` event(s) in a migration and implement the handler in the
   search controller.
4. Add the type to `ModelCommonAdminSearch` (permissions, index name, multilingual
   flag, label, name/subtitle extraction, edit link) and to
   `ControllerCommonAdminSearch::getAvailableTypes()`.
5. Add `text_<type>` to `common/admin_search.php` in all three locales, the type pill
   in `common/admin_search.twig`, and the autocomplete icon in `common/header.twig`.

---

## 21. Customer (Storefront) REST API

The customer-facing counterpart of the admin API: a registered buyer can browse
the **catalogue** (products, variants, categories), read their **own orders** and
**returns**, create **return requests**, and place an **order with the same steps
as the DockerCart one-page checkout** (cart → addresses → shipping quote →
payment method → confirm), using a bearer token created either by the customer in
the account area or by an operator in the panel. It is a **separate application**
(`store_api`) served at `/store-api/v1/...`, so an admin key can never reach it
and a customer key can never reach `/api/v1/...`.

### Access model

Access is granted in two layers and a key can only narrow the result:

1. **Customer group** (`oc_customer_group.api_status` / `api_scopes`) — the
   default for every customer of the group.
2. **Customer override** (`oc_customer.api_status` / `api_scopes`) — tri-state:
   `-1` inherit the group, `0` force off, `1` force on. When forced on, the
   customer's own scope list **replaces** the group's (`NULL` = inherit the
   group scopes).
3. **Key narrowing** (`oc_api_key.scopes`) — the effective scopes of a request
   are `key.scopes ∩ customer effective scopes`, so a key never keeps a grant
   that was revoked later.

`Dockercart\Api\CustomerAccess::resolve()` implements this and
`Dockercart\Api\CustomerScopes` is the catalogue:

| Scope | Grants |
|---|---|
| `products:read` | list / inspect catalogue products, configurable variants and categories |
| `orders:read` | list / inspect own orders + history |
| `returns:read` | list / inspect own returns, return reasons/actions meta |
| `returns:write` | create a return for an own order |
| `checkout:write` | read/change the own cart, keep the address book, quote shipping and payment, place an order |

The customer API has its own kill switch `config_api_customer_status` and a
per-account key cap `config_api_customer_max_keys` (default **100**), both saved
under **System → API → Keys → API settings**. The admin API keeps its own
`config_api_status`.

### Public surface

```
GET    /store-api/v1/products                    products:read
GET    /store-api/v1/products/{product_id}       products:read
GET    /store-api/v1/products/{product_id}/variants products:read
GET    /store-api/v1/categories                  products:read
GET    /store-api/v1/categories/tree             products:read
GET    /store-api/v1/categories/{category_id}    products:read
GET    /store-api/v1/orders                       orders:read
GET    /store-api/v1/orders/{order_id}            orders:read
GET    /store-api/v1/orders/{order_id}/history    orders:read
GET    /store-api/v1/returns                      returns:read
GET    /store-api/v1/returns/{return_id}          returns:read
POST   /store-api/v1/returns                      returns:write
GET    /store-api/v1/meta/return-reasons          returns:read
GET    /store-api/v1/meta/return-actions          returns:read
GET    /store-api/v1/meta/countries               checkout:write
GET    /store-api/v1/meta/countries/{id}/zones    checkout:write
GET    /store-api/v1/openapi.json                 public

# cart (shared with the website)
GET    /store-api/v1/cart                         checkout:write
DELETE /store-api/v1/cart                         checkout:write
POST   /store-api/v1/cart/items                   checkout:write
PATCH  /store-api/v1/cart/items/{cart_id}         checkout:write
DELETE /store-api/v1/cart/items/{cart_id}         checkout:write
POST   /store-api/v1/cart/coupon                  checkout:write
DELETE /store-api/v1/cart/coupon                  checkout:write
POST   /store-api/v1/cart/voucher                 checkout:write
DELETE /store-api/v1/cart/voucher                 checkout:write
POST   /store-api/v1/cart/reward                  checkout:write
DELETE /store-api/v1/cart/reward                  checkout:write
GET    /store-api/v1/cart/shipping-methods        checkout:write
GET    /store-api/v1/cart/payment-methods         checkout:write

# address book
GET    /store-api/v1/addresses                    checkout:write
POST   /store-api/v1/addresses                    checkout:write
GET    /store-api/v1/addresses/{address_id}       checkout:write
PUT    /store-api/v1/addresses/{address_id}       checkout:write
DELETE /store-api/v1/addresses/{address_id}       checkout:write

# checkout session & order placement
GET    /store-api/v1/checkout                     checkout:write
POST   /store-api/v1/checkout                     checkout:write
GET    /store-api/v1/checkout/{checkout_id}       checkout:write
PATCH  /store-api/v1/checkout/{checkout_id}       checkout:write
DELETE /store-api/v1/checkout/{checkout_id}       checkout:write
GET    /store-api/v1/checkout/{checkout_id}/shipping-methods  checkout:write
GET    /store-api/v1/checkout/{checkout_id}/payment-methods   checkout:write
POST   /store-api/v1/checkout/{checkout_id}/confirm           checkout:write
POST   /store-api/v1/checkout/{checkout_id}/payment           checkout:write
```

The catalogue endpoints are **storefront-scoped**: only products/categories that are
enabled, available (`date_available`) and assigned to the request store are visible.
Amounts are the **effective price for the authenticated buyer's customer group**
(special, quantity discount, per-group product/variant/option price, group %
discount/markup) computed by `ProductPricingCalculator`, then normalised to the
store base currency (`Cart\Currency::convertProductPrice()`) and taxed like the
storefront (`Cart\Tax::calculate()` + `config_tax`); every payload carries
`currency_code`. `GET /v1/products/{id}` returns the full product page
(descriptions, media, options, attributes, discounts, configurable variants,
related/upsell/accessory) and `GET /v1/products/{id}/variants` the variant matrix.
`call_for_price` marks a «цена по запросу» product: it is the storefront's own rule
(`PricePresenter::callForPrice()` — the per-product flag, or the theme switch
treating a zero price as "ask us"), and a client must render a price request
instead of the amounts — `POST /v1/cart/items` refuses such a product exactly like
the storefront cart does. (`price_hidden` is not exposed: the catalogue endpoints
require a customer token, so `config_customer_price` never hides a price here.)
The reused pricing models need the buyer's group and the request store, so
`startup/store_api` sets `config_customer_group_id` from the principal and resolves
`config_store_id` from the **host only** (re-applying the store-scoped settings).
The store context decides currency, tax display, the enabled payment/shipping
modules and catalogue visibility, so it is never taken from the query string
(`?store_id` is ignored); an unknown host belongs to the main store (`0`).

Envelopes, RFC 9457 problem documents, `ETag`/`If-Match`, pagination and
`Idempotency-Key` behave exactly like the admin API (same library). Every query
is scoped to the authenticated customer: the list endpoints filter by
`filter_customer_id`, single-resource reads return `404` for another customer's
id (never `403`, so ids are not disclosed), and `POST /v1/returns` snapshots the
lines from the customer's own order and forces the store's default return
status — the client cannot set the customer, price, amount or status.

### Payment execution

`POST /v1/checkout/{id}/confirm` only writes the order. The payment itself is
started by `POST /v1/checkout/{id}/payment`, which runs the chosen payment
extension's own execution step; the endpoint is gateway-agnostic and needs no
registration when a new payment (or shipping) module is installed.

**The answer.** `kind` says what the client has to do:

| `kind` | Meaning | Field |
|---|---|---|
| `external` | Pay on the gateway (Stripe, PayPal, LiqPay, Portmone, …) | open `redirect_url` in a browser/WebView |
| `internal` | The module only redirects to a page of this store, i.e. nothing to pay online (the built-in `dockercart_universal` sends the buyer to `checkout/success`) | `redirect_url` is a shop URL |
| `html` | The module rendered markup (inline form, bank details) | render `html` |
| `none` | The module produced nothing to do | show `instructions` (title + terms of the method) |

`instructions` is always filled (method title + terms), and `gateway` carries any
extra scalar fields a bespoke module returned next to `redirect`.

**How it runs.** The store API boots the **admin** MVC tree, where
`$this->load->controller()` and the framework `Action` only resolve
`upload/admin/controller/…`, while a gateway lives in
`upload/catalog/controller/extension/payment/<code>.php`.
`Dockercart\Api\CatalogControllers` bridges one such action: it swaps the
registry's `load` (`CatalogLoader` → catalog models, language packs, theme
views), `url` (storefront `Url`), `response` (`PaymentResponse`, which captures
`setOutput`/`addHeader` and turns `redirect()` into an exception instead of
`header()+exit()`), `template_directory` (storefront theme) and the session data
(`order_id`, `payment_method`, `shipping_method`, both addresses — snapshot and
restored), and puts the request body into `$request->post` so a module that
expects POSTed payment fields finds them. It calls `confirm()`, falling back to
`index()` when the module has no execution step, and only bridges
`extension/payment/*` and `extension/shipping/*` — a storefront checkout
controller would be a second, unreviewed order path.

**Guards.**

- only a `completed` checkout of the authenticated customer, and only its own
  order (`StoreOrder::require()` scopes by customer; `404` otherwise);
- the method must still be installed and enabled in this store
  (`payment_<code>_status`), otherwise `409 payment_unavailable`;
- the answer is stored in `oc_api_checkout.payment_init` and replayed verbatim,
  so a retried request can never open a second gateway session (the request
  journal + `Idempotency-Key` cover the transport side);
- `refresh=1` re-runs the module (an expired gateway session) **only** while the
  order status is exactly what the previous init left behind; once a gateway or
  an operator moved the order on, it answers `409 payment_already_started`
  instead of charging twice. A first init is refused the same way when the order
  is no longer in the status `confirm` left it in.

**Limits.** A module that ends the request itself (`exit()`, or
`header('Location: …')` + `exit` without `$this->response`) cannot be captured and
is not supported; neither is one that loads a catalog model whose class name also
exists in the admin tree (`catalog/product`, `localisation/*`, …) —
`CatalogModels` refuses those up front rather than risking a class redefinition.
The checkout module's display overrides (custom titles/descriptions from the
one-page checkout settings) are not applied either: the API returns what the
extension itself returns.

### Authentication & keys

- Token: `Authorization: Bearer <token>` (or `X-Api-Key`); `dcapi_…`, only the
  SHA-256 hash is stored. Tokens in the query string are rejected.
- A key belongs to exactly one customer (`oc_api_key.customer_id > 0`). Admin
  keys (`customer_id = 0`) are rejected by `startup/store_api`; customer keys are
  rejected by `startup/api`.
- Optional expiry, IP allowlist (IP/CIDR) and per-minute rate limit (reuse
  `config_api_rate_limit`).
- **Self-service:** **Account → API** (`account/api`) lists the customer's keys
  and lets them create (with an optional scope subset), rotate, revoke/enable and
  delete them, up to the cap. The plain token is shown once.
- **Admin:** the **customer edit form** shows an *API access* card (inherit /
  on / off + scope override) and an *API keys* card (same operations). The card
  and its actions are gated by the `setting/api_key` permission (access to view,
  modify to act). Customer keys are **excluded** from the central
  **System → API → Keys** list, which stays admin-only. The customer group form
  carries the group-level *API access* card.

### Documentation

- `GET /store-api/v1/openapi.json` — the only unauthenticated endpoint (cacheable
  `ETag` + `max-age=300`); answers `503` while the customer API is disabled.
- **Account → API → Documentation** (`account/api_docs`) renders the same
  `upload/api/openapi-store.json` through Swagger UI in a standalone page, gated
  by the session and the customer's effective access. The Swagger bundle is
  served from the existing `admin/view/javascript/swagger-ui/` copy.

### Implementation map

| Path | Role |
|---|---|
| `upload/store-api/index.php` | front controller (`start('store_api')`) |
| `upload/store-api/config.php` | generated by `docker/entrypoint.sh` (requires `admin/config.php`, defines `DIR_STORE_API`) |
| `upload/system/config/store_api.php` | app config: pre-actions `startup/startup`, `startup/error`, `startup/event`, `startup/store_api` |
| `upload/admin/controller/startup/store_api.php` | path → route, customer auth, effective scopes, rate limit, JSON error/fatal handlers, journal |
| `upload/admin/controller/store_api/**` | resource controllers (they call the admin models, scoped to the customer) |
| `upload/system/library/dockercart/api/store_routes.php` | endpoint → scope whitelist |
| `upload/system/library/dockercart/api/store_catalog.php` | storefront product/category reads + effective pricing for the customer API |
| `upload/system/library/dockercart/api/cart_scope.php` | per-customer cart session id (`oc_customer.api_cart_scope`) |
| `upload/system/library/dockercart/api/catalog_models.php` | loads the storefront extension/order models inside the admin MVC tree |
| `upload/system/library/dockercart/api/store_cart.php` | cart operations, line validation and the cart representation |
| `upload/system/library/dockercart/api/store_totals.php` | the storefront totals pipeline for the API cart |
| `upload/system/library/dockercart/api/store_methods.php` | shipping quotes + payment methods |
| `upload/system/library/dockercart/api/store_address.php` | address book (CRUD, validation, checkout selectors) |
| `upload/system/library/dockercart/api/store_checkout.php` | checkout session, state machine, stock holds, order write |
| `upload/system/library/dockercart/api/store_payment.php` | payment initialisation (runs the storefront payment extension, classifies/replays the answer) |
| `upload/system/library/dockercart/api/catalog_controllers.php` | runs one *storefront* controller action inside the admin MVC tree (bridge) |
| `upload/system/library/dockercart/api/catalog_loader.php` | the loader that bridge installs: catalog models, language packs, theme views |
| `upload/system/library/dockercart/api/payment_response.php` | capturing `Response` (records output/redirect instead of emitting them) |
| `upload/system/library/dockercart/api/store_order.php` | order representation shared by `GET /v1/orders/{id}` and `confirm` |
| `upload/system/library/dockercart/api/customer_scopes.php` | scope catalogue |
| `upload/system/library/dockercart/api/customer_access.php` | group/customer/key effective-access resolver |
| `upload/system/library/dockercart/api/customer_principal.php` | principal (registered as `customer`) |
| `upload/catalog/controller/account/api.php`, `api_docs.php` | account key manager + docs page |
| `upload/catalog/model/account/api_key.php` | customer-scoped key storage |
| `upload/api/openapi-store.json` | OpenAPI 3.0 document (served at `/store-api/v1/openapi.json` and to the account docs page) |

The store API reuses the **admin MVC tree** (`DIR_APPLICATION = upload/admin/`),
exactly like the admin `api` app, so it calls the regular admin models; catalog
models are reached through `Dockercart\Api\CatalogModels` and storefront
*controllers* through `Dockercart\Api\CatalogControllers` (see the checkout
section). The customer-specific data access is `filter_customer_id` on
`ModelSaleOrder::getOrders/getTotalOrders` and
`ModelSaleReturn::getReturns/getTotalReturns`, plus `oc_api_checkout` and
`oc_customer.api_cart_scope` (migrations
`docker/mysql/migrations/20261030_store_api_checkout.sql` and
`20261030_store_api_payment_init.sql`).

### Web server routing

nginx rewrites `/store-api/<path>` to
`/store-api/index.php?_route_=/<path>` (`location ^~ /store-api/`), and Apache
maps the same at the virtual-host level (`RewriteRule ^/store-api/...`). Unlike
nginx (bind-mounted, reload only), `upload/store-api/config.php` and
`docker/apache.conf`/`docker/entrypoint.sh` changes need `make restart`.

### Extending

1. add the endpoint + required scope to `Dockercart\Api\StoreRoutes::TABLE`
   (and, for a new scope, to `CustomerScopes` plus the three locales);
2. add the controller action in `upload/admin/controller/store_api/…` and scope
   every query to the authenticated customer;
3. document it in `upload/api/openapi-store.json` (the docs page and the public
   endpoint pick it up automatically);
4. `tools/tests/cases/customer_api_routes.php` enforces routes ↔ OpenAPI parity
   and that every route uses a catalogue scope; `customer_api_checkout.php`
   pins the cart-scope/session-id contract, the catalog-model guard and the
   "orders are only created by confirm" rule; `customer_api_controllers.php`
   pins the controller/library fixes (quantity default, language rejection,
   group pricing, cart cache, reward points, pagination order);
   `customer_api_payment.php` pins the payment-answer classification, the stored
   payload shape, the bridge allowlist and the language bridge.
   `tools/tests/live/customer_api_e2e.py` is the live end-to-end suite: it needs
   a running stack (`make start`), creates its own customers/groups/keys, walks
   every `/store-api/v1` endpoint (happy paths, auth/scoping, tenant isolation),
   restores every setting/product it touched and leaves no fixtures behind.
5. anything that touches the cart must run inside `Dockercart\Api\StoreCart`
   (or behind a started cart session): it owns the line validation and the
   coupon/voucher/reward state the total extensions read.

---

## 22. Landing Page Builder

Landing pages are ad-hoc, drag & drop storefront pages — not OpenCart layouts.
A page is a two-level tree of **blocks**: top-level blocks render as
full-width sections (each with its own container, padding, background,
alignment and per-device visibility), and a `section` container groups
**widgets inside columns** (Elementor-style: section → columns → widgets).
Pages live at their own SEO URL (`/black-friday`), can be drafts, scheduled,
marked `noindex` or assigned as the store home page.

| Surface | Where |
|---|---|
| Page list | Design → Landing Pages (`design/landing`) |
| Builder | `design/landing/builder?landing_id=N` (standalone page, no admin chrome) |
| Storefront | `index.php?route=landing/page&landing_id=N` → `/keyword` |

The builder is a standalone page without admin chrome, but it still loads the
admin `stylesheet.css`: the Image Manager markup comes from
`common/filemanager` and its layout lives in that stylesheet. Tooltips for its
toolbar are wired in the builder script (no `common.js` here).

### Data model

```
oc_landing                       page row: name, status, chrome, is_home, noindex,
                                 custom_css, viewed, version, publish window
oc_landing_description           per language: slug + meta fields
oc_landing_block                 the tree: code, parent_id (0 = top level),
                                 slot (column index inside a section),
                                 sort_order (position in the own group),
                                 status, settings (json, non-localised fields)
oc_landing_block_description     per language: content (json, localised fields)
oc_landing_template              reusable section sets ("My templates")
```

Hierarchy rules (enforced by `ModelDesignLanding::saveBlocks()`):

* `section` containers are always top level (`parent_id = 0`); their children
  point at the section's block id with `slot` = column index.
* New blocks are submitted with **negative temp ids** so unsaved children can
  reference their unsaved section; the save response returns
  `client_id -> block_id` for every row and the builder remaps.
* A child whose parent is not part of the saved page is **promoted to the top
  level** instead of dropped — user content never disappears over a malformed
  payload. `slot` is clamped to the parent structure's column count,
  `sort_order` to 0–999.
* Blocks missing from a save payload are deleted (a removed section takes its
  widgets with it — the builder removes both).

The slug is mirrored into `oc_seo_url` (`query = landing_id=<id>`, `store_id = 0`)
on every save, so `/keyword` resolves through the regular SEO pipeline
(`ControllerStartupSeoUrl`: `landing_id` decode branch + `landing/page` rewrite
branch + `lp-<id>` fallback).

### Block registry — the single source of truth

`upload/system/library/dockercart/landing/blocks.php` (`Dockercart\Landing\Blocks`)
declares every allowed block: name key, icon, palette group and the field schema.

```php
'hero' => [
    'name' => 'block_hero', 'icon' => 'image-plus', 'group' => 'content',
    'fields' => [
        ['key' => 'heading', 'type' => 'text', 'localized' => true,
         'label' => 'field_heading', 'default' => '', 'max' => 200],
        ['key' => 'overlay', 'type' => 'number', 'localized' => false,
         'label' => 'field_overlay', 'default' => 40, 'min' => 0, 'max' => 90],
        …
    ],
],
```

* `localized = true` → stored per language in `oc_landing_block_description`;
  `false` → shared in `oc_landing_block.settings`.
* `Blocks::fields()` merges the block fields with the shared wrapper fields
  (`bg_color`, `bg_image`, `bg_image_mobile`, `overlay`, `padding`, `container`,
  `align`, `hide_desktop|tablet|mobile`, `anchor`, `custom_class`). There is no
  background-type selector: the wrapper paints whatever is filled in.
* `Blocks::normalizeSettings()/normalizeContent()` cast/whitelist/truncate every
  value, so neither the builder nor the API can store anything the renderer
  does not expect (see *Content security* below).

### Link fields

Fields of type `link` (CTA / image / image+text buttons, the `features` and
`statement` links, and the `hero` button repeater) are edited the same way as
banner links: a type picker (**Custom URL**, product, category, manufacturer,
information page, blog post, Contact page) followed by either a URL input or an
entity autocomplete. Only the **URL is stored** in the field — selecting an entity
writes the canonical relative route `route=…&<id_param>=N` (the same form the
banner form uses, without `index.php`). Changing the type clears the URL;
there are no separate `link_type`/`link_value` fields to keep in sync.

`ControllerLandingPage::blockContext()` resolves every stored link through the
catalog `Url` **at render time** (the same SEO-aware URL the rest of the
storefront uses), so SEO keywords, the language prefix and HTTPS follow the
current request instead of being frozen into the block. Old manually entered
`route=…` links and the banner form's links go through the same resolver.

A route without an id (`product/new_arrivals`) cannot be matched to an entity,
so the picker shows it as **Custom URL**. When editing such a link in a builder
page, pick the actual entity (product, category, page or post) instead: the
field then stores `route=…&<id_param>=N`, the picker shows its type and the
operator gets the entity name plus its SEO URL. On the demo information pages
the About Us hero points at product 5077.

The built-in contact form is **not** an information page. It has its own
route-only link type: the field stores `route=information/contact` and the
storefront resolves it to the SEO keyword registered for that query
(`/contact-us`). There is a single contact page; do not assign `contact-us` (or
the bare `contact` segment, which would shadow `/information/contact`) to a
separate information page. Section anchors (`#our-story`) remain custom URLs.
A system route without an entity id (`account/order`) is stored as the clean
relative path `account/order`, not as `index.php?route=…`.

The builder resolves the label **and the SEO URL** of an already-stored link
through `design/landing/autocomplete?type=…&ids=N&language_id=N` (one request
per entity type, cached in the builder session) and reuses the same endpoint
for search. The operator sees a root-relative SEO path (`/keyword`, or
`/<language-code>/keyword`) in the field after picking an entity — no domain or
port; `data-link-stored` keeps the canonical route for the save payload,
so a link remains correct for every storefront language. Suggestions
open in the field flow — directly under the input, at the field's width — so
they never cover neighbouring controls. The endpoint
accepts `product`, `category`, `manufacturer`, `information` and `blog` and is
guarded by `access` on `design/landing`. Since the persisted value is still a
plain URL, `Blocks::sanitizePath()` and every block template are unchanged.

Selects whose only options are `left` / `center` / `right` (hero content
position, image+text image position and the shared Style alignment) are
edited as a segmented button group with Lucide icons — the same control the
banner form uses.

### Background colour and images

A block's background is configured entirely in the **Style** tab: **Background
colour**, **Background image** and (optionally) **Background image (mobile)**
with **Overlay opacity**. There is no type switch — a filled-in value is active.
Colour and image compose: CSS paints the image over the colour, so the colour
shows while the image loads and behind transparent pixels. `overlay` applies
whenever an image is set. Hero and CTA no longer declare their own `image` /
`image_mobile` fields, so their Content tabs contain content only and the Style
background is actually visible (their inner panels stay transparent over a
wrapper background). `Blocks::normalizeSettings()` folds legacy hero/CTA images
and the old `image_overlay` into the shared settings and drops the obsolete
`bg_type` key, so existing pages keep their picture without a migration.
`image`, `image_text` etc. still use their own **Image** field — that one is a
content picture, not a block background.

### Content security

Twig runs with `autoescape => false` project-wide, so landing content is
protected by **two explicit layers** instead:

1. **Storage normalisation** (`Dockercart\Landing\Blocks`, the single writer
   for every block payload — builder JSON, templates, information-page
   conversion):
   * `text`/`textarea` fields are `strip_tags`-ed (plain copy never stores
     markup; textareas render as text + `nl2br`);
   * `richtext` (`sanitizeHtml()`) drops `<script>` blocks, `on*=` handlers,
     `srcdoc` attributes, and **scheme-whitelists** every link/media
     attribute: only `http(s):`, `mailto:`, `tel:` and inline
     `data:image|video|audio` survive, everything else collapses to a dead
     `href="#"`. The whitelist runs on the raw stored value, so entity and
     tab tricks (`jav&#x09;ascript:`, `jav&Tab;ascript:`, `jav\tascript:`)
     that a browser would decode back inside the attribute never pass either;
   * `image`/`link` values (`sanitizePath()`) additionally lose `"` `'` `<`
     `>` `\\` and NUL, so they can never break out of a quoted attribute;
   * the raw **`html` block is the one deliberate exception**: its `code`
     field is stored as pasted (analytics snippets, embeds) and rendered
     with `|raw`. It is a power feature for accounts trusted with
     `modify design/landing` — treat the permission accordingly;
   * page display fields (`oc_landing.name`, `meta_*`) follow the classic
     form convention instead: the JSON save encodes them at the boundary
     (`ControllerDesignLanding::encodeDisplayPayload()`, mirroring
     `Request::clean`/`validateOwner`), the builder decodes them for its
     inputs, so the cycle never double-encodes.

2. **Render escaping**: the block templates `|escape` every plain-text output
   (`{{ content.heading|escape }}`, `{{ item.text|escape|nl2br }}`), which also
   covers rows saved before layer 1 existed. Only `richtext` bodies, the `html`
   block and controller-generated markup (`section.twig` columns,
   `page.twig` blocks) render with `|raw`. Banner titles/texts/accents and
   category names are the theme convention's exception — they are stored
   html-encoded by their classic forms and pass through unescaped, exactly
   like the banner module and category pages render them.

The in-canvas builder bridge only accepts `postMessage` from its own parent
window, and preview tokens are HMAC-signed with `config_encryption`
(`Dockercart\Landing\Url`, 1 h lifetime). Shared helpers:
`Dockercart\Landing\Text` (UTF-8 length/truncate) and `Blocks::hydrate()`
(the single decoder for `settings`/`content` JSON rows, used by both landing
models).

**Adding a block** = add the entry to `Blocks`, add the
`catalog/view/theme/dockercart/template/landing/blocks/<code>.twig` template,
add the data enrichment for it in `ControllerLandingPage::enrichBlock()` **only when
it queries catalog data**, add its label keys to the three admin language files, then
run `npm run build:css`
(Tailwind scans `upload/**/*.twig` and `upload/catalog/**/*.php`) and
`make test` (`tools/tests/cases/landing_blocks.php` fails when a code has no
template or a field has an unknown type).

The seven editorial blocks (`features`, `steps`, `faq`, `statement`,
`testimonials`, `stats`, `pricing`) are styled by
`upload/catalog/view/stylesheet/landing/landing-blocks.css`, which the landing
controller loads for **every** theme. Their Twig templates use only `.lp-native*`
classes (no Tailwind utilities), so they look the same in themes that do not load
Tailwind. New blocks in this family belong in that shared CSS; blocks built from
Tailwind utilities still need `npm run build:css`.

Landing styling is configured once in the builder's **Site Settings** panel
(top bar → palette icon). It stores nine design tokens in `oc_setting` under the
separate code `dockercart_landing_design` — never in `config`, whose
`editSetting()` deletes unlisted keys. The tokens are defined in
`upload/system/library/dockercart/landing/design.php`: six hex colours plus
`radius`, `padding_y` and `content_width` presets. `Design::normalize()` keeps
colours hex-only and selects whitelisted, `Design::cssVariables()` maps them to
`--lp-*`, and `ControllerLandingPage` puts them on `<main id="lp-page">`.
Both shared stylesheets (`landing-blocks.css` for native editorial blocks and
`landing-editorial.css` for hero/text/image_text/cta) consume them with `var()`
fallbacks, so a single save restyles every landing page in every theme.

Current blocks: `hero`, `text`, `cta`, `features`, `steps`, `faq`, `statement`,
`testimonials`, `stats`, `products`, `products_carousel`, `pricing`, `categories`,
`image`, `image_text`, `banner`, `section`, `spacer`, `html`.

The editorial blocks have no HTML-code workflow: `features` edits a repeater of
{icon, title, text} rows plus a 2/3/4-column layout; `steps` edits a real
`<ol>` of ordered rows; `faq` edits {question, answer} rows rendered as native
`<details>`; `statement` edits a short callout with a footnote. `testimonials`
edits {quote, author, role, rating} cards in a 2/3-column grid (stars are text
glyphs, no Lucide needed on the storefront); `stats` edits {value, label} pairs in
2/3/4 columns; `pricing` edits plan cards with a price, a one-bullet-per-line
feature list and an optional CTA, with one plan marked as featured. All seven
expose a `variant` setting (plain / tinted / dark) for the surface. Repeater
sub-fields of type `textarea` are rendered as multiline inputs, and every
*select* sub-field is treated as editor metadata when dropping empty rows.
Icon names are a registry whitelist, so an editor cannot inject arbitrary markup.

`section` is the only **container** (`Blocks::isContainer()`): it renders a
columns grid instead of a panel. Its `structure` field picks a preset layout
(`1`, `2`, `2-1`, `1-2`, `3`, `4` columns) and `gap` the spacing; the grid,
column width and gap classes come from `Blocks::gridClass()/columnClass()/
gapClass()` as literal Tailwind strings (so the compiled stylesheet keeps
them). Widgets dropped into a column render through
`ControllerLandingPage::renderBlockInner()` — no `<section>` wrapper, no
container of their own: the section owns container/padding/background, the
widget keeps its panel styles plus its own bg/padding/alignment/visibility.
An inner widget with an untouched default padding (`lg`, no background) drops
the padding so columns stay tight — the section owns the vertical rhythm.

### Rendering

`ControllerLandingPage` (`upload/catalog/controller/landing/page.php`):

1. resolves the page by `landing_id` (set by the SEO decoder) or `slug`;
2. gates it on `status` + publish window, unless a valid **preview token**
   (`Dockercart\Landing\Url::verifyPreviewToken()`, HMAC of landing id + expiry
   with `config_encryption`, 1 h) is present — drafts are 404 for the public and
   `X-Robots-Tag: noindex` in preview;
3. counts the view (public views only);
4. builds the tree (top-level blocks + children grouped by section/slot),
   skipping disabled blocks outside the builder;
5. normalises each block, enriches it (`Dockercart\Catalog\ProductCards`,
   `ModelCatalogCategory`, `ModelDesignBanner`) and renders
   `landing/blocks/<code>.twig`;
   The builder iframe adds `lp_builder=1` and loads the editor bridge; the
   external **Preview** link deliberately drops that flag, so the tab shows a
   clean storefront page without drag handles or a dead action toolbar. Its
   `preview_token` URL carries an encrypted `builder_back` link (admin token
   hidden), and the page renders a fixed "Preview mode" bar with **Back to
   Builder**.
6. wraps the body in `<section class="lp-block lp-block--<code>"
   data-landing-block="<id>">` + `<div class="lp-block__body">` (container and
   alignment classes live on the body); a `section` container instead renders
   `landing/blocks/section.twig` — a responsive grid whose columns
   (`[data-lp-slot]`) hold the widgets of that slot, each wrapped as
   `<div class="lp-widget lp-widget--<code>" data-landing-block…>`. Containers
   are marked `data-lp-container="1"` for the builder's drag logic.

Sections that bring their own panel (`hero`, `cta`, `text`, `image_text`) check the
wrapper background first: when a colour or image is set they skip their own
panel and inherit the wrapper text colour (`wrapper_text_class`, derived from the
image overlay or the background luminance) instead of painting a frame inside a
frame.

**A blank block is dropped on the storefront.** The section shell keeps its
wrapper padding (`padding: lg` = 2 × 4rem) plus the native-block padding
(`.lp-native` → `--lp-pad-y`, 4rem by default) even when its template prints
nothing, so a freshly added, never filled block used to show up as a ~256 px
hole between two real sections (Shipping shipped with exactly that).
`Blocks::isBlank()` (markup without text or media, no wrapper background, no
anchor) is checked in both `renderBlock()` and `renderBlockInner()`; the builder
(`$builder`) keeps rendering such a block so it can be filled in or deleted.

`chrome = bare` hides `#navbar`, the mobile drawer, `.dc-header-spacer` and
`#footer` with a small CSS override in `landing/page.twig` — the theme header is
still rendered, so all theme JS (cart, quick view, wishlist) keeps working. No
theme template is forked.

Product prices always go through
`Cart\Currency::convertProductPrice($price, $product_info['currency_id'])`
(`Dockercart\Catalog\ProductCards`) — the same rule as the storefront and the
Manticore index.

### Builder UX

`landing_builder.twig` + `dockercart_landing_builder.js` (admin shell) and
`catalog/view/javascript/dockercart_landing_builder.js` (inside the iframe):

* the canvas is the **real storefront page** in an iframe
  (`…&preview_token=…&lp_builder=1`), so styles are 1:1;
* blocks are dragged **inside the iframe** (SortableJS): the page root
  reorders sections and loose widgets, columns accept widgets pulled between
  them (`put` filter refuses sections — sections never nest); the palette
  drags from the admin shell as two payload types
  (`application/x-lp-section` / `application/x-lp-block` + `lp:add` message
  with `parentId`/`slot`/`afterId`), and every drag reports the whole tree
  back (`lp:moveTree`) so the model stays the single source of truth;
* the **navigator** (top bar → "Navigator") is the Elementor-style tree:
  page → sections → columns → widgets. Rows drag between lists with the same
  rules as the canvas, a click selects (and scrolls the canvas to) the block,
  hover actions duplicate/delete/select;
* clicking a section selects it and opens the properties panel (rendered from
  the block schema: text/richtext via TinyMCE, images via the existing
  `common/filemanager` modal, product/category autocomplete via
  `design/landing/autocomplete`, colours, selects, toggles, repeaters);
* **device visibility**: the Advanced switches are label-wrapped checkboxes, so
  clicking the visible track toggles the hidden input. Builder mode deliberately
  omits the storefront `hidden`/`md:`/`lg:` classes so hidden blocks stay
  selectable; instead `builderStateAttributes()` emits `data-lp-hide="desktop,…"`
  and the admin shell sends `lp:viewport {viewport, label}` on viewport change
  and on every iframe `lp:ready`. The iframe bridge dims matching blocks and
  adds a non-interactive localized "Hidden on this device" badge, refreshed by
  live `lp:replace` previews. Outside the builder `Blocks::visibilityClass()`
  still applies the real responsive hiding;
* changes save **explicitly** through `design/landing/save` (one transaction,
  optimistic `version` lock; the payload is sent as `application/json` and read
  from `php://input`, because `Request::clean()` html-escapes every `$_POST`
  value and would corrupt the JSON) — the Save button or `Ctrl+S`. There is no
  autosave: typing only marks the page dirty ("Unsaved changes" in the top
  bar), a structural gesture (drop, duplicate, remove, move, undo/redo)
  saves immediately so the canvas stays consistent, and switching the
  language tab or leaving the page with unsaved changes asks whether to
  save first. Typing still previews live: a debounced keystroke POSTs the
  in-memory block to `landing/page&preview_block=1`, which re-renders just
  that block through the same pipeline (read-only — no writes, no version
  bump) and swaps the single node in the canvas (`lp:replace`); a persisted
  property change re-fetches **only that block** (`&only_block=<id>`), while
  a structural change reloads the iframe and restores the scroll offset;
* `Ctrl+Z` / `Ctrl+Shift+Z` undo/redo the in-memory state (50 steps),
  `Ctrl+S` saves;
* page settings slide-over: name, per-language slug/meta, status, chrome,
  publish window, `noindex`, "use as store home page" (writes
  `config_landing_home_id` through `ModelSettingSetting::updateSetting()`),
  custom CSS;
* "My templates": save the selected section — with its widgets, the hierarchy
  refs stay inside the template — or the whole page as a reusable set and
  insert it into any other page (fresh temp ids are assigned on insert);
* **language safety**: every field write targets the language selected when
  its input was bound, never the tab that happens to be current when a
  debounced editor/repeater timer fires; a panel re-render *flushes* pending
  writes (same language) instead of dropping them, and a removed TinyMCE
  editor never writes at all. In builder mode the canvas also renders
  **strictly the selected language** — the public default-language fallback
  for empty fields is off, so an empty field looks empty in both the panel
  and the canvas. (Before this, a quick tab switch could wipe the body of
  the language just edited; `20261122_landing_language_repair.sql` restored
  the seeded information-page text blocks from the classic WYSIWYG copy.)

### Permissions

`design/landing` is a normal route: `access` opens the list/builder, `modify`
saves. `DockercartRoles` grants it to the content manager and the marketer
(the marketer also keeps `common/filemanager` for the image picker). Administrator
is an implicit superuser — no migration is needed.

### Manual verification

1. Design → Landing Pages → add a page (`black-friday`) → builder opens.
2. Drag a hero, a product grid and a CTA into the canvas, reorder by dragging,
   duplicate and delete a section → reload the builder and confirm the order.
3. Switch the language tab, change the heading on `ru-ua`; open
   `/ru-ua/black-friday`. Type into a field and switch tabs immediately — the
   text must land in the language it was typed in (panel and canvas agree; an
   empty field shows empty, not the default language's copy).
4. Add a **section** (layout group), set the structure to 2 columns, drop a
   text widget into the left and an image widget into the right column;
   drag a widget between columns, pull one out to the page level, try to
   drag a section into a column (refused); switch the structure 4 → 1 and
   confirm the extra columns fold into the last one after the save.
5. Open the navigator (Navigator), drag rows to reorder sections, drag a
   widget row into another section's column, click a row (canvas selects and
   scrolls), duplicate a section from a row hover action (widgets follow).
6. Product grid sources: manual picks keep their order; category / on sale /
   newest / best sellers render the expected cards (check a product stored in a
   non-base currency shows the converted price).
8. Publish, open `/black-friday`; switch chrome to "no navigation" and confirm
   the nav/footer disappear while add-to-cart / quick view still work.
9. Set a future publish date → the public URL 404s, the builder preview still
   renders (token).
10. Mark the page as home → `/` renders it; unset → `/` is the default home.
11. Duplicate → `-copy` slug, draft, SEO keywords present; delete → the URL 404s
   and the `oc_seo_url` rows are gone.
12. Save a section as a template, insert it into another page.
13. `viewed` increases on public views only (not in preview/builder).

### Information pages as landing pages

Every information page can be composed in the same section builder instead of
the classic WYSIWYG: `oc_information.use_builder` toggles it, `oc_landing.
information_id` links the page to its composed body (an *owned* landing). This
reuses the whole builder stack — the block registry, the canvas, explicit save,
undo/redo, section templates — with no second content editor.

| Surface | Where |
|---|---|
| Toggle + builder link | Catalog → Information → form (Page Builder card) |
| Builder | `design/landing/builder&landing_id=N` as usual, owned mode |
| Storefront | the information page's own URL (`information/information`) |

Rules that keep the two page types from colliding:

* **Owned landings are invisible standalone**: the landing list, `getLandingBySlug()`
  and `getTakenSlugs()` exclude `information_id IS NOT NULL`, the list actions
  (`delete`/`copy`/`status`) refuse them, and `saveLanding()` ignores their
  `status`, publish window, `is_home` and slugs (`syncSeoUrls` never runs).
* **The information page owns everything public**: URL/keyword, meta tags,
  canonical and visibility (`oc_information.status` + store). The owned landing
  never gets `oc_seo_url` rows and `landing/page&landing_id=N` / `lp-<id>` is a
  404 — only the information route, which plants `information_id` next to
  `landing_id`, may render it (a valid preview token does not bypass this).
* **Chrome is always `full`**: owned pages keep the theme header/footer; the
  bare mode stays a standalone-only feature. `noindex` and custom CSS remain
  per-page builder settings (Page Settings panel when nothing is selected).
* **The builder canvas is the real information page**: `builder()` builds the
  iframe URL from the page's own keyword, language-prefixed per tab (fallback
  `index.php?route=information/information&information_id=N` + `switch_lang`
  when a language has no keyword). With nothing selected the right panel
  shows the information page settings instead of a block: status, per-
  language SEO keyword (default store) and meta tags, all editable in place
  (needs `modify catalog/information`, otherwise read-only). Schedule, home
  flag and chrome stay dropped — they do not apply to information pages.
* **The name lives in Page Settings, not in the top bar**: an owned landing's
  `oc_landing.name` is only a default-language snapshot, so the builder edits
  `oc_information_description.title` for the selected language in that panel
  and writes through `catalog/information/updateNames` (needs `modify
  catalog/information`; without it the input is read-only). The model
  invalidates the storefront `information.item.*` cache on every names
  write.
* **Enabling is conversion + fallback at once**: `ModelCatalogInformation::
  enableBuilder()` creates the owned landing (name from the page meta/title,
  `status = 0`) and seeds one `text` block per language — heading = page title,
  body = the WYSIWYG copy (`Blocks::normalizeContent()` sanitizes it). The
  WYSIWYG field itself stays: `information/information/agree()` (the checkout
  terms checkbox) keeps rendering it, and switching the toggle off rolls the
  storefront back to it while the sections stay saved (re-enabling does not
  re-convert).
* **Lifecycle**: deleting the information page cascades `deleteLanding()` (page
  + blocks + descriptions); copying the page duplicates the landing and binds
  the copy (`duplicateLanding($id, $new_information_id)` — slugs stay empty).

Storefront flow: `ControllerInformationInformation::index()` sees `use_builder`,
resolves the owned landing via `ModelDesignLanding::getLandingByInformation()`
and delegates to `ControllerLandingPage` (the same sub-controller pattern
`common/home` uses for a landing-as-home). The landing controller's owner branch
gates on the information row (`getInformation()`: status + store + language),
takes meta/title/breadcrumbs/canonical from `oc_information_description` and
skips the view counter for owned pages.

Permissions: no new routes — `catalog/information` and `design/landing` are
already in the content-manager/marketer role templates. The form hides the
toggle and the builder link from users without `modify design/landing`.

Guarded by `tools/tests/cases/information_landing.php` (migration idempotency,
owner-exclusion SQL, the delegation anchor, the 404 guard, builder owner mode,
locale parity ×3).


---

## 23. Blog Post Autosave

The blog post form is the panel's long-form description editor, so it is the only
admin form that autosaves: while the operator writes an article, the form
re-saves itself once a minute whenever its content differs from the last saved
state. There is no "save draft" endpoint — the browser re-posts the form to its
own `action` URL, i.e. the exact request the Save button makes.

### Enabling / disabling

Extensions → **Modules** → **DockerCart Blog** → *Module Settings* →
**Autosave article descriptions**
(`oc_setting`, code `module_dockercart_blog`, key
`module_dockercart_blog_post_autosave`, `1`/`0`).

The setting is **optional and defaults to on**: the row only appears after the
blog settings form is submitted, so `Config::has()` is `false` on a fresh install
and `Dockercart\Admin\Autosave::enabled()` returns `true`.
`Autosave::INTERVAL` (60 s) is fixed — the form POSTs a whole article and runs
full validation, so a tighter cadence would only add load.

### How it works

| Piece | File |
|---|---|
| Switch + cadence (single source of truth) | `upload/system/library/dockercart/admin/autosave.php` |
| Scope: only this form opts in | `upload/admin/view/template/extension/module/dockercart_blog_post_form.twig` (`data-autosave="1"` + `data-autosave-*` options) |
| Wiring: loads the module, passes the labels | `ControllerExtensionModuleDockercartBlogPost::getForm()` (`Autosave::enabled()`, `document->addScript()`) |
| Browser module | `upload/admin/view/javascript/dockercart_autosave.js` |
| Status label styles | `upload/admin/view/stylesheet/dockercart_dcx_ui.css` (`.dc-autosave-inline`) |

- The form tag carries its own configuration (`data-autosave-interval`,
  `data-autosave-{pending,saving,saved,failed}`), rendered by the template **only
  when the switch is on**; when it is off neither the attributes nor the script
  are emitted, so nothing else in the panel is affected.
- The module only saves **existing** articles: the `route` must not end with
  `/add` and the action must carry an `*_id` parameter (`post_id`). Autosaving the
  "add" form would create a new article every minute.
- Every tick the module calls `tinymce.triggerSave()`, serializes the form and
  compares an FNV-1a hash of the `name=value` pairs with the last saved state —
  an idle form is never re-posted, and programmatic widget changes are caught
  without wiring listeners for every picker. The payload includes the hidden
  `use_advanced_description` flag and the section editor's
  `advanced_description` JSON, so autosave persists both content modes.
- File inputs are stripped from the payload (a re-upload per minute is not
  wanted); the request carries `_dc_autosave=1`.
- Success = the controller called `$this->response->redirect()` (302). The fetch
  uses `redirect: 'manual'`, so the browser gets an opaque redirect and does not
  re-render the post list. A validation failure renders the form again with
  `.text-danger` messages — the module shows the first one in the status label,
  backs off (1×, 2×, 4×, max 5× the interval) and retries on the next edit.
- **The operator always sees the outcome.** A status label is inserted into the
  page header's `.pull-right`, immediately before the form's Save button
  (`<button type="submit" form="form-post">`, found by that `form` attribute — the
  button lives outside the form):

  | State | Label | Colour |
  |---|---|---|
  | touched, not saved yet | “Unsaved changes” | muted |
  | request running | “Saving…” | primary, pulsing dot |
  | saved | “Autosaved at 14:03” (stays until the next edit) | green |
  | refused | “Not saved: <first validation message>” (stays until a successful save) | red |

  The time comes from the browser (`toLocaleTimeString`, HH:MM), the sentences
  come from `extension/module/dockercart_blog_post`
  (`text_autosave_pending/saving/saved/failed`; `%s` is the timestamp).
- Saves are skipped while the tab is hidden, while a native save is in flight,
  and while a request is already running.
- The POST is an ordinary save, so the controller also leaves its usual
  “Success: You have modified …” flash in the session — it shows up on the next
  full page load.

### Extending it to another form

Autosave is deliberately scoped to one form; nothing global is wired (the shared
header and the global Settings page are untouched). To add another form:

1. Render `data-autosave="1"` plus the `data-autosave-*` options on its `<form>`
   (see the blog post template) and load
   `view/javascript/dockercart_autosave.js` from its controller.
2. Add the four `text_autosave_*` labels to that module's language file.
3. Give the `Autosave` switch a home in that module's own settings form.
4. Run `make test` — `tools/tests/cases/admin_autosave.php` fails when a second
   template opts in or when the wiring/locales drift.

### Manual verification

1. Edit an article: as soon as you type, the header shows “Unsaved changes”; after
   ≤60 s it becomes “Autosaved at HH:MM” and the text survives a reload.
2. Add a *new* article, type a description and wait → nothing is created.
3. Make the form invalid (empty title) → the header shows “Not saved: …” with the
   validation message and nothing is saved.
4. Turn off “Autosave article descriptions” in the blog settings → the form has no
   `data-autosave` attributes, the script is not loaded, and editing no longer
   saves on its own.

---

## 24. Advanced Description

Products, categories, manufacturers and blog posts can optionally replace the
classic WYSIWYG copy in their **description slot** with a lightweight composition
of sections. The entity page itself stays unchanged: a product keeps its gallery,
price and tabs; a category or manufacturer keeps its listing; a blog post keeps
its hero, cover image, meta tags, recommendations and comments. This is **not**
the Landing Page Builder — no `oc_landing` rows, owner links, iframe canvas,
preview tokens, page slugs or whole-page composition are involved.

| Surface | Where |
|---|---|
| Product | Catalog → Products → edit → Description panel |
| Category | Catalog → Categories → edit → Description panel |
| Manufacturer | Catalog → Manufacturers → edit → Description panel |
| Blog post | Extensions → Modules → DockerCart Blog → Posts → edit → Description panel |
| Storefront | product description tab / category or brand block above the listing / inside the blog article |

**Brands list page toggle.** `config_manufacturer_status` (Settings → Store →
Option → *Brands*, default on, seeded by the `20261217` migration) hides only
the A–Z brands list (`product/manufacturer`): the route redirects to the home
page and the footer/breadcrumb links to it disappear — the switch for
single-brand shops. The single-brand page (`product/manufacturer/info`), the
product-page brand block, brand search suggestions and the sitemap entries
are unaffected.

### Mode and fallback

Each entity has `use_advanced_description` (`0` = classic, `1` = sections).
The form's mode switcher reuses the information pages' Page Builder toolbar
(`dc-opts-toolbar`): a status chip, a toggle button and the hidden 0/1
input - no separate save endpoint, the mode persists with the regular form
POST. The button names only the target mode (no "Switch to" prefix); on
desktop the hint stays in the same row to the right of the buttons and may
wrap into several lines inside its own column; only phones move it below.
The hint depends on the active mode: classic mode explains what the section
composer does, advanced mode explains that the classic copy is still used for
search, card snippets and as a fallback. The toolbar sits **above the
language tabs**, outside the editor. The shared editor is moved into the active
language pane; localized section fields render once and follow that language,
refreshing when the tab changes (no nested language tab strip inside the
editor). The classic
per-language `description` (`content` for blog posts) remains editable in both
modes: in advanced mode it sits behind a **Show classic description** /
**Hide classic description** button in each language pane, the same Show/Hide
pattern used by the optional blocks in the product form (hidden `dcx-field`).
It keeps feeding
Manticore and card/article snippets, is the public fallback while the mode is
off, and seeds the first section when the mode is switched on with nothing
composed yet. Blog validation accepts either classic content or at least one
non-empty Advanced Description section for each language (with the normal
default-language fallback); catalog descriptions keep their existing optional
semantics.

Turning the mode off does **not** delete the composed sections: re-enabling
restores them. A save that omits `use_advanced_description` entirely keeps the
stored mode, so REST/programmatic product updates cannot silently disable it.
An explicit `0` from the form does switch it off.

### Section registry

`upload/system/library/dockercart/description/sections.php`
(`Dockercart\Description\Sections`) is the single source of truth for the six
purely descriptive section types:

| Type | Fields |
|---|---|
| `text` | heading, rich-text body, alignment |
| `text_image` | heading, rich-text body, image, image position |
| `features` | heading, icon/title/text rows, 2/3/4 columns |
| `gallery` | image/caption rows, 2/3/4 columns |
| `stats` | value/label rows, 2/3/4 columns |
| `statement` | large accent text, footnote |

There are deliberately no FAQ, testimonials, CTA, product-grid or raw-HTML
section types. Feature icons are a closed Lucide-name whitelist
(`Sections::ICONS`); every type has a storefront partial under
`upload/catalog/view/theme/dockercart/template/description/sections/`.

Six preset compositions are offered immediately in the editor's numbered
template grid, ordered by likely priority for product pages:

* **01 Highlights** — icon highlights → text/image → numbers;
* **02 Product Launch** — statement → icon highlights → numbers → centered text;
* **03 Visual Story** — alternating text/image sections → statement;
* **04 Lookbook** — three-column gallery → centered text → two-column gallery;
* **05 Gift Guide** — centered introduction → four-image gallery → three icon highlights → statement;
* **06 Campaign** — four-image gallery → statement → text/image → numbers.

There is no top Add Section / Templates toolbar. On an empty description the
two-column preview grid is shown immediately and each numbered card applies
its composition. Once sections exist the grid folds into a compact
**Templates** toggle next to **Add section**, so long compositions do not
push the form fields down; the current section count is shown there too.
Both controls open an inline panel directly under that button row and the
panels are mutually exclusive. The button is called *Templates*, not
*Apply template*: nothing is replaced until a card is clicked. Applying a
template to an empty description is immediate; replacing existing sections
asks for confirmation and closes both pickers. On phone widths the grid
becomes one column, but each card stays horizontal (silhouette left, name
right) and the button row wraps instead of overflowing. Individual sections can be
added up to the shared ten-section limit, removed and reordered; repeater
rows can be added and removed inside the chosen composition. Column counts,
the text section's alignment and the text/image section's image position use
native radio choices; alignment and position are banner-style segmented
groups with Lucide icons and translated option labels instead of selects. The
Add row button has an explicit top margin.
Template previews are assembled from the same preset documents that the
client applies.

The editor is embedded in the ordinary entity form and saves through
the form's normal POST — there is no separate builder route. Catalog forms do
not autosave; the blog post form keeps its existing opt-in autosave and posts
the editor's hidden JSON with the article.

### Storage

Migration `docker/mysql/migrations/20261124_advanced_description.sql` adds nine
idempotent columns:

```
oc_product|oc_category|oc_manufacturer
  use_advanced_description  TINYINT(1) DEFAULT 0
  advanced_description      MEDIUMTEXT NULL   shared structure + settings

oc_product_description|oc_category_description|oc_manufacturer_description
  advanced_content          MEDIUMTEXT NULL   per-language section texts

oc_blog_post
  use_advanced_description  TINYINT(1) DEFAULT 0
  advanced_description      MEDIUMTEXT NULL   shared structure + settings

oc_blog_post_description
  advanced_content          MEDIUMTEXT NULL   per-language section texts
```

Migration `docker/mysql/migrations/20261125_blog_advanced_description.sql` adds
the three blog columns idempotently. The module installer carries the same
columns for fresh blog installs.

The shared structure is
`{"sections":[{"sid":"s1","type":"features","settings":{…}}]}`. Images, icons,
column counts, row order and section order live there once. The description
row of each language stores
`{"s1":{"heading":"…","rows":[{"title":"…"}]}}`; adding a section or row makes
it available in every language, while the translated fields are edited in the
matching language block of the admin form.

`Dockercart\Description\Admin::state()` prepares the editor document and
schema; `Admin::posted()` decodes the hidden JSON field after
`Request::clean()` entity escaping and normalises it for form redisplay. The
catalog models and the blog post model call `Sections::resolveSave()` and remain
the only DB writers; the resolver accepts the same escaped editor JSON directly
from the original form POST and also handles the first-enable conversion and
raw-JSON copy payloads. Its optional classic-body key is `description` for
catalog entities and `content` for blog posts.

### Normalisation and rendering

`Sections::normalizeDocument()` is the storage boundary: unknown types and
fields are dropped, icons/selects use whitelisted defaults, plain text is
`strip_tags`-ed, rich text reuses `Landing\Blocks::sanitizeHtml()`, images reuse
`Blocks::sanitizePath()`, section/row counts are capped (10/12), and duplicate
section ids are repaired. Plain fields are escaped again by the storefront
partials; only sanitised rich text renders with `|raw`.

`Dockercart\Description\View::sections()` decodes the two halves, merges the
current language with the default-language fallback for empty fields, skips
sections with nothing to show, and resizes images through `model_tool_image`.
The product/category/manufacturer controllers and `ControllerBlogPost` pass the
result to `description/sections.twig` inside their existing description slot.
The visible heading is kept in both modes on the three catalog pages:
**Description** on the product, the category eyebrow + name, and the brand
eyebrow + name. A blog post renders the section list where its classic article
body used to be, with classic `content` as the fallback when no section is
visible. Blog Manticore documents index both the classic copy and the visible
section text (`Sections::plainText()`).
Product queries explicitly re-alias `p.use_advanced_description`,
`p.advanced_description` and `pd.advanced_content`: both `oc_product` and the
joined `oc_manufacturer` now have columns with the same names, and `SELECT *`
would otherwise let the manufacturer row overwrite the product's values.

### Admin editor and permissions

The mode toolbar is `upload/admin/view/template/common/description_mode.twig`;
the editor itself is `upload/admin/view/template/common/description_editor.twig`;
its browser module is `upload/admin/view/javascript/dockercart_description_editor.js`
and its Bootstrap-based styling is
`upload/admin/view/stylesheet/dockercart_description_editor.css` (admin
`--dc-*` tokens, no separate palette). Text bodies use TinyMCE; images use the
existing `common/filemanager` modal. Stored image paths stay relative to
`upload/image/`; the forms pass `HTTP_CATALOG . 'image/'` as the editor's
`image_base` so saved thumbnails render (absolute URLs are left untouched).
The ordinary translated fields follow the active language tab. The advanced
editor also follows that tab: it is moved into the active pane and each
localized section field is rendered once for the active language. Switching
the language saves the current rich text and refreshes the existing
controls/TinyMCE instances in place — the section DOM and editor instances are
not rebuilt, which keeps large descriptions responsive, and switching back
restores that language's values from the shared editor JSON. In advanced mode
the classic WYSIWYG is hidden behind the Show/Hide button but its textarea is
still part of the form and is posted with it; in classic mode the button is
not shown at all.

No new routes or permission grants are needed: the editor is part of the same
`catalog/product`, `catalog/category`, `catalog/manufacturer` and
`extension/module/dockercart_blog_post` forms and their existing `modify`
permissions. Shared labels live in
`admin/language/<locale>/common/description_sections.php`; mode/editor labels
are mirrored in the three catalog entity files and the blog post language file
for `en-gb`, `ru-ua`, `uk-ua`.

Copies carry both entity columns plus every description row's
`advanced_content`. `copyProduct()` inherits the columns through its
`SELECT *` → `addProduct()` flow; category/manufacturer copy helpers carry
them explicitly (including child-category copies); `copyPost()` carries the
blog columns and every `advanced_content` row. Deleting an entity needs no
extra cascade because all data lives in that entity's own rows.

### Blog migration away from Page Builder

Blog articles no longer use `oc_landing.post_id` or `oc_blog_post.use_builder`.
The article URL, meta tags, visibility, recommendations and comments always
belong to the classic blog route; only its description slot changes mode.

`20261125_blog_advanced_description.php` is a tracked data migration executed by
the migration runners immediately after its same-name SQL file. It converts
each post-owned landing through `Dockercart\Blog\AdvancedDescriptionMigration`:

| Builder block | Advanced Description |
|---|---|
| `text` | `text` |
| `image_text` | `text_image` (bullets/buttons retained as body copy) |
| `features`, `stats`, `statement` | matching descriptive section |
| `image` | one-row `gallery` |
| hero/CTA/steps/FAQ/testimonials/commerce | `text` with the available copy; commerce widgets are not recreated |
| `html` | `text.body`, sanitised by the Advanced Description boundary |
| `section` | children flattened in slot/sort order |
| `spacer` | dropped |

Containers are flattened, translated repeater rows are aligned by index, and
unsupported feature icons fall back to `sparkles`. More than ten candidate
sections are capped by merging the overflow into a final text section. Builder
wrapper styling and commerce widget bindings cannot be represented and are not
copied; classic `content` always remains as the fallback.

For each post the data migration writes both Advanced Description halves,
clears the Builder flag and only then deletes the landing, its blocks and its
descriptions in the same transaction. Existing non-empty Advanced Description
is never overwritten. Orphan post-owned landings are deleted too, so the next
migration (`20261126_remove_blog_builder_columns.sql`) can safely drop
`oc_landing.post_id`, its index and `oc_blog_post.use_builder`. A failed write
rolls back and leaves the source landing intact; the runner records the data
migration marker only after success. The drop SQL also checks for that marker and
fails closed, so an older runner that only applies `.sql` files cannot remove
the legacy columns before conversion. Converted posts are re-indexed into
Manticore on a best-effort basis.

### Demo coverage

The demo enables Advanced Description on **22 of 89 products** (~25%),
including every **Top Pick** (5001 iPhone, 5006 MacBook, 5023 Ultraboost,
5077 Anker receiver), **9 of 36 categories** and **3 of 13 manufacturers**.
Migration `docker/mysql/migrations/20261125_demo_advanced_description.sql`
writes both storage halves through `Sections::normalizeDocument()`, fills all
three languages and uses the six preset compositions with images from
`upload/image/catalog/demo/demo-seed/`. It only touches rows with an empty
composition, so re-running it never overwrites an operator's edits.

Migration `docker/mysql/migrations/20261125_demo_blog_advanced_description.sql`
adds the second article (post 3) with all six section types and translated copy
in all three languages. Together with the converted former Builder article
(post 1), **2 of 7 demo posts (~29%, the closest whole-article match to 25%)**
use the composer. Existing non-empty compositions are never overwritten.

### Verification

`tools/tests/cases/advanced_description.php` guards the migration, demo
limits/security, editor round-trip, language fallback, save resolution, the
product/manufacturer column collision, catalog form/storefront integrations,
blog editor labels and locale parity. `tools/tests/cases/blog_post_landing.php`
guards the Builder converter, transactional data migration, blog CRUD/copy,
storefront/search/API integration and the complete removal of the post-owner
Landing Page Builder protocol.

Manual checks:

1. Enable Advanced Description on a product with classic copy → the description
   pane shows the converted text section; search/card snippets still use the
   classic copy.
2. The six template cards are visible immediately, two per row. Apply each one
   (the grid then collapses into the **Templates** button in the bottom row),
   add/remove/reorder sections and rows, pick images, fill the inline language
   fields and save
   → the storefront shows the same composition. Applying to an empty
   description needs no confirmation; replacing existing sections does. The
   **Show classic description** button reveals all translated Description fields;
   they can be edited and saved in either mode. The toolbar hint switches with
   the active mode.
   Rich text and translated row fields are edited inline for every language
   without rebuilding the section list; shared images and structure stay unchanged.
3. Leave a translated field empty → the storefront falls back to the default
   language; fill it → the translation wins.
4. Switch the mode off → classic copy returns; switch it on again → sections
   are still there.
5. Repeat on a category and manufacturer; entities left in classic mode are
   unchanged.
6. Edit a blog post: classic content or a non-empty Advanced Description is
   required. The article keeps its hero/image/meta/recommendations/comments;
   only the body switches to sections. Autosave persists both modes.
7. Copy each entity → the copy owns its description; delete it → no orphaned
   data remains.
8. On a staging DB with a backup, run `make migrate` twice: old Builder posts
   are converted once, post-owned landings and legacy columns disappear, and
   Information Page Builder / standalone Landing Pages still work.

## 25. Currencies and Exchange Rates

The store's base currency is `config_currency` (System → Settings → Local).
`oc_currency.value` is the OpenCart internal factor: **units of that currency
per 1 unit of the base currency**. `Cart\Currency::format()` multiplies base
amounts by it, so the base currency itself must always have `value = 1`.
The admin list/form invert the factor and show the human-readable rate
(*units of the base currency per 1 unit of this currency*) in both directions,
so rates entered by an operator and rates shown after a save agree.

Rate updates go through the configured engine (`config_currency_engine`,
currently ECB + NBU for UAH) and are written inside
`ModelExtensionCurrencyEcb::refresh()` relative to the **current** base
currency. Three refresh paths exist:

* automatic (dashboard/CLI scheduler, `config_currency_auto`) — skips the fetch
  when the base currency row was modified in the last hour
  (`isRecentlyModified()`);
* on save (adding or editing a currency in Localisation → Currencies) — when
  `config_currency_auto` is enabled, `ModelLocalisationCurrency` triggers a
  full recalculation with `force = true`, so the just-saved `date_modified`
  cannot suppress it. Saving a currency with rate `1` also switches
  `config_currency` to it **before** the fetch, so the engine expresses all
  rates relative to the new base instead of overwriting the entered `1`. A
  failed fetch rolls the switch back. With automatic updates disabled neither
  the base nor any rates are touched and the entered rate is kept. The form
  shows this rule under the **Rate** field;
* manual (Localisation → Currencies → **Update rates**) — passes `force = true`
  through `ModelLocalisationCurrency::refresh()`, so it always fetches and
  recalculates, even immediately after saving the base currency with rate `1`.
  A failed fetch is reported as an error instead of a success message.

Changing the base currency selects a different unit for numeric product
amounts; it does **not** re-denominate stored prices or order history. Prices
whose product has an explicit `currency_id` are normalised with
`Cart\Currency::convertProductPrice()`; base-currency amounts are expected to
already be in the configured base currency. Refresh the rates after switching
the base currency so every non-base row is expressed relative to it - with
automatic updates enabled, simply save that currency with rate `1`; otherwise
switch it in System → Settings → Local and run the refresh manually.

`tools/tests/cases/currency_refresh.php` guards the cooldown and the forced
manual path.

---

## 26. Invoices & Revisions

An invoice is a **demand for payment**: once it has been issued its printed
content must not change under the buyer. DockerCart therefore versions invoices
instead of overwriting them.

### Data model

Every order document lives in `oc_order_document`, one row per revision:

| Column | Meaning |
| --- | --- |
| `order_id`, `document_type` | `invoice` today; the unique key is `(order_id, document_type, revision)` |
| `revision` | `1` for the first invoice, `2`, `3`, … for reissues |
| `invoice_no` | the visible number of **this** revision (`DC-2`, `DC-2/2`, …) |
| `content_hash` | fingerprint of the printed content when the revision was issued |
| `storage_key` | the rendered PDF in `storage/documents/invoices/` |
| `public_token` | per-revision token behind the QR code / public link |
| `render_version` | cached-render marker; a code change re-renders the same revision |

`oc_order.invoice_no` / `invoice_prefix` still hold the **base** number
(`DC-2`). `Dockercart\Invoice\Revision::number($base, $revision)` appends
`/<revision>` for reissues; the first revision keeps the plain base number.

### When a new revision is issued

Issuing is **lazy**: opening/downloading the invoice (`sale/order_detail/invoice`)
compares the current order with the stored `content_hash` and, when they differ,
inserts revision N+1 before rendering. Ten edits followed by one open produce
one new revision, not ten PDFs.

The fingerprint (`ModelSaleOrder::getInvoiceFingerprint()`, hashed by
`Dockercart\Invoice\Revision::fingerprint()`) covers everything the PDF prints:

* customer name, email, phone and both addresses;
* payment/shipping code + method, tracking number, comment, currency;
* line items with their option snapshots (name, model, quantity, price, tax, total);
* total rows (code, title, value) — so discounts, coupons and shipping changes count.

It deliberately **excludes** order status, payments/paid amount, notes and the
seller/branding settings (`config_seller_*`, bank details, logo, signature), so
a status change or a settings edit never reissues issued invoices.

A row created before this feature has no `content_hash`; the first open adopts
it (stamps the fingerprint and the base number) instead of issuing `/2` for
every historical order. An issued revision is immutable: it is only ever
re-rendered while the order still carries the content it was issued for,
otherwise the stored PDF is served as-is.

### Where revisions are visible

* **Admin order page** (`sale/order_detail`): the invoice button shows the
  current number; with more than one revision a dropdown lists the archive
  (number, issue date, `current` badge). When the order changed after the last
  issue the button carries an "outdated" hint — the next open issues the new
  revision. `sale/order_detail/invoice&revision=N` opens a specific revision,
  `sale/order_detail/invoice` resolves/creates the current one.
* **Order list** (`sale/order`): shows the current revision number.
* **Customer account** (`account/order/info`): current invoice plus the archive
  links; only revisions whose PDF exists are listed.
* **Public link / QR** (`account/order/public_invoice?token=…`): the token
  belongs to one revision, so a link sent with `DC-2` keeps opening `DC-2`
  after `DC-2/2` exists.

### Adding or changing an invoice field

If a new value ends up in `sale/order_invoice.twig`, add it to
`ModelSaleOrder::getInvoiceFingerprint()` as well — otherwise editing that value
will not reissue the invoice. Then extend
`tools/tests/cases/invoice_revision.php`, which guards the numbering and the
fingerprint's sensitivity (and its indifference to payments/status/settings).

---

## 27. Product Page: Payment & Shipping Methods

The product page lists the payment and shipping methods a customer can use for
**that** product. The list is the store's facts and nothing else: the theme ships
no editable marketing cards for the product page, so the methods card is the
last block before the messenger contact buttons.

### Where the list comes from

`ModelCatalogProductMethod` (`catalog/model/catalog/product_method.php`) is the
only product-specific piece. It asks the checkout for the methods — the same
`ModelCheckoutDockercartCheckout::getPaymentMethods()/getShippingMethods()` the
checkout page uses — and applies two product rules:

| Product state | Effect |
| --- | --- |
| `oc_product.digital = 1` (digital goods, services, gift cards) | the shipping extensions are not queried at all; the group is simply absent |
| `oc_product.no_online_payment = 1` | methods that take the money online are dropped |
| otherwise | every method the checkout would offer |

A payment method declares its own nature through the `is_online` flag: a method
that carries it decides for itself (Extensions → Payments → DockerCart
Universal → *Online payment* is one such module), anything else is a gateway
and therefore always online. No extension is named for that rule.

**No extension is hard-coded.** There is no SQL against an extension's tables
in this path and no extension-code switch: adding a payment or shipping
extension needs no change here, exactly like the checkout. Payment and shipping
are fully contract-based:

- a grouped payment extension publishes its checkout methods with the optional
  public `getCheckoutMethods(int $language_id = 0): array` on its **admin**
  payment model (`upload/admin/model/extension/payment/<code>.php`), read once
  through `Dockercart\PaymentMethods`
  (`upload/system/library/dockercart/payment_methods.php`) — the same list feeds
  the order editor, the display overrides and the order localizer. A model
  without the hook is one row with its `heading_title`;
- a payment method's stock hold window travels in its `quote[]` entry as
  `reserve_minutes` (see §16 *Checkout & orders*);
- a payment method's online/offline nature is the `is_online` quote key above;
- a grouped shipping extension publishes its quotes with the optional public
  `getCheckoutQuotes(int $language_id = 0): array` on its **admin** shipping
  model, read through `Dockercart\ShippingMethods`
  (`upload/system/library/dockercart/shipping_methods.php`); the same list
  feeds the order editor, the display overrides and the order localizer, and
  `getQuoteForOrder(array $order_info, float $subtotal, float $weight)` lets the
  order editor recalculate the shipping line (§14 *Order Flow*). The quote
  `code` is the full checkout code `<extension>.<quote key>` (the tail must
  match the `quote[]` array key), because the override document and
  `oc_order.shipping_code` both store it.

A grouped gateway (one acquirer split into Card / Apple Pay / Google Pay /
installments) therefore gets its own order-editor rows, per-method override
names and per-method hold windows **without a core change**, and a grouped
courier (Standard / Express / pickup points) gets its own shipping rows,
per-quote override names and a working quote recalculation the same way. The
address handed to the extensions is the visitor's session address, or the store's own country
with "any zone" for a guest who has not entered one; the order total is the
price the page shows (a free product is passed as the smallest billable amount
so the checkout model does not recompute the whole total pipeline on every
product view).

### Custom method names (checkout overrides)

Extensions → Modules → DockerCart Checkout → *Method Overrides* renames what the
store offers without touching the extension or its translation files. The rules
live in `Dockercart\Checkout\MethodOverride`
(`upload/system/library/dockercart/checkout/method_override.php`), the checkout
page and `ModelCheckoutDockercartCheckout` both call it, and the product page
reads that model — so the product block and the checkout cannot print different
names:

| Setting | Key | Renames |
| --- | --- | --- |
| `module_dockercart_checkout_shipping_override` | full sub-method code (`example_gateway.example_gateway_4`) | one shipping quote |
| `module_dockercart_checkout_payment_override` | full checkout method code (`example_gateway.applePay`, `paypal_express`), then the extension code (`example_gateway`) as fallback | one payment method; the fallback renames every method of that extension that has no override of its own |

A full-code payment override wins; a document that only has the extension key
keeps renaming all of the extension's methods, so an existing store does not
change after the upgrade. The admin form (Extensions → Modules → DockerCart
Checkout) lists one row per checkout method **and** one row per extension, so
the operator can rename a single method or all of them at once.

An override applies only while its *Override Enabled* toggle is on **and** the
field for the visitor's session language is non-empty: an empty field keeps the
extension's own name, an untranslated language falls back to the raw title, and
an override only in another language changes nothing for this visitor. The
pre-multilingual plain-string form (`"title": "…"`) still works as a fallback
for every language. The description is applied the same way; the shipping
`fields` part of the same document is address-form visibility, not a name.

Do not re-implement the rules in a controller — the checkout carried its own
copy once, which is exactly how the product page kept printing the raw titles.
`tools/tests/cases/checkout_method_overrides.php` guards the resolution, both
key levels, the legacy format and the product-page wiring (it fails when a
second implementation reappears in the checkout controller).

### Rendering

`ControllerProductProduct::index()` publishes `payment_methods` and
`shipping_methods` (code + title) plus the two labels `text_payment_methods`,
`text_shipping_methods` (all three catalog locales). The block is
`#dc-product-methods` in `product/product.twig`, under the buy button: a `<dl>`
with one row per group, an icon tile, a bold label and the method titles joined
into one quiet line. The rows are information, not controls — no `.option-btn`
(that class is the clickable product option), no hover state. A digital product
has no shipping group at all, not a placeholder line.

Directly below (independent of whether any methods exist) `product.twig` renders
the messenger contact buttons (`messenger_links` + `messenger_fab_status`). There
is no separate feature-card block any more: the old theme-settings *Features* tab
(`dockercart_theme_product_features` / `_category_features` /
`_quickview_features`) was removed, and the `oc_setting` rows went with it.

The product row reaches the controller through
`ModelCatalogProduct::normalizeProductRow()`, which exposes `digital` and
`no_online_payment`; the `product.get.v*` cache key was bumped when they were
added, so cached rows cannot miss them.

### Cost

Measured on the demo store (universal payment + universal shipping + pickup
enabled, 40 requests per variant):

| | per product view |
| --- | --- |
| queries, block off | 414 |
| queries, block on | 418 (**+4**) |
| median TTFB, block off | 126.2 ms |
| median TTFB, block on | 126.7 ms (+0.5 ms, i.e. noise) |

The four queries are one `oc_extension` list per type plus one query per enabled
universal module; the shipping extensions' own work (pickup quotes, cart load)
mostly hits data the page has already loaded. A zero product price is passed as
the smallest billable amount, otherwise the checkout model would recompute the
whole total pipeline (coupons, taxes, shipping quotes — ~19 queries) on every
view of a free item.

No cache: the answer depends on the session address, the cart (pickup quotes)
and the order total, so a cache would either thrash or serve stale methods after
a settings change, and +4 of ~418 queries does not pay for that. If a store with
many warehouses turns pickup on, measure again before adding one.

### Verification

`tools/tests/cases/product_methods.php` guards the product rules (digital flag,
online flag, price/special as total, address fallback), the pass-through to the
checkout model, the "no hard-coded extension tables" rule, the template anchors
(including the no-hover/no-bold rule) and the three locales.
`tools/tests/cases/checkout_method_overrides.php` guards the custom method names
(§ above). End-to-end: open a digital product (`digital = 1`, no shipping group), one
with `no_online_payment = 1` (online methods gone), and rename a quote in the
checkout module — the product page and the checkout must print the same name in
the current language.

## 28. Compare with Similar Products (product page)

The product page carries a comparison table: the viewed product in an accented
first column and 2–3 similar products from the same category next to it. The
whole table scrolls horizontally — the first column is **not** pinned (only the
comparison page pins its label column), so on a phone every column stays
reachable. Rows are price, availability, rating and the product characteristics,
ordered so the viewed product's advantages come first. Everything is
precomputed by the scheduler — a page hit renders already-parsed, already-ordered
rows.

### Visibility: module master switch + per-category tri-state

| Switch | Where | Effect |
| --- | --- | --- |
| `module_dockercart_compare_status` | Extensions → Modules → *Compare with similar products* | global gate; `0` hides the block everywhere |
| `oc_category.compare_block` | category form, *Compare with similar* | `inherit` \| `on` \| `off` |

`oc_category.compare_block` defaults to `inherit` for every existing category. A
product is resolved through its primary category (`main_category_id`, else the
lowest `product_to_category` row) and the ancestor chain in `oc_category_path`:
the **deepest** explicit `on`/`off` wins, an all-`inherit` chain resolves to
"shown" (the master switch is already the global gate). So one root category set
to `off` silences its whole subtree, and one leaf set to `on` brings only that
leaf back. A product without a category never shows the block.

`Dockercart\Catalog\CompareVisibility` holds the rules (pure, unit-tested);
`ModelCatalogCategory::getProductCompareVisibility()` does the two indexed reads
(primary category + chain).

### Similarity index (scheduler)

`oc_dockercart_product_similarity` — top 12 scored pairs per product:

```
score = 0.40·spec + 0.20·price + 0.10·category + 0.10·brand
      + 0.15·views + 0.05·orders  + 0.10 (in stock) | −0.15 (out of stock)
      + 0.30 (manual `oc_product_similar` pair),  clamped to 0..1
```

* `spec` — Jaccard over distinct `(attribute_id, lower(trim(text)))` pairs in the
  store's default language: "same characteristics", not "same words in the
  description". The language id is resolved from `config_language` → `oc_language`
  (`Similarity::specLanguageId()`), never from the request's `config_language_id`
  and never hard-coded: the worker used to force language `1`, and a store whose
  languages are 2/3 got an empty `dc_sim_attr`, `spec_total = 0` and a dead 0.40
  spec weight on every pair.
* `price` — `1 − |ln(price_a / price_b)| / ln 3`, prices normalised to the store
  base currency (`oc_product.currency_id` → `oc_currency.value`), so a
  multi-currency catalogue does not skew the corridor.
* `category` — Jaccard of the products' category sets.
* `brand` — same `manufacturer_id`.
* `views` / `orders` — cosine over `oc_dockercart_viewed_product` (per
  customer/session viewer) and `oc_order_product` (per order). Co-view signals
  only use the last `Similarity::VIEW_WINDOW_DAYS` (90) days — a session from
  last year says nothing about today's substitutes. The same window is the
  retention of the raw view log: the worker deletes older rows in
  `VIEW_PRUNE_CHUNK`-sized `DELETE`s before it builds `dc_sim_viewer` (nothing
  else pruned that table, so abandoned guest sessions grew it into hundreds of
  thousands of rows and one 1000-product batch took ~20 minutes).

Candidates come from a **per-category pool**: `dc_sim_cat_top` keeps the 300
most-viewed products of every category (ranked by the same key the pair query
uses), and each product's candidates are the union of its categories' pools,
re-ranked and capped at `CANDIDATES` (300) per product. That is the same set the
old "join the whole category with itself" query produced — a product outside the
top-K of every one of its categories cannot be in the global top-K of their union
— but the join is `O(category × K)` instead of `O(category²)`: a category holding
the whole catalogue used to cost `10⁹`–`10¹⁰` rows. Measured on a synthetic 100k
catalogue with an "all products" root category: **19 minutes for one 1000-product
batch became 0.8 s**, and a full sweep is ~12 s per batch (~20 min for 100k
products) instead of ~32 hours.

Products are scored in `Similarity::BATCH`-sized (1000) **product** batches, not
one batch per category: no statement ever carries a list of the whole catalogue
(`max_allowed_packet`), a product is never scored twice for being in several
categories, and the per-batch staging tables stay small. Two details make those
batches cheap and must not be "simplified" back:

* the staging tables are **truncated**, not deleted (a temporary InnoDB table keeps
  the space a `DELETE` freed — 100 batches of 300k rows grew `ibtmp1` into
  gigabytes), and
* every staging join starts with `SELECT STRAIGHT_JOIN … FROM dc_sim_pairs`:
  the optimizer has no statistics for temporary tables, so without the hint it
  starts from `oc_product_to_category` (197k rows at 100k products) and probes
  the pair table once per row — 41 s/batch instead of ~12 s, with occasional
  plan flips that took one batch from 12 s to 47 minutes.

Spec overlap is computed from **normalised fingerprints** (`dc_sim_attr`: one row
per product × attribute, `CRC32(attribute_id | lower(trim(text)))`) instead of
joining `oc_product_attribute.text` (MEDIUMTEXT) for every candidate pair and
de-duplicating it with `COUNT(DISTINCT CONCAT(...))` — a temp table and a sort per
pair group that was ~40% of a run. One row per (product, attribute) is guaranteed
by that table's primary key, so the shared count is a plain `COUNT(*)` and the
join is index-only. A CRC32 collision only ever adds one shared attribute to one
pair of one attribute — the score is a ranking heuristic, not a checksum.

Pairs below `0.30` are not stored. At the end of a **completed** full sweep the
worker deletes what that sweep did not refresh — rows whose `similar_id` vanished
from the catalogue, products that are no longer visible, and leftovers from an
interrupted run — **never at the start**: deleting them up front meant that a
rebuild which died half-way (a killed CLI run, a request timeout) left the
storefront without prepared payloads until the next successful run. The bound is
the sweep's own start, not a fixed day window (`CLEANUP_DAYS` is only the fallback):
a 300k sweep spans several nightly runs, and a two-day window would delete the
products of the first night. An **incremental** run never sweeps: it refreshed a
handful of products and would delete every row it did not touch.

**Run modes.** `full` walks the whole visible catalogue, `incremental` only the
products whose `oc_product.date_modified` moved since the previous run (that
column is bumped by the product form, the warehouse on every stock move and the
admin REST API, so edits, restocks and new products are all covered without a
dirty queue), `product` re-scores one product from the admin panel. `auto` — what
the scheduler uses — is incremental, with a forced full sweep whenever the last
full run is older than `Similarity::FULL_REBUILD_DAYS` (7) or `invalidate()` set
the `dockercart_compare_needs_full` marker (a shape change, an attribute rule or
a category switch dropped the payloads, and only a full sweep refills them).
Behaviour signals of *unchanged* products drift between sweeps; that is the
trade-off that keeps a 300k catalogue inside the scheduler's worker timeout.

**A sweep is resumable.** Every run works batch by batch, writes the pairs and
the payloads of that batch, and saves its cursor (`dockercart_compare_state_full`
/ `..._state_incremental`: cursor, sweep size, item counters, payload-settings
fingerprint). When `Similarity::RUN_BUDGET` (30 min, `--budget=` on the CLI) is
spent, the run stops *between* batches and reports `incomplete`; the next run —
the next nightly task, a *Rebuild now* click — picks up after the cursor and the
rest of the catalogue is processed then. The state is discarded when the sweep
completes (only then `last_full`, the cleanup and the last-run card are written),
when the payload shape changed (fingerprint mismatch → the sweep starts over), or
when `Similarity::SCORE_VERSION` changed (the scoring recipe itself — this release
bumps it, so a cursor saved by the old hard-coded-language / unbounded-view code
is not resumed with half-old pairs).
A 300k catalogue finishes over two runs instead of being killed mid-sweep and
starting from zero every night.

**Every finished invocation is recorded, complete or not.** `recordRun()` writes
`dockercart_compare_last_run` only when a sweep completed (it feeds the counters
and the incremental `since` window). A second record —
`dockercart_compare_last_attempt` — is written in the worker's `finally`, so a run
stopped by `RUN_BUDGET`, or killed mid-statement ("MySQL server has gone away"),
still leaves `date`, `mode`, `incomplete`, `done`/`total` and the error. The
admin card's *Last rebuild* line reads the attempt (with an "unfinished" note),
never `MAX(oc_dockercart_product_compare.date_modified)`: that is the write time
of a *payload* from a partial pass, which made the card look fresh after an
interrupted sweep and fall back to "never" after `invalidate()`.

**One run at a time.** The worker takes a lock in `oc_setting`
(`dockercart_compare_run_lock`: mode, stage, progress, heartbeat, ownership
token) and refreshes it after every batch *and* between `Similarity::SCORE_CHUNK`
(250) sub-batches — the co-view join of one 1000-product batch can exceed
`LOCK_TTL`, and a live worker whose lock looked dead is how two sweeps ended up
fighting over the same index. A second run — scheduler plus the panel button, or
two nights overlapping — exits with `skipped: locked`; a lock whose heartbeat is
older than `Similarity::LOCK_TTL` (15 min) is dead and is stolen, so a killed
worker never blocks the index forever. The heartbeat (not the PID) is what is
checked: the scheduler, the web panel and a CLI rebuild run in different
containers. The token makes ownership explicit: `setProgress()`, the heartbeat
and `releaseLock()` only touch the lock row carrying this process's token, so a
worker that was superseded cannot overwrite the new owner's progress or delete
its lock on the way out.

**Weights, bonuses and caps are constants** in `Dockercart\Catalog\Similarity`
(`WEIGHTS`, `CANDIDATES`, `TOP_N`, `MIN_STORE_SCORE`, `STALE_DAYS`, `CLEANUP_DAYS`,
`BATCH`, `SCORE_CHUNK`, `PAYLOAD_CHUNK`, `INSERT_CHUNK`, `FULL_REBUILD_DAYS`,
`RUN_BUDGET`, `SCORE_VERSION`, `SYNC_LIMIT`, `LOCK_TTL`, `VIEW_WINDOW_DAYS`,
`VIEW_PRUNE_CHUNK`) — the same "one place, testable" style as
`Webhook\Delivery::limits()`.

### Prepared payload (no N+1 on the page)

`oc_dockercart_product_compare` holds one JSON payload per product **per
language**: `{columns: [ids], rows: [{label, cells: [{text, best, state, delta}]}],
visible, hidden_count, counts}`. `Dockercart\Catalog\Comparison` builds it
(value parsing, unit canonicalisation, direction dictionary, ordering, best-cell
flags) and the worker calls it — **not** the storefront.

The payload deliberately contains **no prices and no availability**: those are
added at render time from the product rows the page has already loaded, so
specials, customer-group prices and the session currency stay correct without
re-indexing. It carries two freshness stamps. `owner_modified_raw` is the
`date_modified` string the worker saw when it built the block (and
`owner_modified` its unix stamp, kept for payloads written by an older build):
the controller compares the **raw string** with the product's current
`date_modified` (`ControllerProductProduct::payloadMatchesProduct()`) and falls
back to a live build on a mismatch, so an edited product never shows the previous
specs (and a product whose attributes were removed between two runs stops showing
the block immediately instead of at the next nightly rebuild). The raw value is
the authority on purpose — comparing epochs derived on two sides
(`UNIX_TIMESTAMP()` in SQL vs `strtotime()` in PHP) silently mismatches whenever
the database and the web container disagree about the time zone, and the only
symptom would be a permanent fallback to the live build. `settings` is a
fingerprint of the payload-shaping settings (columns / visible rows / minimum
score) from `Similarity::payloadSettings()`, shared by the worker, the storefront
fallback and the cache guard — a payload built for a different shape is
discarded, because its cells are positional.

The block cache is read **before** those checks, and an admin product save cannot
clear it (`cache->delete('product')` globs `cache.product.*`, not
`cache.compare.block.*`). The product's own `date_modified` is therefore part of
the cache key (`.m<stamp>`): an edited product gets a fresh key, the old entry
expires on its own, and the freshness guarantee above holds with the block cache
on as well.

Saving the module form therefore invalidates the prepared payloads when one of
those three settings changed (`Similarity::invalidate()` drops the table and bumps
the index stamp). The block keeps working through the live build until the next
scheduled run refills the table; the *Rebuild index now* button does it
immediately.

Row order inside a payload: viewed-product wins (largest relative gain first) →
rows it ties → rows with no declared direction ("differs") → rows identical in
every column → rows where it is behind (smallest deficit first). A win is never
invented: `best` marks the actually best value and frequently belongs to a
competitor; losses are still emitted, just moved to the bottom and behind
*Show all differences*. `Comparison::MIN_SPEC_ROWS` (2) means a product with
nothing to compare (no attributes, or only identity ones like Brand/Model) gets
no block at all.

Rows come from the viewed product's attributes **and from the competitors'**.
Building them from the viewed product alone made the most valuable kind of
difference invisible: a rival's exclusive feature ("NFC: Yes") never reached the
table, although the opposite ("we have it, they don't", `state: missing`) was
already a win for us. Such a row (`buildMissingRow()`) carries an empty own cell
(`state: missing`, never `best`, `delta: 0`), rates the competitors against each
other with the same engine, and lands in the "behind" bucket — `worse` when a
direction is known, `differs` when it is not, so a neutral attribute still cannot
claim a winner. This is also how a product with only identity attributes can
still get a block: the rivals' rows carry it over the `MIN_SPEC_ROWS` floor.

Direction comes from a multilingual keyword dictionary (`direction()`), units are
canonicalised (`normalizeUnit()`: `місяців`/`months` → `month`, `ГБ`/`GB` → `gb`,
`мАг` → `mah`, `2556x1179` → pixel count, `~1.5 h` / `до 23 год` keep their
qualifier). Without that, `12 місяців` and `24 місяці` would look incomparable.

**Units are compared by family, not by string.** `Dockercart\Catalog\UnitCatalog`
maps every canonical unit to a family and a factor to that family's base unit
(`mb`/`gb`/`tb` → `bytes`, `w`/`kw` → `power`, `mg`/`g`/`kg` → `mass`,
`ml`/`l` → `volume`, `mm`/`cm`/`in` → `length`, `s`/`min`/`h` → `duration`,
`month`/`year` → `warranty`, `hz…ghz` → `frequency`, `mah` stays on its own),
and `Comparison::magnitude()` converts a parsed scalar into `{family, value}`.
Two cells are comparable when their families match, so `512 ГБ` and `1 ТБ SSD`
are 512 and 1024, and `1 рік` equals `12 місяців`.

The catalogue is **editable in the module panel** — Extensions → *Compare with
similar products* → **Units of measurement**. The table has one row per unit:
`unit_code` (language-independent technical id, e.g. `gb`), family, factor to the
family base unit, and a comma-separated synonym list. Rows can be **added**
(«Add unit»), renamed in place (rows are keyed by `unit_id`, so a rename never
leaves the old code behind), switched off (`status = 0` — the row stays in the
table, so it can be switched back on) and **deleted** (trash icon posts
`delete=1`; a row that was never saved is simply dropped client-side). «Restore
presets» reinstates the factory catalogue. A blank code is skipped, so a
half-filled new row never saves garbage, and `factor` accepts a comma decimal
separator (`0,5`) because `(float)'0,5'` would otherwise be `0` and the row
would be dropped silently.

Families are a **code vocabulary** (`UnitCatalog::FAMILIES`) but a **localised
label** in the panel: the select renders `text_unit_family_<code>` from the admin
language file and posts the code, so a translated admin never sees an English
word. The last option (`__custom` + `family_code_custom`) lets an operator add a
family this build does not know yet; an unknown code already stored in a row is
kept as an option too, so a save cannot silently drop it.

Presets are seeded by the idempotent `20261207_compare_unit_catalog.sql` +
same-name PHP data migration (`INSERT IGNORE`) and are identical to the former
PHP constants; `Comparison` falls back to `UnitCatalog::defaults()` when no
catalogue is passed, so pure tests stay pure. `UnitCatalog::load($db)` drops
disabled rows but falls back to the presets only when the table is **completely
empty** (never seeded) — switching every unit off means no conversions, not a
silent resurrection. `allRows()` is the unfiltered read the admin table uses.

The worker, the storefront live fallback and the page-enrichment event each load
`UnitCatalog::load($db)` **once** per run and pass it into `buildPayload()` /
`rateCells()`. Saving units or restoring presets calls `invalidate()` — payloads
carry computed best/delta values and must be rebuilt. Unknown units still stay in
their own family; the admin panel never guesses a conversion.

Before that, a value in another unit was not comparable at all: it fell into
`differs`, the extremum was computed over the remaining cells only, and the
viewed product's smaller value could be flagged `best` (the reported
"512 ГБ ⭐ next to 1 ТБ" bug). The displayed text is never rewritten — only
`best`/`state`/`delta` change.

### Per-attribute rules (admin)

The dictionary is only a default. `oc_attribute.compare_direction` holds the
owner's decision, `Dockercart\Catalog\AttributeRules` is the only writer:

| Value | Meaning |
| --- | --- |
| `auto` | use the name dictionary (default — an untouched attribute behaves as before) |
| `higher` | больше — лучше (capacity, warranty, battery life …) |
| `lower` | меньше — лучше (weight, noise, charging time …) |
| `neutral` | show the row, never claim a winner |
| `hide` | do not show the row at all |

Two editors, one column: the **Attributes panel on the module page**
(Extensions → Modules → *Compare with similar products*) lists every attribute
with its group, how many products use it, a five-option select and a hint showing
what `auto` resolves to *right now*; filters (name / group / "used only") are
client-side, and two bulk actions apply a value to the selected rows or to every
row currently found. The second editor is the field on
**Catalog → Attributes → Edit**, so a rule can be set where the attribute is
created. `copyAttribute()` copies the rule with the name.

The rules are passed to `Comparison::buildPayload()` as the 5th argument
(`[attribute_id => rule]`), loaded once per index run
(`AttributeRules::load()`) and once per live page build — never per product, so
the page cost table below does not change. `hide` affects the **table only**:
similarity scoring still uses every attribute, because hiding a row must not
change which products are offered as substitutes.

Saving a rule drops the prepared payloads and bumps the index stamp
(`ModelExtensionModuleDockercartCompare::saveAttributeRules()` →
`invalidate()`; the attribute form does the same only when the value actually
changed). The storefront therefore falls back to the live build — which reads the
rules from the database, so the new table is already correct — and the worker (or
*Rebuild index now*) refills the fast path. A rule changed directly in SQL is
picked up by the next scheduled run.

### Bulk editing: CSV import / export

Both panels carry **Export CSV** / **Import CSV** buttons. Row-by-row editing is
fine for a dozen units and hopeless for the 300+ attributes of a real catalogue,
so the intended workflow is *export → fill the column in a spreadsheet → import
back*. The whole format lives in `Dockercart\Catalog\CompareCsv` (pure, no DB) —
the controller only moves rows between the database and a file.

| File | Columns | Key on import |
| --- | --- | --- |
| `compare-attributes-*.csv` | `attribute_id, attribute, group, direction` | `attribute_id` |
| `compare-units-*.csv` | `unit_code, family_code, factor, synonyms, status, sort_order` | `unit_code` |

* **Files are UTF-8 with BOM** so Excel opens Cyrillic correctly. Importing a
  non-UTF-8 file (a plain *CSV* saved by a Windows Excel) fails with the line
  number instead of creating garbage codes — save as *CSV UTF-8*.
* **The attributes file only carries rules.** `attribute`/`group` are context for
  the human editing the file and are ignored on import; nothing here creates an
  attribute (that is Catalog → Attributes). An `attribute_id` that does not exist
  is reported, never created.
* **Units are an upsert on `unit_code`**: an existing unit is updated (family,
  factor, synonyms, status, sort order), a missing one is created — the same
  `insertUnitRow()` the factory presets use, so the import cannot produce a
  duplicate or a second spelling of one code. A blank `status`/`sort_order`
  column means active/0, so a hand-written three-column file still imports.
* **Import is all-or-nothing.** Every row is validated first; one bad cell means
  nothing is written and every problem is listed as `Line N: <reason>`, so a
  single round trip fixes a whole table. This mirrors the warehouse stock import.
* **Rules are parsed strictly.** `direction` accepts the five stored values plus
  the form aliases (`bigger`, `smaller`, `off`, `default`, …); a typo such as
  `higerr` is an error rather than a silent `auto` — the form POST may fall back
  to `auto`, an import must not un-hide a row the operator hid on purpose
  (`AttributeRules::parse()` vs `normalize()`).
* **Header spellings are forgiving**: case, BOM, `attribute id` vs
  `attribute_id`, `rule` for `direction`, and the Ukrainian/Russian column names
  are all recognised. A duplicated column keeps the first one.
* Caps: 4 MB and 20 000 rows per file. Limits are constants in `CompareCsv`.
* Both imports need the `modify` permission on the module route, both exports
  `access`. A successful import invalidates the prepared payloads exactly like a
  manual save (`saveAttributeRules()` only when a rule actually changed,
  `importUnits()` once for the file), so the storefront is never served a table
  built from the old rules or factors.

### Cost on the product page

| Path | Queries |
| --- | --- |
| `config_product_cache_status = 1`, payload present | 1 (the category visibility read) + a cache hit; one payload read on a miss |
| `config_product_cache_status = 0`, payload present | 2 (`oc_dockercart_product_compare`, one bulk product read) |
| payload missing/stale (new product, truncated index) | 3–4, then the worker refreshes it |

The block cache is gated by the admin product cache (`config_product_cache_status`)
and keyed by product, language, store, customer group, currency and the index
stamp (`dockercart_compare_index_stamp`, written by the worker) — a rebuild
invalidates every block without any key scanning. Note the stamp lives under its
own `oc_setting.code` (`dockercart_compare`): the module form saves with
`editSetting('module_dockercart_compare', …)`, which deletes the whole code first.

### Worker

`upload/bin/dockercart_similar_index.php` — scheduler task
`dockercart_similar_index`, visible in System → Scheduler and seeded **enabled,
`daily`** by the migration. The schedule is a preset (`DockercartScheduler::SCHEDULES`),
never a raw cron string: the module form offers the same select as the scheduler
page (labels from `admin/language/*/tool/dockercart_scheduler.php`) and writes the
choice into the task row via `DockercartScheduler::updateTaskSchedule()`. The
form field is `compare_schedule` — deliberately without the `module_` prefix, so
`editSetting()` cannot persist a second copy of the value in `oc_setting`:
`tbl_dockercart_scheduler_task.cron_schedule` is the only place it lives. A cron
expression set outside the UI is kept and shown as *Custom cron*:

```bash
php /var/www/html/bin/dockercart_similar_index.php              # auto: incremental, full weekly
php /var/www/html/bin/dockercart_similar_index.php --full       # forced full sweep
php /var/www/html/bin/dockercart_similar_index.php --incremental --since=2026-12-01
php /var/www/html/bin/dockercart_similar_index.php --budget=0   # ignore the 30-minute budget
php /var/www/html/bin/dockercart_similar_index.php --product=5001 --verbose
php /var/www/html/bin/dockercart_similar_index.php --language=2
```

It writes the pairs and the per-language payloads of every batch (skipping and
*deleting* payloads for products with their category switched off), then bumps
the stamp — and only when something actually changed, so an idle incremental
night does not flush every storefront block cache. The payload phase reads the
prepared pairs for a whole chunk with one `ROW_NUMBER` query (the same filter and
order as `forProduct()`) and writes the payloads in multi-row `INSERT`s: one query
per product plus one statement per product × language is what made a 300k
catalogue spend most of its time on round trips. The cleanup of stale rows runs
**last** and only when a full sweep finishes (see above). A product that produced
no payload is counted under its own reason — `no_attributes` (nothing but brand/
model/colour), `no_similar` (no pair above `min_score`), `too_few_rows` (fewer
than `Comparison::MIN_SPEC_ROWS` comparable rows) — **once per product**, not once
per (product, language): a two-language store used to report `attributes: none
4272` next to 3539 products, and the breakdown now adds up to *Without a prepared
block*. The sweep's breakdown is shown on the module page, because the three
reasons need completely different fixes.

The admin page has the same rebuild behind a button (Extensions → Modules →
*Compare with similar products*) plus the index statistics (pairs, payloads,
products, skipped, last run + mode, last full sweep, unfinished sweep, schedule).
Up to `Similarity::SYNC_LIMIT` (2000) products the button runs the rebuild inside
the request; above it — where `max_execution_time = 300` would 504 and leave a
half-written index — it starts the CLI worker detached (same `setsid`/`nohup`
pattern as the updater, log in `storage/logs/compare-index.log`) and the panel
polls `extension/module/dockercart_compare/recalc?status=1` for the lock's
progress (`12 000 / 100 000`), reloading when the run finishes. A reloaded page
resumes polling by itself, so the run survives closing the tab; a sweep that ran
out of its budget shows *Unfinished sweep* with its cursor until the next run
completes it. The line goes through the same predicate as the worker
(`Similarity::stateUsable()`: payload fingerprint + `SCORE_VERSION` + the
incremental `since` window), so a cursor that would not be resumed — e.g. one
saved before the scoring fix — is not advertised as unfinished work either.

### Storefront

`product/product.twig` includes
`product/partials/compare_similar.twig` between the attributes block and the
reviews (just above `#product-reviews`).

Column widths are fixed proportions, not `w-full` cells: the table is
`table-fixed` and the first column gets `1.5 / (1.5 + competitors)` percent while
every competitor column gets `1 / (1.5 + competitors)` — the viewed column is
exactly 1.5× a competitor column and all competitors are equal. An auto-layout
table with `w-full` cells (the obvious first attempt) hands the leftover width to
a single column and produces one giant column plus slivers.

The table has **one first column**, not two: it carries both the row label and
the viewed product's own value (`Цена: 164 426 ₴`), and its header follows the
same block order as the competitor columns — thumbnail above the name, then the
price (with the struck-through original when a special applies), then the CTA.
The viewed column is identified by its accent tint and the solid "Add to cart"
button (anchor to the buy box) instead of a badge, so the header rows line up
across the table. That button must use the product's **absolute** URL with the
fragment (`ControllerProductProduct` passes `compare_own_href`): every storefront
page carries `<base href="…/">`, so a bare `href="#product"` is resolved against
the base and navigates to the home page. `dockercart_compare_similar.js` upgrades
the click to a smooth `scrollIntoView()` on `[data-dc-scroll-to]`. Competitors keep an outlined link button. That removes the
empty corner cell a separate label column used to leave and saves a whole column
on mobile. The values themselves stay neutral; only the dynamics badges are
coloured: a positive delta (`+40%`, that cell is better) is emerald, a negative
one (`-40%`, it is behind) is rose. The viewed column now shows its own delta as
well, so «we are behind by 40%» is visible without reading the rival's badge.
The best cell keeps its green check and a winning row keeps its soft green tint.
The remaining differences sit behind *Show all differences*, and *Compare all*
**replaces** the comparison list in one request (`POST product/compare/replace`, the
viewed product first, then every column) and opens the comparison page.
`catalog/view/javascript/dockercart_compare_similar.js` only toggles the extra
rows, performs that one POST and fires `dc:compare_view` / `dc:compare_cta` for
analytics — no request on load.

The viewed column follows the selected configurable variant. `getCompareBlock()`
receives the variant id, option label and image (and the block cache key carries
the variant), the CTA keeps `variant_id`, and «Compare all» posts the viewed key
as `product_id:variant_id`; `replace()` parses and validates that suffix with the
same helpers as `add()`. Switching options on the product page calls
`window.dcRefreshCompareVariant()` from the options matrix, so the thumbnail,
price, option pill, availability and CTA change without a reload. The comparison
page already resolves those keys to variant-specific price/image/weight data.

When an option and a product attribute have the **same localised name**, the
variant's option value replaces the attribute value everywhere — no admin field,
no extra choice for the customer (`Dockercart\Catalog\VariantAttributes`). Exact
name matching is the whole contract; identity names (colour, model) are left to
`Comparison::isSkippedName()`. The widget builds one effective attribute set for
the selected variant and sends it through `Comparison::buildPayload()`, so the
best/worse verdicts are recomputed instead of merely relabelled; the block cache
is skipped for those variants. The comparison page feeds the same effective
values into both its plain and module-enriched rows. On the product page, when
such an option changes, `product/product/compareBlock` re-renders the partial and
`dcInitCompareSimilar()` re-syncs it — everything else stays a local DOM update.

**The block never binds per-element listeners.** `dockercart_compare_similar.js`
delegates the «show all differences» toggle, the CTA and «Compare all» from
`document`, and every handler reads rows, `data-compare-visible` and
`data-compare-ids` from the live DOM at click time. `dcInitCompareSimilar()` is
re-entrant but binds nothing: it only re-applies the state the block carries in
`data-compare-expanded`. This is deliberate — with per-element binding, two quick
option changes raced: both calls captured the same node, the first swap replaced
it, the second `replaceWith()` was a silent no-op on a detached node, and the
second init then added a *second* click listener to the live toggle, so one click
flipped the state twice and the button looked dead (`DOMDebugger.getEventListeners`
showed `click,click`). The product page now also guards the swap with a request
token (`window.dcCompareRequest`) so a stale `compareBlock` response cannot
replace a newer block, replaces whatever `#dc-compare` is live instead of the
captured node, and copies `data-compare-expanded` onto the fresh markup so a
variant switch does not collapse a table the visitor just opened.

Adding the columns one by one would be wrong: `product/compare/add` keeps at most
four entries and evicts the oldest (`array_shift`), so a list that already held
anything lost the *first* posted product — the viewed one — and the comparison
page showed a set the table never displayed. `ControllerProductCompare::replace()`
therefore writes the whole list atomically (`MAX_COMPARE = 8` ceiling, invalid
ids skipped, `error_not_found` when nothing survives). Columns from different
categories are not a problem: the comparison page groups them into per-category
sections (`compare_sections`, one tab per category) and renders only the
attributes those products actually share. That page deliberately speaks the
same visual language as the block: rounded white cards, tinted pinned label
column, compact rows, pill chips and Lucide icons — it is not a copy of the
block's markup (it has category tabs and more columns). There are no section
dividers, no «Product» caption in the pinned corner and no description row:
the corner is a control panel instead — an «Only differences» toggle (hides
body rows whose cells all read the same, per section, no persistence) and a
«Clear comparison» button (`POST clear_compare`, CSRF-guarded, empties every
section at once), with the best/behind legend underneath. The label column is
narrower than a product column (0.85 vs 1.0): row names are short, and a wide
label column only enlarged the empty corner the header cards leave behind.
long marketing copy made the table unreadable.

**Product images are tiles, not thumbnails.** Both surfaces render the shot in a
rounded full-bleed tile (`object-cover`, no inner padding, 96 px on a phone up to
128 px on desktop for the viewed product, 80 → 112 px for competitors): a
cropped 56 px square made the block read like a spec sheet, and a first pass with
`object-contain` + padding left a white frame around the product. Both read the
same `theme_dockercart_image_compare_*` pair through
`ControllerProductProduct::compareImageSize()` / the comparison page's
`$compare_image`, so one admin field («Comparison Image Size», theme settings)
drives them, and the block cache key carries the pair (`.i<w>x<h>`) — otherwise
a size change would keep serving the old resized URLs. The default is 224 px
(≈2× the largest tile); `20261208_compare_image_size.sql` bumps a store that is
still on the old 90 px factory default and leaves a size the operator chose.

The page controller stays module-agnostic. When `module_dockercart_compare_status`
is on, the OpenCart event `catalog/view/product/compare/before` (registered as
`dockercart_compare_page`) calls
`extension/module/dockercart_compare/eventCompareView`, which adds the same
honest best/worse verdict the product-page block gives. The rating lives in
`Dockercart\Catalog\Comparison::rateCells()` — the N-column sibling of
`buildPayload()`, reusing the same dictionary, unit families and token rules
but pivoting on the best cell instead of a viewed product. Worse cells show a
negative percentage against that best value (`-25%`), best cells get a green
check, and neutral/list rows with no strict winner only get a blue dot. Numeric
comparison includes **unitless** values: `magnitude()` reports their family as
`''` and two unitless values share it, so `Year of release 2023 | 2023 | 2024`
names 2024 the winner exactly like the product-page block does. (Requiring a
non-empty unit family here sent every unitless row into the string branch and the
page could never mark it.) Admin
rules are loaded once (`AttributeRules::all()`) and `hide` removes the row there
too. With the module off, no handler output is produced and the plain table is
rendered; the event row is registered both by `ModelExtensionModuleDockercartCompare::install()`
and by an idempotent migration for stores seeded directly.

**Columns are identified by their compare key, not by product id.** A column may
be a concrete variant (`product_id:variant_id`), and two columns may even be two
variants of the same product. The page therefore keys both the attribute
`values` and the module's rated `cells` by that key (`$key` from
`compare_sections[*]['products']`) and `compare.twig` iterates
`{% for section_key, product in section_products %}`. Keying by `product_id`
looked identical for plain products (PHP normalises `"5003"` to int) but made a
variant column's key unreachable: the lookup missed silently and the column lost
every best/delta badge.

The identity vocabulary is shared with the block: the page drops a row when
`Comparison::isSkippedName()` matches (brand, model, colour, country of origin),
so both surfaces hide the same rows — a local list here drifted once and the page
kept showing «Color» and «Country of origin» while the block hid them.

A column whose product has **no price** (per-product `oc_product.call_for_price`, or
the theme switch `dockercart_theme_call_for_price_status` treating a zero price as
"ask us") never shows `0` and never offers a cart button: the price row reads
*Цена по запросу* (`text_compare_call_for_price`) and the column's action is the
`partials/compare_cfp.twig` control — the same three variants as the product page
(`tel:` link when the store chose "call" and has a phone, the write-to-us menu when
it has channels, otherwise the request-price button that `cfp-request.js` opens as a
modal). The viewed product's own column uses it instead of the *Add to cart* anchor;
every column ends with *Подробнее*, and a competitor's control is added above it.
The comparison page follows the same rule and defines its own
`text_compare_call_for_price` in `catalog/language/*/product/compare.php`.

On the comparison page each column's actions are one bounded stack
(`<div class="mt-2 space-y-2">`): the buy control (`В корзину` when the product is
buyable, the CFP control when the price is on request) and then **always** the
*Подробнее* link, which is a sibling of the `if/elseif`, not a branch of it. The
table exists to inspect products, so the way into the product page must not
depend on whether the product happens to be in stock — a buyable column used to
have no details action at all, and the two branches used different margins
(`mt-1.5` vs `mt-2`), which misaligned neighbouring columns.
`tools/tests/cases/compare_list.php` fails if the link drifts back inside the
buy branch.

Locale keys live in `catalog/language/*/product/product.php`
(`text_compare_*`, `button_compare_buy`) and the admin strings in
`admin/language/*/extension/module/dockercart_compare.php` +
`admin/language/*/catalog/category.php` (`entry_compare_block`, `help_compare_block`,
`text_compare_block_*`) — all three locales.

### Verification

```bash
make test                                   # product_comparison, product_similarity
docker compose exec -T apache php /var/www/html/bin/dockercart_similar_index.php --verbose
```

`tools/tests/cases/product_comparison.php` guards parsing/units/direction
(including cross-unit families: `512 ГБ` vs `1 ТБ`, `1 рік` vs `12 місяців`),
honest `best` flags, ordering, the visible/hidden split, the attribute rules
(`hide`, forced direction, `neutral` beating the dictionary), JSON round-trip and
the "no attributes → no block" rule. `tools/tests/cases/compare_attribute_rules.php`
guards the rule vocabulary/normalisation and the wiring (migration, panel,
worker, live fallback). `tools/tests/cases/product_similarity.php`
guards the tri-state inheritance, the scoring guards, staleness, the cache stamp
and the migration schema.

## 29. Price Presentation (PricePresenter)

Every surface that shows a price made the same six decisions by hand: normalise
`oc_product.currency_id` to the base currency, prefer `special`, hide the price
from guests under `config_customer_price`, add tax under `config_tax`, fall back
to "call for price", and describe availability. Written out 98 times
(`$tax->calculate(...)` in 22 catalogue controllers), the copies drifted: the
landing product cards ignored `dockercart_theme_call_for_price_status` and could
advertise `0` with a cart button, and `ProductCards` converted an
already-normalised amount a second time.

They now live in **`Dockercart\Catalog\PricePresenter`**
(`upload/system/library/dockercart/catalog/price_presenter.php`):

```php
$pricing = (new \Dockercart\Catalog\PricePresenter($this->registry))->present($product);
// ['base_price', 'unit_price', 'has_special', 'discount_percent',
//  'price', 'special', 'tax_amount', 'call_for_price', 'price_hidden',
//  'stock_quantity', 'stock_state', 'buyable']
```

The rules are **pure static functions** — `hasSpecial()`, `discountPercent()`,
`isVisible()`, `callForPrice()`, `stockState()`, `isBuyable()`, `showRating()`,
`stockLabel()` — so the whole truth table is pinned by
`tools/tests/cases/price_presenter.php` without a database or a registry. Only
`present()` touches the framework, and it delegates every decision back to those
statics; a caller maps the result to its own view data and never re-implements a
rule.

### The currency contract (the trap)

`ModelCatalogProduct::normalizeProductRow()` returns `price`/`special` **already
normalised to the base currency** and still returns the raw `currency_id`.
Converting such a row again halves or doubles the price of every product stored
in another currency. So:

* a **product row** is used as it is — `present($product)` never converts it;
* an **override** (`base` / `special` in `$amounts`) is in the currency named by
  `currency_id` (default: the product's own) and *is* normalised —
  `ProductPricingCalculator` returns amounts in the product's currency;
* pass `currency_id => 0` with an override when those amounts are already base
  (that is what `getProductsByIds()` returns, so the comparison block does).

### Migrated so far

| Surface | Where |
| --- | --- |
| Comparison page columns | `catalog/controller/product/compare.php` |
| Comparison block (pinned + competitor columns, AJAX re-render) | `ControllerProductProduct::getCompareBlock()` / `compareBlock()` |
| Landing product cards | `Dockercart\Catalog\ProductCards::card()` |
| Home/landing product modules (featured, bestseller, latest, special) | `catalog/controller/extension/module/{featured,bestseller,latest,special}.php` |
| Catalogue listings (grid + second list loop, JSON-LD price) | `catalog/controller/product/{category,search,manufacturer,special,new_arrivals}.php` |
| Product page **buy box** (price, special, `you_save`, sale timer base, ex-tax line) | `ControllerProductProduct::index()` |
| Cart drawer, account lists, blog product rail | `common/cart.php`, `account/{wishlist,viewed}.php`, `blog/post.php`, `extension/module/dockercart_search.php` |

Nothing in the storefront computes a price by hand any more: `MAX_RAW_PRICE_CALLS`
is **0** and the test fails on the first new `$tax->calculate()` call. See the debt budget below before
touching any of them.

### One formula, four entry points

`ProductPricingCalculator` is the only place the buyer price is derived, and it
offers four ways in — pick by shape, never by convenience:

| Call | Shape | Cost |
| --- | --- | --- |
| `calculate($product, $variant, $qty, $options)` | one line | ~8 queries (memoized per request) |
| `calculateVariants($product, $variant_rows, $qty)` | every variant of **one** product (product page selector) | ~10 queries regardless of variant count |
| `calculateLines($lines[, $preloaded])` | many lines, read-only display (bundle member cards, cross-sell) | fixed bulk queries; product/variant/reward rows come from `$preloaded` or one batch each |
| `calculateForLines($lines[, $preloaded])` | cart / order lines | `calculateLines()` + the BXGY promo layer |

**Do not loop `calculate()` over products or variants.** That was the product
page: 32 variants → ~490 queries per view, half of them literal repeats of the
same row. `calculateVariants()` takes the rows from
`ProductConfigurable::getVariants()` (which is itself bulk and request-memoized)
and prices them from the same bulk maps the cart uses; both paths end in
`priceForLine()`, so the numbers cannot drift.

`ProductConfigurable` and `ProductPricingCalculator` keep a **request-scoped
static memo** (`$request_memo`) of everything that does not depend on the line:
configurable/variant rows, axis values, variant group price/special/tier, the
customer-group multiplier, reward points, the default variant. Every mutator in
`ProductConfigurable` starts with `self::flushRequestMemo()` (which also clears
the calculator's), so a read that follows a write in the same request — the
admin product form — is never stale. A new writer **must** call it too.

`calculateLines()` never reads product/variant/reward rows once per line. It
pre-fills the same memo keys the single-row getters use — one batch for missing
products, active variants and reward points — and falls back to the single
getter only if a key is absent. Callers that already loaded rows pass them in
the optional `$preloaded` array:

```php
[
  'product_rows' => [product_id => raw product row],
  'variant_rows' => [variant_id => raw active variant row],
  'rewards' => ['customer_group_id' => 1, 'points' => [product_id => int]],
]
```

Rows must be raw DB rows in the product currency (never a normalized row from
`getProductsByIds()`, whose price is already converted), active variants only,
and a reward map is used only for the calculator's own customer group.
`getProductsByIds()`, the cart and the storefront catalogue API pass their
already-loaded maps; the default-variant batch reuses the configurable variant
rows and reward map from the same call.

`tools/tests/cases/variant_price_bulk.php` guards the wiring (bulk calls in
place, both paths through `priceForLine()`, a flush in every mutator);
`tools/tests/cases/pricing_bulk_queries.php` pins the query count (constant per
batch, zero product/variant/reward queries with complete preloaded maps);
`pricing_tiers.php` still owns the tier rule itself.

### Bundle price requests (one set, several lines)

A «Вместе дешевле» member with a request-only price makes the advertised sum,
the discount and «you save» fiction, and `checkout/cart/addBundle` refuses the
whole set. The block therefore drops all totals and offers **one**
`product/partials/cfp_bundle.twig` control per bundle, not one identical button
per unpriced member. In `request` mode the modal lists every unpriced member by
name (and variant label) and sends only `bundle_id`; in `call` mode it shows one
phone/channel set with the same list.

`dockercart_cfp_request/request` re-reads the bundle with
`ProductBundle::getActiveBundle()` (status/store/date), validates the pinned
variants, presents every member through `PricePresenter` and hands the result to
`Dockercart\Catalog\CfpRequest::bundleLines()`. That pure function keeps only
the members the presenter marked as «цена по запросу», preserves two variants of
the same product as two lines and applies each product's cart minimum. One order
with N zero-priced lines, status 135 and a `text_request_bundle` context note is
written; the old single-`product_id` path (cards, product page, quick view) is
unchanged. The display-only `cfp_items_json` in the bundle view data is never
trusted for order contents. `tools/tests/cases/cfp_bundle_request.php` pins the
mapping and the wiring; `product_bundle_variants.php` keeps the priced-bundle
contract.

### Cart lines: a sibling method, not a flag

`checkout/{cart,confirm,dockercart_checkout}.php` and `common/cart.php` call
`lineAmounts()` on a **cart line** rather than `present()` on a product. The
difference matters: a line amount is final (option costs, quantity discounts and
BXGY are already inside it) and is denominated in the session currency, so only
tax and formatting apply — the catalogue rules (base-currency normalisation,
special, «цена по запросу», availability) must not run on it.

```php
$line = (new \Dockercart\Catalog\PricePresenter($this->registry))->lineAmounts($product, (float)$product['quantity']);
// ['unit_raw', 'unit_taxed', 'total_taxed', 'unit', 'total']
```

`checkout/confirm.php` was **unreachable in this theme** — no template, JS or
controller linked to it (the storefront uses the one-page
`checkout/dockercart_checkout`) — so the page and its Twig template were
**deleted**. Its three `lineAmounts()` sites went with it; nothing else moved.

Gift prices use the same helper (`unit` of `['price' => $gift['price'], 'tax_class_id' => …]`).
Migrating these four files (8 calls) is covered by the cart page **and** the cart
drawer snapshots (both render on every page); `confirm`/`dockercart_checkout`
have no page-level snapshot (they need a completed order), so their behaviour is
pinned by the `lineAmounts()` truth table in `tools/tests/cases/price_presenter.php`.

### The account pages and the blog rail — the last six calls

`account/{viewed,wishlist}.php` and `blog/post.php` now go through `present()`.
Two behaviour fixes came out of it, both verified against a **logged-in**
fixture (`account/viewed` and `account/wishlist` render the empty state for a
guest, so a guest snapshot proves nothing — the fixture registers a customer,
visits products and adds wishlist rows):

- **`blog/post.php` taxed every recommended product with the *store* tax class
  (`config_tax_class_id`) and formatted it in the *store* currency.** A visitor
  browsing in another currency saw blog-rail prices in the wrong currency, and a
  product with its own tax class was taxed as the global one. The rail now takes
  its rows from `ModelCatalogProduct::getProductsByIds()`
  (`ModelExtensionModuleDockercartBlogPost::getPostProducts()` caches the
  administrator's product-id pick only), so it carries the product's own
  `tax_class_id`, the base-currency price and — unlike before — the
  `ProductPricingCalculator` result: customer-group price/multiplier, quantity
  tier, special and default-variant price. It used to price its own SELECT (a
  special subquery pinned to one customer group, cached for an hour under a key
  **without** the group), so a logged-in customer could be served another
  group's special and the card could disagree with the product page. In the demo
  configuration (single currency, no global tax class, one group) the rendered
  page is unchanged — the fix shows only when the two differ, so do not expect
  the snapshot to move. Pinned by `tools/tests/cases/blog_recommendations_pricing.php`
  (the catalogue model cannot be instantiated in the suite: the *admin* model
  owns the same class name there).
- **`account/viewed` no longer prints a discount badge on a request-only
  product.** Product 5001 is `call_for_price = 1`; the old code formatted a price
  and a `-6%` badge next to the «Request price» control. The presenter returns
  `price = false` for CFP, and the template's badge guard (`product.special and
  product.discount > 0`) drops it. That is the same rule as the product page and
  the cards — a request-only product never shows a number.

`account/wishlist.php` is **not** pinned in the guard: it normalises variant
prices to the base currency itself (`convertProductPrice`) before calling
`present()` with `currency_id => 0`, which is the documented contract, not a copy
of the price rules.

**No raw `$tax->calculate()` calls remain in the storefront.** The last two —
option prices — go through the helper with the rate type spelled out:

```php
$option_amount = $price_presenter->taxedAmount(
    $this->currency->convertProductPrice($option_value['price'], $currency_id),
    (int)$product_info['tax_class_id'],
    'P'   // percentage rates only — see below
);
```

An option value is a **delta**, and OpenCart's `Tax::calculate()` accepts a rate
*type* instead of a boolean: `'P'` = percentage rates only, `'F'` = fixed only.
The legacy option code used `'P'`, so a fixed-rate tax (a per-order duty) is
**not** applied to option prices while it *is* applied to the product price.
That inconsistency is preserved deliberately — changing it is a pricing
decision, not a refactor — and `taxedAmount()` documents it. The store really
does have both rate types (3 fixed, 6 percentage), so this is not theoretical.

### Debt budget

`price_presenter.php` (the test case) fails the build when the number of raw
`$tax->calculate(` calls under `upload/catalog/controller` **grows**, and also
when it shrinks without the `PricePresenterTestBudget::MAX_RAW_PRICE_CALLS`
constant being lowered — and it is now **0**: the storefront may not call
`$tax->calculate()` at all. Every new price surface goes through `PricePresenter`. Migrating one surface means: swap the inline block for `present()`,
delete the local `$currency->convertProductPrice()` call, then lower the constant
by the number of calls you removed.

Surfaces that must never re-derive the rule are also asserted by name
(`PricePresenter::…` in the file, no `tax->calculate(` / `convertProductPrice(` in
it): the comparison page, the comparison block, the four product modules, the
five catalogue listings and the blog product rail
(`tools/tests/cases/blog_recommendations_pricing.php`). A new inline copy is
caught immediately.

Golden-coverage caveat: the demo data renders `featured` and `latest` on the home
page (so those two are compared page-level), but has **no** `bestseller`/`special`
instance placed on a layout — that is why they are pinned by name in the test
instead of by a snapshot.

### Verification

```bash
make test                       # price_presenter: 12 cases, truth table + debt guard
```

When touching a price surface, compare the rendered output before and after:
`curl` the affected pages twice (they must be byte-identical apart from
per-request ids) — an accidental `0 ₴`, lost struck-through special or a
double-converted currency is visible there immediately, and is invisible to a
structural test.
## 30. Quantity rules (minimum / step / rounding)

`Dockercart\Catalog\QuantityPolicy` (`upload/system/library/dockercart/catalog/quantity_policy.php`)
is the single implementation of "how many can the customer order". It was
copy-pasted into eight places — the one-page checkout, the cart page, the cart
drawer, the product page, the wishlist, the CFP request form and the two API
surfaces — each with its own idea of what `1,5` means and whether `1.25` is a
valid multiple of `0.5`.

| Method | Rule |
|---|---|
| `normalize($value, $default = 1.0)` | comma → dot **before** the numeric check (`is_numeric('1,5')` is false), junk → default, two decimals |
| `minimum(array $product)` / `step(array $product)` | missing or ≤ 0 → 1; a customer must never be blocked by bad data |
| `isByStep($qty, $step)` | compares **cents**, because `1.5 % 0.1` is not `0` in floats |
| `format($qty)` | `2`, `1.5`, `0.25` — no trailing zeros (this replaced two differently named copies) |
| `clamp($qty, array $product)` | raises to the minimum and snaps **up** to the step grid; when the minimum is off the grid the grid wins (3 units of a product sold in 2s is not orderable → 4) |
| `validate($qty, array $product)` | `['ok' => bool, 'minimum' => float, 'step' => float]` — reports, never rewrites the request |

`clamp()` vs `validate()` is the intended split: an interactive form must show an
error, while a one-click add or an API call cannot ask and therefore rounds up.

`tools/tests/cases/quantity_policy.php` pins the truth table **and** guards the
migrated files: they may read `quantity`/`minimum`/`quantity_step` from the
database, but they may not normalise, clamp, step-check or format a quantity
themselves (`number_format((float)$value, 2`, `$step_cents = (int)round` and
friends fail the build).

Note for future work: the one-page checkout **delegates its totals** to
`ModelExtensionTotal::getTotal()` — the duplication there was quantity rules and
validation, not money math. Do not "extract" a totals class; it would be a third
implementation next to the total modules.

## 31. Page snapshots (regression harness)

`tools/snapshots/` holds the harness behind every "behaviour did not change"
claim in §29 and §30:

| Script | Captures |
|---|---|
| `storefront.sh <dir>` | home, product (plain / special / CFP), category, search, cart, compare (empty + filled) as a guest |
| `account-fixture.sh <dir>` | account/viewed, account/wishlist, blog post rail — signed in, because the guest state renders "no products" |
| `checkout-matrix.sh <dir> [CUR]` | login → currency switch → add to cart → cart → `checkout/dockercart_checkout` → compare |
| `normalize.py <src> <dst>` | strips CSRF, ids, timestamps, newsletter nonces, bundle carousel, "Buy Together Cheaper" |

Workflow: capture → refactor → capture → normalize both → `diff -r`. Anything
left in the diff must be explained, not tolerated; live counters, the cart badge
and "Viewed on HH:MM" are the only accepted noise. `README.md` in that directory
documents the fixture customer and the `DELETE FROM oc_cart` step needed for
comparable runs.

Target is `http://127.0.0.1:8080` + `Host: dockercart.local:8080` by default,
overridable with `DOCKERCART_URL` / `DOCKERCART_HOST`.

There is no `checkout/confirm` page any more (§29) — the one-page checkout is what
a shopper uses, and `checkout-matrix.sh` covers it.

## 32. Product page structure (`ControllerProductProduct`)

`upload/catalog/controller/product/product.php` is ~3.5k lines and the whole page
is one `index()` — the largest single method in the storefront. Reducing it is a
one-block-per-change job, not a rewrite: move a contiguous block into a private
method that takes `$product_info`/`$product_id` and **returns** its slice of
`$data`, then assign it at the call site. Verify each move with
`tools/snapshots/storefront.sh` (§31).

Done so far:

| Method | Block it replaced |
|---|---|
| `trackProductView(int $product_id)` | bot detection (`config_robots`) + `addViewedProduct()`/`updateViewed()`; the only DB write on a product GET |
| `isBotUserAgent(string $ua)` | the `config_robots` matcher, now testable on its own |
| `productFiles(int $product_id)` | public downloads (instructions, datasheets) |
| `buildRelatedRail(array $data, int $product_id, array $wishlist_ids)` | the **related products** rail — returns its own slice of `$data` instead of mutating it, so the caller cannot lean on loop-local state |
| `buildUpsellRail(array $data, int $product_id, array $wishlist_ids)` | the upsell rail, same shape as `buildRelatedRail()` |
| `buildAccessoryRail(array $data, int $product_id, array $wishlist_ids)` | accessories rail, same shape |
| `buildFbtRail(array $data, int $product_id, array $wishlist_ids)` | frequent-bought-together rail, same shape |
| `buildCompareBlock(array $data, array $product_info, int $product_id, array $pricing, $selected_variant)` | the compare-with-similar table; takes `$selected_variant` because the table is keyed to the variant the customer is looking at |
| `buildSimilarRail(array $data, array $product_info, int $product_id)` | similar products grid (it writes only `similar_products`, `text_similar_products`, `is_in_stock`) |
| `buildMediaBlock(array $product_info, int $product_id)` | gallery, video, 360° spin and 3D model — the biggest presentational block, and the only one parsing three external URL formats (YouTube id, absolute mp4 URL, file under `image/`) |

Still inline and worth extracting next, in order of isolation:

1. the variant blocks (`$variant_pricing`, tier discounts) — the price side is
   already delegated (§29), what remains is mapping;
2. the compare block (~200 lines around `Comparison`/`Similarity`) — reads one
   prebuilt payload, so it can move verbatim;
3. the five product rails — near-identical loops, measured so the next session
   does not have to search for them:

   | Loop starts | Model call | Writes |
   |---|---|---|
   | 1628 | `getProductRelated()` | `$data['related_products']` |
   | 1714 | `getProductUpsell()` | `$data['upsell_products']` |
   | 1800 | `getProductAccessory()` | `$data['accessories']` |
   | 1886 | `getProductFbt()` | frequent-bought-together |
   | 1974 | `getProductSimilar()` | similar grid |

   All five build the same product array (`thumb`, `price`, `special`, `tax`,
   `discount`, `stock`, `rating`, `call_for_price`, `href`) from the same
   per-`$result` locals, and all five now take price from `present()` and
   availability from `stockLabel()`. They differ only in the extras
   (`manufacturer`, `category`, `description` length, wishlist flag).

   **`related` is done** (see the table above): it is the pattern the other four
   should follow — pass the precomputed locals in, return the `$data` slice, never
   mutate. It moved with a zero-line diff on product 5008 (four related products,
   so `storefront.sh` covers it).

   **Both are done now.** The compare block takes `$selected_variant` as a
   parameter (the table is keyed to the variant the customer is looking at) and
   the similar grid writes only three keys, so it moved as a plain rail.

   Two rules learned the hard way while doing this:

   - **Detect external variables generically** — collect every `$variable` used in
     the block, subtract the ones assigned inside (including `foreach … as`). A
     hardcoded list of "likely" names silently produced `data-variant-id="0"` and
     dropped the variant label from the compare column.
   - **Run `phpstan` before the snapshot.** `phpstan` names the undefined
     variable; the snapshot only says "the page changed".

   **The `similar` section is NOT a rail.** Its block also writes
   `compare_option_names`, `dc_base_price_value`, `text_similar_products` and
   `is_in_stock` — it feeds the compare-with-similar table (§28) and is entangled
   with the buy box, so a `buildSimilarRail()` would have to carry half the page.
   Leave it where it is until the compare block itself is extracted.

   **Do not move the rest verbatim.** The shared shape needs a signature like
   `railProduct(array $result, array $ctx): array` with the precomputed locals
   (`$image`, `$category_name`, `$pricing`, `$stock`, `$wishlist_ids`) — that is a
   small rewrite with a snapshot after each rail, not a cut-and-paste. Start with
   the **related** rail: product 5008 carries 4 related products, so
   `storefront.sh` covers it byte for byte.

`buildMediaBlock()` moved with **zero** diff: product 5013 renders both an mp4
video and a `<model-viewer>` 3D model, so that branch is covered by a real page
(no demo product carries one by default — set `oc_product.model_3d` to an
existing file under `image/` to reproduce, and RESTORE IT afterwards).

Rule that made the price migration safe and applies here too: extract **one**
block, run the snapshot harness, explain the diff, then continue. Bundling three
extractions into one change is how a 3.5k-line method gets worse instead of
better.

## 33. Recycle Bin (full product undo)

Deleting a product is undoable for 30 days. The delete events registered in
`oc_event` (`admin/model/catalog/product/deleteProduct/before` and one per other
entity type) call `ModelToolRecycleBin::capture()`, which stores the row, its
descriptions, store links, SEO URLs and **every child table** in
`oc_trash.data` (JSON). System → Recycle Bin (`tool/recycle_bin`) restores or
purges the entries; capture is best-effort (a snapshot failure is logged and never
blocks the delete, the same rule as the webhook outbox).

Contract:

- **Same id.** The product descriptor carries `restore_pk`, so a restore
  re-inserts the row under its original `product_id`: the trash is an undo, not a
  clone, and order lines, API consumers and analytics keep pointing at it. If that
  id is taken (dump reset, manual row) the restore is refused with
  `error_restore_id_taken` instead of silently duplicating the product.
- **The snapshot covers everything the delete removes.** `related` in
  `getEntityDescriptors()` lists the child tables with their `fk` (or `via` a
  parent child table for tables without a `product_id`); `keep_pk` re-inserts the
  rows under their original ids, so intra-child references (variant → variant
  value, option → option value, file → description) stay valid with no id
  mapping. The list order is the FK order
  (`fk_pv_product`, `fk_pvv_variant`, `fk_pc_product`, `fk_pco_product`,
  `fk_ws_product`). `tools/tests/cases/recycle_bin_product_restore.php` scans
  `deleteProduct()`, `deleteAllVariants()` and `deleteFilesByProduct()` and fails
  the build when a deleted table is missing from the snapshot.
- **Deliberately not restored:** `oc_stock_reservation` (transient holds —
  restoring them would double order claims and re-block stock) and the
  `oc_warehouse_stock_movement` journal (history, never deleted). The
  compare/similarity payloads are CASCADE-derived and rebuilt by the scheduler.
- **Variant rows need the product row to be alive.** `fk_pv_product` CASCADE
  drops `oc_product_variant` together with the product, so `deleteProduct()` runs
  `ProductConfigurable::deleteAllVariants()` first (otherwise the variant ids are
  already gone and their promo rows/stocks/holds leak as ghosts). The three
  variant promo tables also cascade on their own (`fk_vcgp_variant`,
  `fk_vsp_variant`, `fk_vd_variant`).
- **Attachments.** `deleteFilesByProduct()` unlinks the payload under
  `DIR_STORAGE . Dockercart\Catalog\ProductFiles::STORAGE_DIR`
  (`documents/product/`), so `capture()` *copies* it into
  `storage/trash/<trash_id>/` (a copy, never a move: if the delete fails the
  product must stay working). Restore copies it back, purge drops the folder.
- **After a restore** the model flushes `ProductConfigurable`'s request memo,
  re-derives `oc_product.quantity` through
  `DockercartWarehouse::recomputeTotals()` (the stock rows are the source of truth
  again), drops the `product`/`seo_url` caches, deletes the payload copies and
  re-indexes the product by triggering
  `model/catalog/product/addProduct/after` (with the search module absent the
  daily `manticore_search_reindex` task is the fallback). `getTrash()` does not
  select `data` — the list never loads a snapshot.

Retention is fixed at 30 days (`ModelToolRecycleBin::RETENTION_DAYS`, mirrored by
`bin/dockercart_recycle_bin_cleanup.php`, which also removes the payload folders
because it deletes rows with raw SQL).

## 34. Holiday Sales (seasonal campaigns)

**Marketing → Holiday Sales** (`marketing/holiday_sale`) runs named, dated
campaigns — Black Friday, Cyber Monday, Valentine's Day — that give a
percentage or fixed discount to a mass/mainually selected product set and
badge those products on the storefront. It owns **no pricing rules**: a
campaign materialises ordinary rows into `oc_product_special` /
`oc_dockercart_product_variant_special` stamped with `campaign_id`, so
`ProductPricingCalculator`, `PricePresenter`, cart/order math, taxes,
multi-currency and call-for-price all keep working unchanged
(`Dockercart\Catalog\HolidaySales` in
`upload/system/library/dockercart/catalog/holiday_sales.php`).

- **Selection**: categories (with descendants, via `oc_category_path`),
  manufacturers, and a manual include list (whole product or a single
  variant). A manual exclude (whole product or variant) always wins.
  Rules live in `oc_dockercart_holiday_sale_category/_manufacturer/_product`;
  per-language name/description (the name **is** the badge text) in
  `..._description`.
- **Discount**: percent off the stored product/variant price, or a fixed
  amount subtracted in the product's own currency
  (`oc_product.currency_id`, like every stored special). Written for
  **every variant** of a configurable product and **every customer group**.
  A candidate that is not below the current price, not positive, or not
  below an already active manual special is skipped (per group) — a
  campaign never stacks and never raises a price; products without a
  price («цена по запросу») are skipped and counted in the form preview.
- **Lifecycle**: one-off period with explicit dates (end at 23:59 to cover
  the whole last day; the DATE columns store the exclusive end, see
  `HolidaySales::specialDateEnd()`). Disabling or deleting a campaign
  deletes only its stamped rows immediately; after `date_end` the rows
  simply stop being active. Generated rows always carry `auto_renew = 0`,
  so `bin/dockercart_promo_renew.php` never resurrects them.
  **Copy campaign** in the list clones discount/badge/rules with an empty
  period for next year's run; **Recalculate prices** re-materialises from
  current base prices (changing a base price afterwards does not
  auto-recalculate).
- **Product list CSV**: the form imports the manual include/exclude
  lists from a CSV identified **by SKU only** — `sku` (product article),
  `variant_sku` (article of one variant; empty = whole product), `mode`
  include/exclude (`Dockercart\Admin\HolidaySaleCsv` owns the format,
  with a downloadable template and an export of the saved list in the
  same shape). The import is validated all-or-nothing with per-line
  errors (unknown/ambiguous sku, variant sku not belonging to the
  product, conflicting modes) and only fills the form wells — the
  campaign saves as usual.
- **Occasion presets**: the form offers one-click starting points —
  Black Friday (4th Friday of November), Cyber Monday, Christmas, New
  Year, Valentine's Day, Women's Day, Easter (computus), Halloween,
  Mother's/Father's Day, Singles' Day (11.11), Back to School,
  Independence Day, St. Nicholas, Summer/Winter Sale
  (`HolidaySales::presetPeriod()` picks the next or ongoing period).
  A preset only fills the name (all languages), dates and badge —
  everything stays editable.
- **Badge**: while a campaign is active and its row exists for the
  product, cards show a gradient badge (preset style + Lucide icon from
  the campaign form; presets live in the library so Tailwind scans them)
  stacked **above** the NEW/GIFT/−% chain in `product_card.twig` /
  `product_card_widget.twig`, and the product page shows it under the
  title. The badge data is one bulk read
  (`HolidaySales::badgesForProducts()`) attached by
  `ModelCatalogProduct::normalizeProductRow()` — `product['holiday_sale']`
  — and passed through every listing controller exactly like `has_gift`
  (guarded by `tools/tests/cases/holiday_sales.php`). With several active
  campaigns the soonest ending wins the slot. The product cache refreshes
  just this field on a hit, so badges start/stop with the campaign. The
  badge icon is optional (text-only badge), and an empty translation of
  the badge name falls back to the default language.
- **Sale page**: `index.php?route=product/holiday_sale&holiday_sale_id=N`
  lists the campaign's priced products (404 outside the period or when
  disabled); the admin list links to it.
- **Product form protection**: manual promo saves delete/filter only
  `campaign_id IS NULL` rows (`saveProductPromotions()`,
  `ProductConfigurable::setVariantSpecials()`, the admin getters), and the
  promo panel shows a read-only notice naming the campaign(s) instead of
  editable rows. Copying a product does not inherit campaign rows.
- **Permissions**: `marketing/holiday_sale` is in the marketer template
  (`$seo_routes`) and the sales-manager template in
  `DockercartRoles`; the Administrator group is implicit superuser.
- Compare page and the REST APIs deliberately have no badge in v1 — prices
  there already come from the campaign special rows.

## 35. Theme Page Schemes

How a theme's demo composition reaches a store. Read this together with
`upload/system/library/dockercart/theme/` (format, importer, storage port) and
`upload/system/library/dockercart/template/theme_loader.php` (thin themes).

### Why it exists

Layouts used to be store-global: `oc_layout` had no theme dimension and
`oc_layout_route` allowed exactly one layout per store + route, so switching the
store theme kept the previous theme's module stack. A paid theme could restyle
pages but never change what is on them (and every theme was a 171-file fork,
because a page it did not ship was a blank 500).

Now:

| Table | New columns | Meaning |
| --- | --- | --- |
| `oc_layout` | `theme`, `scheme_key` | a layout belongs to exactly one theme directory (never `''`; the platform default is `dockercart`) |
| `oc_module` | `scheme_theme`, `scheme_key` | instance owned by a theme (real columns: the module form rewrites `setting` wholesale); a scheme sets both, a manually created instance is stamped with the active theme directory and an empty `scheme_key` |
| `oc_theme_scheme` | — | per (store, theme, scheme): applied revision, timestamp, merge snapshot |

The columns come from `docker/mysql/migrations/20261220_theme_layouts.sql`, which
originally kept `theme = ''` as a shared fallback; the concept proved confusing
(a layout that belongs to no theme) and `20261222_no_shared_layouts.sql` (plus
its data migration) removed it — the default theme owns what the shared set
used to cover, the schema defaults to `'dockercart'`, and every legacy shared
row was re-homed, de-duplicated or deleted. A re-homed row keeps
`scheme_key = ''` (it predates schemes), so a later scheme apply must adopt it
instead of creating a second set; `20261223_retire_legacy_scheme_duplicates`
cleans up databases where an earlier apply already duplicated the set.

### Resolution

`catalog/model/design/layout.php::getLayout()` matches the active theme's
layouts only — there is no shared fallback; the cache key is
`layout.route.<store>.<theme>.<md5(route)>`, so a theme switch invalidates by
construction. `Dockercart\Layout\Resolver` owns the route lookup the four zone
controllers used to duplicate: explicit per-entity assignment
(`oc_product_to_layout`, …) → route pattern → `config_layout_id`, and within the
theme the legacy `route DESC` tie-break is kept. The theme identity is the
**directory** (`template_directory` without `/template/`), not the `config_theme`
code; a store whose theme cannot be resolved (a split app that never runs
`startup/theme`, a broken config) reads `Resolver::DEFAULT_THEME` (`dockercart`)
instead.

Layout rows and module instances are still shared between stores (as before);
only route bindings carry `store_id`. Applying a scheme to a second store reuses
the rows and adds that store's bindings.

Admin module-instance lists (`Extensions` → `Modules` / legacy `extension/extension/module`,
the layout-builder module palette and module forms' instance sidebars) are scoped
to the active theme directory: only rows whose `scheme_theme` matches that
directory are listed, while other themes' rows stay hidden. Manually added
instances are stamped with the active theme directory so they remain visible in
its list.

The Layouts list **Add** button opens a small dialog with a **Theme** select
(every theme directory; it preselects the active list filter, or the store's
active theme when the list is unfiltered) and creates the layout with that
`oc_layout.theme` — a layout without a theme cannot exist any more, so a missing
or unknown value falls back to the active theme. The Builder shows the theme
read-only and `editLayout()` never writes `theme`/`scheme_key`: a layout is
re-homed only by creation, so scheme identity stays stable. A layout created
from a filtered list (`?theme=`) still belongs to that theme.

Admin layout **selectors** (product/category/information layout overrides and
the store's default layout in Settings) are scoped to each store's active
theme: `Dockercart\Layout\Options::forTheme()` offers that theme's layouts and
omits every other theme's rows. A currently selected layout that falls outside
that set is kept at the end with `fallback = true` and shown with its concrete
theme, so saving the form never silently reassigns it. The Settings forms
rebuild the layout select when the theme select changes, using options
precomputed for every installed theme.

Changing the active theme also stops old assignments from leaking into the new
storefront: explicit per-entity layout **and** `config_layout_id` rows pointing
at a layout of another theme are ignored by `Dockercart\Layout\Resolver` (the
layout's `theme` is cached under the `layout.` prefix). The rows stay in the
database and apply again if that theme is reactivated. On activation the
settings controllers re-home the store's `config_layout_id` to the new theme's
own default layout (`ModelDesignThemeScheme::alignDefaultLayout()`: the
`scheme_key = 'default'` row bound to the store's empty route, or a re-homed
legacy row bound to that route) when the saved value belongs to another theme
or is missing; an explicit selection inside the active theme is kept.
Per-entity layout overrides stay as they were.

### `scheme.json`

`catalog/view/theme/<directory>/scheme.json`, validated by
`Dockercart\Theme\Scheme` (the same code the packager uses). `version` is the
*format* version (1). Fields: `theme` (must equal the directory), `base` (thin
theme layer, one level), `name`, `zones`, `banners`, `layout[]`.

- `zones: {route: {positions, responsive}}` — the zones the theme actually draws
  per route. Narrowing `RouteConfig::forRoute()` is always allowed; **widening**
  (a sidebar where the platform default renders none) requires the theme to ship
  `template/<route>.twig`, because the base template would not output the zone.
  Only the four canonical positions exist (`content_top`, `column_left`,
  `column_right`, `content_bottom`, `oc_layout_module.position` is varchar(14)).
- `banners.<key>` — localised `name`, `required`, optional primary `width` /
  `height` and optional explicit portrait `portrait_width` / `portrait_height`
  pairs (positive integers, both keys of each pair together, at most
  `BannerSizes::MAX_PIXELS`; a portrait pair requires the primary pair). There
  is **no implicit portrait size** — an absent portrait pair means no portrait
  recommendation. The sizes are informational metadata shown in the admin:
  orientation is derived from the pair's own proportions (`height > width` is
  portrait, so a vertical primary banner shows one size instead of a fabricated
  second pair); the Banner editor lists recommended/module/actual image sizes
  and the Layout Builder shows a badge on banner modules plus recommended and
  configured sizes in the properties panel; the badge follows the active
  preview viewport only when an explicit portrait pair exists. Sizes never
  affect storefront rendering or block an image upload; `Exporter` preserves
  both explicit pairs when rebuilding the file.
- `layout[]` — `key` (unique, the identity), localised `name`, `routes`
  (patterns, unique across the document — one layout per route) and `modules[]`.
- `modules[]` — `position` (must be a declared zone of one of the layout's
  routes, otherwise a warning), `sort`, `code`, optional `instance
  {key, name, setting}`. Without `instance` the module is placed with its global
  settings (e.g. `category`); with it the schema creates the instance.
- Localised values are keyed by **language code** (`en-gb`), never by
  `language_id`; the importer maps them. A setting value `"$banner:<key>"` refers
  to a declared `banners` key. `status` defaults to `1` (the storefront renders
  an instance only when its status is truthy).
- Errors block an apply/build; warnings only degrade the demo (unknown module
  code, position a route does not draw, unknown language, unused banner).

The platform's reference document is
`catalog/view/theme/dockercart/scheme.json`.

### Applying

The scheme is managed from the **theme settings page** (Extensions → Themes →
theme, `extension/theme/<code>` + `store_id`): status (file valid? applied?
up-to-date? source: theme composition or current store composition), layouts /
instances / unresolved banners, **Build** (rewrites `scheme.json` from the
current composition), **Download**, **Upload** (validated before an atomic
`scheme.json.tmp` + `rename` write; read-only directory → error + Download
offer), **Preview** (inline plan + banner bindings), **Apply the demo** and
**Revert**. Forms are plain POST + redirect back (PRG);
the panel is rendered directly by the theme controller and has its own locale
`design/theme_scheme_panel` (prefix `panel_`, so it never overwrites the
theme's language keys). Every action posts to the theme page itself and
requires `extension/theme/<code>` *modify*, and the controller intercepts
`theme_scheme_action` **before** the settings save so `editSetting()` never sees
a panel POST without theme fields.

There is no standalone scheme page, route or permission any more: the scheme is
managed only where the theme is configured, and Layouts has no "page schemes"
button. The panel is styled by `view/stylesheet/dockercart_theme_scheme.css`.

- **Identity from the database**, never from ids in the file: a layout is found
  by (`theme`, `scheme_key`), an instance by (`scheme_theme`, `scheme_key`).
  A theme row without a scheme key (re-homed by the shared-layouts migration or
  created before schemes) is matched to the document — layout by its route
  patterns, instance by code/name/placement in a matched layout — and claimed
  (`claimLayout()` / `claimModule()`) on first apply: the existing composition
  is adopted, not duplicated. Unmatched unclaimed rows are left alone.
- **3-way merge**: the snapshot stores the state the scheme wrote last time. An
  object the operator has not changed since follows the file; one with local
  edits is kept and reported (`kept_local_changes`); `reset` is the explicit
  override. `keep` is per layout / per instance and never re-bases the snapshot:
  the edit stays kept on every following revision until `reset` (a new module
  in a frozen layout is not added; only new or updated layouts/instances follow
  the document). A second store *adopts* existing rows (adds its bindings only).
- A missing module or an unbound banner **skips that module** with a report line;
  the theme still applies on a bare store.
- One transaction per store; the admin models that own `oc_layout*` and
  `oc_module` drop the `layout`/`module` cache prefixes (the adapter writes only
  per-store route rows and `oc_theme_scheme` itself, and drops `layout`).
- **Revert** deletes this store's bindings; a scheme layout is deleted once no
  store is bound to it; edited layouts/instances stay with a warning; banners are
  never touched.

### Building a scheme (`Dockercart\Theme\Exporter`)

The panel's Build and Download use the pure `Exporter` (no DB; the admin adapter
`ModelDesignThemeScheme::exportDocument()` feeds it plain arrays from the layout,
module and banner models). Rules:

- `version = 1`, `theme = directory`; `name` / `base` / `zones` are preserved
  from an existing file (new file: localized theme name, `base = ''`, no zones).
- layout key = `scheme_key`, else a slug of its name; instance key =
  `oc_module.scheme_key`, else `<module code>-<name slug>` (`<code>-<module id>`
  when unnamed), so equal module names across different codes do not collide
  (duplicates are suffixed with a warning). Language ids become language codes; localized setting arrays revert
  `mapLanguageKeys()`; duplicate routes are an error (nothing is written);
  routeless layouts, missing module codes / missing `oc_module` rows are skipped
  with warnings; a missing name or banner description is generated with a
  warning.
- **Banners are always `$banner:<key>`, never a numeric `banner_id`.** The key
  comes from the applied snapshot when one exists, otherwise from a slug of the
  banner name (with localized names from `oc_banner_description`); `required` is
  carried over from the existing file; only referenced banners are declared.
- **Source:** the theme's own layouts bound to the store when there are any;
  otherwise the store's effective composition (routes for the store, resolved
  from the active theme's layouts with the `route DESC` tie-break) with
  per-route de-duplication.
  Per-product/category/information layout bindings are not representable and
  are reported as a warning.
- Generated documents are validated with `Scheme::validate()` (and the same
  context as the packager) before writing.

### Automatic application

A theme's scheme is applied automatically on a **lifecycle event** — switching
the store's `config_theme` to the theme (store settings or a store form) or
updating the theme package (`extension/store::update()` after `COMMIT`) — never
on an ordinary settings save. The rule is `Dockercart\Theme\Activation::shouldApply($state, $activated, $updated)`:

| scheme file | applied | activated | updated | apply |
| --- | --- | --- | --- | --- |
| missing/invalid | — | * | * | no |
| valid | up-to-date | * | * | no |
| valid | never applied | yes | * | yes |
| valid | never applied | no | * | no |
| valid | stale | yes | * | yes |
| valid | stale | no | yes | yes |
| valid | stale | no | no | no |

`ModelDesignThemeScheme::applyForTheme($code, $store_id, $activation, $updated)`
resolves the directory per store (`theme_<code>_directory`, fallback `code`),
honours the per-store switch `config_theme_scheme_auto` (`0` → `disabled`; default
on, checkbox in Settings → Store/Store form next to `config_theme`, hidden `0` +
checkbox `1` normalized in the controllers before `updateSetting`), logs and
returns `disabled|no_scheme|invalid|up_to_date|skipped|applied|error`. Invalid
schemes are only reported on lifecycle events (not on every ordinary save).
Success flashes the counts (`layouts/instances/skipped`); revert stays in the
theme settings panel. Errors flash `error_warning` and are logged; the package update
returns success in `message` and failures in `sync_warning`. The settings
controllers read and clear the session `error_warning` flash. What the operator
sees after a switch: demo instances are created with `status=1` (live
immediately), the new theme's layouts own their routes (the previous theme's
rows stay intact and come back if that theme is reactivated), banners bind by
name (missing → skipped zone), and a layout is shared across stores while route
rows are per store. Installing a theme does not
apply its scheme (it is not active yet).

### Banners (content, not theme)

A banner is the store's content; the theme only styles it
(`theme/<dir>/template/extension/module/{slideshow,banner,carousel}.twig`). A
scheme declares keys with localised name hints, `required` and (optionally) the
primary `width`/`height` and an explicit portrait `portrait_width`/
`portrait_height` pair the theme expects; without an explicit portrait pair
there is no portrait recommendation (no default 4:5 size). The Banner module
keeps the portrait image's own aspect ratio (no fixed crop); on phones in
portrait orientation the base theme renders portrait banner art at natural
height in both the promo banner and the hero slideshow
(`banner-slide--portrait` / `hero-slide--portrait`), with media and copy
stacked in one grid cell. The sizes are
shown in the Banner editor (placements, recommended vs actual image dimensions)
and in the Layout Builder; orientation comes from the pair's proportions, and a
module without a declared theme size falls back to its own `width`/`height`
setting. The module's `width`/`height` also drive the landscape image crop:
when **Full Width** is enabled the banner bleeds across the viewport (CSS drops
its `max-width`) and the storefront controller generates the landscape image at
least `BannerSizes::FULL_WIDTH_MIN_WIDTH` (1920 px) wide, so a small configured
width (1000 px) is never upscaled by the browser. Resolution order:
manual binding saved by the operator → previous binding → case-insensitive name
match in `oc_banner_description` of any installed language. Unresolved keys are
listed in the preview with a banner selector and a "create an empty banner"
shortcut; the apply skips the module. `revert` never deletes a banner.

Stock stores ship the demo banners (`Slideshow on the Homepage`,
`Banner in Categories`, `Brand Carousel`, `Homepage Featured Category`,
`Electronics Collection` — see `docker/mysql/init.sql`), so a scheme targeting
those names looks like the demo without any setup.

### Thin themes (base layer)

`Template\Twig` resolves a theme's page through
`Dockercart\Template\ThemeLoader` when `template_base_directory` is set. Lookup
order for `boston/template/common/home.twig`: modification tree (theme) → theme
file → modification tree (base) → base file. Names under either theme prefix
resolve against both, so a base template's full-path include picks up the theme's
override; a relative include in the base layer is not supported (use the full
theme path, as the existing templates do). `getCacheKey()` includes the resolved
file and its mtime.

`catalog/controller/startup/theme.php` sets `template_base_directory` from
`theme_<code>_base` (a thin theme's `install()` writes it from `scheme.json`) or,
as a fallback, from the scheme file itself — the fallback is what makes a theme
copied into `catalog/view/theme/` without running its installer work. The
fallback reads a *valid* scheme document only: an incomplete/refused one is
ignored, so the store keeps rendering from a single tree instead of a blank page.
The bundled `dockercart` theme declares `"base": ""`, so a stock install has no
`theme_*_base` row and no base layer (the same shape as every non-thin theme).

This controller is registered by `system/config/catalog.php` only, so it runs in
the **catalog** app: it may use catalog constants (`DIR_APPLICATION` is
`catalog/`) and must never touch `DIR_CATALOG`, which exists for
`upload/admin/config.php` (and above) only — reading it there is a fatal on every
storefront request. It also sits after `startup/error` in
`$_['action_pre_action']`, so a failure in it is reported in
`storage/logs/error.log` instead of only the web server's log.

Admin and API apps never set `template_base_directory`, so they keep rendering
from a single tree. A theme whose base equals itself behaves as before.

### Permissions & packaging

There is no standalone `design/theme_scheme` route or permission. The theme
settings panel uses the **theme's own** permission (`extension/theme/<code>`
modify) for every panel action — build, download, upload, preview, apply,
revert — so a role that can edit the theme can manage its scheme.
`module-packager.php` refuses a theme package whose `scheme.json` is invalid, and
validates `theme`, `base`, zone widening, module codes and banner references
before building.

### Tests

`tools/tests/cases/theme_scheme.php` (format), `theme_scheme_apply.php`
(idempotency, merge across revisions, revert, second store, on an in-memory
repository), `theme_scheme_export.php` (exporter rules, encoding, round-trip),
`theme_scheme_lifecycle.php` (activation truth table, auto-apply hooks and
checkbox), `theme_scheme_panel.php` (panel renderer/actions, embedding,
permissions, locale parity, overview links), `theme_scheme_admin.php`
(route/roles, template key parity, builder zones), `theme_base_layer.php`
(loader resolution, a real Twig render of a base page, and `startup/theme`
executed in a subprocess that defines the catalog constants only — no
`DIR_CATALOG` — the way the app runs it),
`reference_data_cache.php` (theme-scoped resolution + the writer list).
