# AGENTS.md

Canonical developer docs: [`docs/guide.md`](docs/guide.md). Trust it + executable config over prose.

## What this is

PHP 8.5 e-commerce platform, OpenCart 3 MVC fork, shipped as a Docker Compose stack
(nginx → apache/php → mariadb + redis + manticore + scheduler) behind an external Traefik.
App source is in `upload/` (bind-mounted as `/var/www/html`); runtime data lives in
`storage/` (bind-mounted, outside the webroot). All application code and assets live in
these host-side bind mounts — **changes on the host are immediately visible inside
containers, no restart needed**. DB table prefix is `oc_`. Current version is in `upload/VERSION`.

Three applications boot from `upload/system/config/*.php`: `catalog` (`upload/index.php`),
`admin` (`upload/admin/index.php`) and `api` (`upload/api/index.php`). The `api` app reuses
the admin MVC tree (`DIR_APPLICATION` = `upload/admin/`) with its own pre-actions
(`startup/api` instead of `startup/login` + `startup/permission`) — see `docs/guide.md` §17.

## Tooling paths — easy to get wrong

Composer `vendor-dir` is **`./storage/vendor/`** (set in `composer.json`), not `vendor/`.
All PHP tool binaries therefore live at:

- `./storage/vendor/bin/phpstan`
- `./storage/vendor/bin/php-cs-fixer`

First-time setup: `composer install` (deps land in `storage/vendor/`). The container
entrypoint auto-runs `composer install --no-dev` when `composer.lock` changes, so dev
deps only exist after a local `composer install`.

## Verifying changes (mirror CI — `.github/workflows/Lint.yml`)

CI runs seven jobs on push to `main` and on PRs (`.github/workflows/Lint.yml`):
`syntax`, `tests`, `phpstan` (**level 1**), `phpstan-strict` (**level 4**), `cs-fixer`,
`migration-smoke`, `deploy-config`.

```bash
make lint            # every job above, in sequence, one summary at the end
```

`make lint` runs the gates as `lint-syntax`, `lint-tests`, `phpstan`, `phpstan-strict`,
`cs-fixer`, `lint-shell`, `lint-migrations`, `lint-compose`, `lint-hygiene` — it does not
fail fast, so one run lists every problem. Each target is also usable on its own, and
`lint-tests` is just `make test` with the per-case output collapsed to its summary line.
The individual commands, if you need them without make:

```bash
# 1. PHP syntax (skips generated config.php files)         → CI "syntax"
find upload -type f -name "*.php" ! -path 'upload/config.php' ! -path 'upload/admin/config.php' ! -path 'upload/api/config.php' -print0 \
  | xargs -0 -P4 php -l -n

# 2. Test suite (no DB, no network, no composer — plain PHP) → CI "tests"
make test            # or: php tools/tests/run.php [case-filter]

# 3. PHPStan level 1, scans ./upload/ (phpstan.neon)        → CI "phpstan"
./storage/vendor/bin/phpstan analyze -a ./storage/vendor/autoload.php --no-progress --memory-limit=512M

# 4. PHPStan level 4, ./upload/system/library/dockercart/  → CI "phpstan-strict"
./storage/vendor/bin/phpstan analyze -a ./storage/vendor/autoload.php -c phpstan.dockercart.neon --no-progress --memory-limit=512M

# 5. PHP-CS-Fixer (dry-run)                                 → CI "cs-fixer"
./storage/vendor/bin/php-cs-fixer fix --dry-run --diff
```

**Two PHPStan gates, not one.** `phpstan.neon` (level 1) is the legacy *upload-wide* gate;
`phpstan.dockercart.neon` (level 4) covers only the namespaced `upload/system/library/dockercart/`
libs and is the one that knows about PHPDoc types — `notIdentical.alwaysTrue` and the other
strict-comparison findings fire there and are invisible at level 1. Findings that existed when
the strict gate was added are frozen in `phpstan.dockercart-baseline.neon`; anything new fails
the build, so run the strict command (or `make lint`) after touching those libraries.

**`make lint` is deliberately stricter than CI on style:** the `cs-fixer` job reports through
`cs2pr --graceful-warnings`, so a fixable file only annotates the PR — `make cs-fixer` exits
non-zero and `make lint` fails. Fix the style locally instead of relying on the warning.


`tools/tests/` is a dependency-free harness: `run.php` loads every
`tools/tests/cases/*.php` file (each returns `name => callable`) and exits non-zero on
failure. `tools/tests/bootstrap.php` defines the OpenCart constants the library needs
(`DB_PREFIX`, `DIR_SYSTEM`, `DIR_LOGS`), a `modification()` no-op shim, an autoloader for
`Dockercart\*`, and `FakeDb` (records statements, queues SELECT answers) so the outbox and
the dispatcher can be tested without MariaDB. Add a case file when you touch the webhook
code — the suite also guards localization parity (`en-gb`/`ru-ua`/`uk-ua`), the
routes↔OpenAPI parity and the emit anchors, so those regressions fail the build.

PHPStan `-a ./storage/vendor/autoload.php` is required (registers the custom extension in
`tools/phpstan/` via composer.json autoload). `reportUnmatchedIgnoredErrors: false`, so stale
`ignoreErrors` entries won't fail the build — don't add new ignores casually.

## Local stack: URL, credentials, UI checks

Every local value is in `.env` (canonical reference: `docs/guide.md` §1 *Access*, §3
*Configuration*). Look these up instead of probing the stack or guessing variable names:

| Need | Source of truth |
|---|---|
| App config | `upload/config.php`, `upload/admin/config.php`, `upload/api/config.php` — generated from `.env` at boot; read them, never edit (*Generated files* below) |
| Store URL | derived from `DOCKERCART_DOMAIN` + `DOCKERCART_HTTP_PORT`/`DOCKERCART_HTTPS_PORT` by `docker/store-url.sh` (`resolve_store_urls`); the value actually served is `HTTP_SERVER` in the generated `upload/config.php` |
| Admin login | `ADMIN_USERNAME` / `ADMIN_PASSWORD` in `.env`. It only bootstraps the account while `oc_user.password` is the `PASSWORD_PLACEHOLDER` sentinel — a password changed in the admin UI wins over `.env` |
| DB access | app `DB_USERNAME`/`DB_PASSWORD`/`DB_DATABASE`/`DB_PREFIX`, server `MARIADB_USER`/`MARIADB_PASSWORD`/`MARIADB_ROOT_PASSWORD`; `make mariadb` for the CLI |
| Store settings | `oc_setting` rows with `code='config'` — DB only, never a PHP file (*Store settings* below) |
| Admin UI labels | the admin user's language (English on a fresh install), so templates and the panel titles you grep for are English |

Admin UI edits need **no cache clear and no restart**: `Template\Twig` renders with
`auto_reload`, so a saved `.twig` is live on the next request.

Rendered admin markup without a browser (every admin URL needs the `user_token` from the
login redirect):

```bash
BASE=$(sed -n "s/^define('HTTP_SERVER', '\(.*\)');$/\1/p" upload/config.php)
jar=$(mktemp)
curl -s -c "$jar" "${BASE}admin/index.php" -o /dev/null
token=$(curl -s -b "$jar" -c "$jar" -o /dev/null -w '%{redirect_url}' \
  -X POST "${BASE}admin/index.php?route=common/login" \
  --data-urlencode "username=$(sed -n 's/^ADMIN_USERNAME=//p' .env)" \
  --data-urlencode "password=$(sed -n 's/^ADMIN_PASSWORD=//p' .env)" | sed 's/.*user_token=//')
curl -s -b "$jar" "${BASE}admin/index.php?route=catalog/product/edit&product_id=1&user_token=$token"
```

`dockercart.local` resolves through `/etc/hosts` on dev hosts; otherwise use the pattern
from `tools/snapshots/*.sh`: request `http://127.0.0.1:${DOCKERCART_HTTP_PORT:-8080}`
with `-H "Host: ${DOCKERCART_DOMAIN}:${DOCKERCART_HTTP_PORT:-8080}"`.

For pixel checks, `chromium-browser` is installed on the dev host: run it with
`--headless=new --no-sandbox --remote-debugging-port=9222 --user-data-dir=/tmp/dc-chrome`,
log in through the `username`/`password` form on `/admin/index.php`, then drive it over
CDP (Node 24 ships a global `WebSocket`; this repo has no Playwright/Puppeteer).
`Page.captureScreenshot` clips in *page* coordinates — scroll the element into view and
capture the full viewport instead. For storefront/checkout comparisons use
`tools/snapshots/` (below), not ad-hoc browser runs.

## Generated files — do not hand-edit

These are written at container start by `docker/entrypoint.sh` from `.env` and overwritten on
every boot:

- `upload/config.php`, `upload/admin/config.php`, `upload/api/config.php` — app configs
- `robots.txt`, `sitemap.xml` — `robots.txt` is seeded once (the admin owns it afterwards);
  the only thing the entrypoint still repairs is a `Sitemap:` line whose host is the
  `dockercart.local` placeholder or the store's own host with a stale scheme/port
  (`store_robots_fix_sitemap`, see the store-URL invariant below). A *missing* file is
  reseeded honouring `config_indexing_status` (0 → `Disallow: /`), which is why
  `ensure_robots_txt()` runs after `wait_for_mysql` — it reads settings and the URL.
- `storage/vendor/` — Composer deps
Change behavior by editing `.env` (then `make restart`) or the entrypoint heredoc / Tailwind
input (`tools/tailwind/tailwind-input.css`), not the generated files. For code changes
(Twig, PHP, JS, CSS), just edit the files — no restart needed.

`tailwind.css` is built from `tools/tailwind/tailwind-input.css` via `npm run build:css`
and **is tracked in git** — commit it alongside any CSS/Twig changes that introduce new
Tailwind utilities so the built output stays in sync.

## Database & migrations

- Base schema: `docker/mysql/init.sql` (regenerate from a running DB via `make dump-init` —
  it strips `DEFINER=...` and the `config_encryption` value; creates a `.bak.*` first).
  **Do not edit `init.sql` by hand** — it is a generated dump, always regenerated from a
  live DB with `make dump-init`. Apply changes via migrations instead.
- Migrations: `docker/mysql/migrations/YYYYMMDD_short_description.sql`. An optional
  same-name `.php` file is a data migration, executed immediately after the SQL and
  tracked under its own filename in `oc_schema_migrations`.
- Migrations **must be idempotent** (`CREATE TABLE IF NOT EXISTS`, `ADD COLUMN IF NOT EXISTS`)
  and use `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`.
- Apply migrations with `make start` (entrypoint) or `make migrate` (running `mariadb`
  container). Both use `scripts/run-migrations.sh`, which records applied SQL/data files
  in `oc_schema_migrations` and skips repeats. `make update` uses the same protocol in
  `update.sh`; use it for normal upgrades.
- DB CLI: `make mariadb`. Backup/restore: `make backup`, `make restore`.
- Credentials come from `.env` too: app `DB_USERNAME`/`DB_PASSWORD`/`DB_DATABASE`,
  server `MARIADB_USER`/`MARIADB_PASSWORD`/`MARIADB_ROOT_PASSWORD` (there is **no**
  `MYSQL_ROOT_PASSWORD`). One-off query without parsing `.env` or guessing root creds:
  `docker compose exec -T mariadb sh -c 'MYSQL_PWD=$MARIADB_PASSWORD mariadb -u"$MARIADB_USER" "$MARIADB_DATABASE" -N -B -e "SELECT COUNT(*) FROM oc_product"'`
- Configurable product variants use a denormalized `oc_product_variant.variant_hash`
  column (unique per `product_id`) for O(1) `resolveVariant()` lookups. The hash is
  built by `ProductConfigurable::buildVariantHash()` / `buildVariantHashFromValues()` from
  option_value IDs ordered by option_id; `rebuildVariantHashes($product_id)` regenerates
  them after `setConfigurableOptions`. Changing the hash format is a **breaking change**.
  See `docs/guide.md` §11 for the full data model.

## Product pricing & multi-currency

- Products are **multi-currency aware**: `oc_product.currency_id` holds the currency a
  product's `price` — and all of its variant, option and customer-group prices — is
  denominated in. `0`/`NULL` means the store default currency (`config_currency`).
- **Always normalise to the base currency** before formatting, summing or comparing:
  `Cart\Currency::convertProductPrice($amount, $product_currency_id)`
  (`upload/system/library/cart/currency.php`). `Currency::format()` treats its input as
  base currency. The storefront, the Manticore index (`dockercart_search`) and order line
  math (`ModelSaleOrder`) all follow this rule — do the same in new pricing code.
- **Quantity tiers resolve to the deepest satisfied tier on every path**, never to the
  first row of a bulk map: a shop that advertises «5+ — 442 730 ₴» on the product page
  must charge 442 730 ₴ in the cart and the order (a 5-unit line once got the 2+ tier
  because the bulk map is ordered `quantity ASC`). The single-line lookup
  (`ProductConfigurable::getVariantDiscountPrice()`), the bulk picker
  (`ProductPricingCalculator::pickVariantDiscount()`), the storefront subtotal JS and the
  admin order recalculation are one rule, pinned by `tools/tests/cases/pricing_tiers.php`.
- **The «Вместе дешевле» bundles (and any new price-summing block) go through
  `PricePresenter` per member too**: a bundle with a «цена по запросу» member shows the
  label instead of a number and drops the sum/discount/«you save» —
  `checkout/cart/addBundle` refuses such a bundle (`error_call_for_price`), so an add
  button there was a lie. The footer renders **one** `product/partials/cfp_bundle.twig`
  control for the whole set, not N identical buttons: its modal lists all unpriced members
  and sends only `bundle_id`, which `dockercart_cfp_request/request` re-resolves
  server-side into one zero-priced order line per unpriced member via
  `Dockercart\Catalog\CfpRequest`. Per-item CFP controls (`compare_cfp.twig`,
  variant-aware via `cfp_variant_id`) stay for cards and the comparison table. Totals of
  fully priced bundles are the **sum of `unit_price_taxed`** (base currency, tax applied),
  never a second currency conversion and never a second tax pass.
- **Never loop `ProductPricingCalculator::calculate()` over variants or products.**
  Use `calculateVariants()` (every variant of one product — the product page),
  `calculateLines()` (bulk, read-only display — bundle members, cross-sell) or
  `calculateForLines()` (cart/order, adds the BXGY layer). The single-item call
  costs ~8 queries; the loop over 32 variants cost 490 on every page view.
  `ProductConfigurable`/`ProductPricingCalculator` cache their reads in a
  request-scoped static memo — any new *writer* of variant/configurable data
  must start with `self::flushRequestMemo()` (`variant_price_bulk.php` guards
  both rules).
- **A price on a storefront surface goes through `Dockercart\Catalog\PricePresenter`**
  (`upload/system/library/dockercart/catalog/price_presenter.php`) — base currency, special,
  tax, guest visibility (`config_customer_price`), «цена по запросу» and availability in one
  tested place. Do not write `$tax->calculate(...)` into a controller: a test fails when the
  count of raw calls grows (budget in `tools/tests/cases/price_presenter.php`). Note the
  contract: a **product row** from `ModelCatalogProduct` is already normalised (never convert
  it again — it still carries `currency_id`), while an **override** passed as
  `['base' => …]` is in the product's currency and *is* converted (`currency_id => 0` says
  "already base"). See `docs/guide.md` §29.
- The admin REST API accepts `currency_id` on `POST`/`PUT`/`PATCH /v1/products` and returns
  it on every product resource (`Product` schema) and on `GET /v1/products/{id}/variants`
  (`VariantList`). `GET /v1/meta/currencies` maps the id to `code`/`value`. API prices are
  returned **as stored, in the product's own currency** (4-decimal strings) — the API never
  converts them.

## Landing pages (drag & drop sections)

- **Advanced Description is a separate lightweight subsystem** for product,
  category, manufacturer and blog post description slots — it does not use
  `oc_landing` or the Page Builder. Its six section types, presets and normalisation
  live in `Dockercart\Description\Sections`; see `docs/guide.md` §24. Blog posts no
  longer have a Page Builder mode: the one-time data migration converts old
  post-owned landings before removing the legacy columns.

- `design/landing` builds ad-hoc pages from **sections**, not from layout zones.
  `upload/system/library/dockercart/landing/blocks.php` (`Dockercart\Landing\Blocks`)
  is the single source of truth: code → palette group + field schema + defaults.
  The admin builder, the admin model (which normalises every saved block) and the
  storefront renderer all read it — never hard-code a block list anywhere else.
- A block's translated copy lives in `oc_landing_block_description.content`
  (JSON per language); everything else (images, ids, colours, visibility) lives
  in `oc_landing_block.settings`. `localized` on the field decides which is which.
- Adding a block = registry entry + `catalog/view/theme/dockercart/template/landing/blocks/<code>.twig`
  + data enrichment in `ControllerLandingPage::enrichBlock()` + label keys in the
  three admin locales, then `npm run build:css` (Tailwind scans PHP/Twig) and
  `make test` (`tools/tests/cases/landing_blocks.php` guards the registry).
- Storefront: `index.php?route=landing/page&landing_id=N` served at the page's
  own SEO keyword (`oc_seo_url`, query `landing_id=N`; `lp-<id>` fallback).
  Drafts are reachable only through an HMAC preview token
  (`Dockercart\Landing\Url`, key = `config_encryption`).
- Prices in product blocks go through `Cart\Currency::convertProductPrice()`
  (`Dockercart\Catalog\ProductCards`) — same multi-currency rule as everywhere else.
- `chrome = bare` hides the theme nav/footer with a CSS override inside
  `landing/page.twig`; do not fork `common/header.twig`/`footer.twig`.
- "Use as store home page" writes `config_landing_home_id` via
  `ModelSettingSetting::updateSetting()` (never `editSetting('config', …)`).
- Full data model, builder protocol and verification steps: `docs/guide.md` §22.

## Compare with similar (product page)

- The comparison table is **precomputed**, never built on a page hit: the
  scheduler task `dockercart_similar_index` writes scored pairs to
  `oc_dockercart_product_similarity` and ready per-language payloads to
  `oc_dockercart_product_compare`. `ControllerProductProduct` reads one payload
  plus one bulk product query — do not add attribute parsing to the storefront
  path (that is the whole point of the payload).
- Ordering, value/unit parsing, direction dictionary and the `best` flags live in
  `upload/system/library/dockercart/catalog/comparison.php`; scoring weights and
  caps live in `.../similarity.php` as constants (like `Webhook\Delivery::limits()`).
  The worker and the cold-path fallback both call the same classes.
- Enable/disable is a **tri-state per category** (`oc_category.compare_block`:
  `inherit|on|off`, deepest explicit value wins up `oc_category_path`) gated by
  the module master switch. Rules: `Dockercart\Catalog\CompareVisibility`.
- A product with no attributes (or only identity ones) shows **no block**; the
  worker deletes such payloads.
- Per-attribute rules live in `oc_attribute.compare_direction`
  (`auto|higher|lower|neutral|hide`), written **only** through
  `Dockercart\Catalog\AttributeRules` (module panel + attribute form). Pass them
  to `Comparison::buildPayload()` as the 5th argument, loaded once per run /
  page build (`AttributeRules::load()`), never per product. `hide` removes the
  row from the table but **not** from similarity scoring, and saving a rule must
  invalidate the payloads (a hidden row changes the visible row set).
  `tools/tests/cases/compare_attribute_rules.php` guards the vocabulary and the
  wiring.
- The **attribute rules and the unit catalogue are editable in bulk** too:
  *Export CSV* / *Import CSV* on both panels (`attribute_id,direction` and
  `unit_code,family_code,factor,synonyms,status,sort_order`). The format, header
  aliases and row parsing live in `Dockercart\Catalog\CompareCsv`; imports are
  all-or-nothing, units upsert on `unit_code`, and rules go through
  `AttributeRules::parse()` (strict — a typo is an error, not a silent `auto`).
  `tools/tests/cases/compare_csv.php` guards the contract.
- "Сравнить все" **replaces** the session compare list in one request
  (`product/compare/replace`), viewed product first. Never re-add the columns one
  by one: `product/compare/add` evicts the oldest entry at its 4-item cap, which
  silently drops the viewed product. Mixed categories are expected — the
  comparison page groups columns into per-category sections.
- A compared product without a price must render the call-for-price control
  (`product/partials/compare_cfp.twig`), never `0 ₴` and never a cart button —
  reuse `Controller::callForPriceViewData()` and the per-product
  `oc_product.call_for_price` flag exactly like the product page and the cards.
- Units are compared by **family** (`Comparison::UNIT_FAMILIES` +
  `magnitude()`), not by unit string: `512 ГБ` vs `1 ТБ`, `1 рік` vs
  `12 місяців`. Comparing raw unit strings made the smaller value look like the
  best cell. The dictionary (`direction()`) is only the `auto` default — a wrong
  guess is fixed by a rule, not by a bigger regex.
- The block cache follows `config_product_cache_status`; its key carries
  `dockercart_compare_index_stamp`, which the worker bumps (it lives under its own
  `oc_setting.code`, so the module form's `editSetting` cannot wipe it). Payloads
  also carry an `owner_modified` and a `settings` fingerprint (columns/rows/min
  score, normalised once in `Similarity::payloadSettings()`) — a mismatch sends the
  page through the live build, so never fork that normalisation.
- Schedules are presets from `DockercartScheduler::SCHEDULES` (+ `SCHEDULE_LABELS`),
  never raw cron strings in a form or a migration: the scheduler page and every
  module form render the same list, and the task row
  (`oc_dockercart_scheduler_task.cron_schedule`) is the only place the value
  lives. `tools/tests/cases/compare_schedule.php` fails the build if the list and
  the daemon's `PRESET_INTERVALS` drift apart.
- `install()`/`uninstall()` must go through the shared scheduler
  (`$registry->get('dockercart_scheduler')` → `registerTask()`/`unregisterTask()`).
  `Model` has no `__isset`, so an `isset($this->dockercart_scheduler)` guard
  silently skips the registration — use an `instanceof` check instead.
- Contract, scoring formula and verification: `docs/guide.md` §28. Rebuild with
  `docker compose exec -T apache php /var/www/html/bin/dockercart_similar_index.php`
  (the scheduled task is incremental; `--full` forces a whole-catalogue sweep, the
  admin button does the same above `Similarity::SYNC_LIMIT` in the background).

## Storefront object cache (Redis)

- Reference data that cannot change inside a request is cached by the **catalog** model and
dropped by the **admin** model that writes the table — add the `cache->delete()` in the
same commit as the read cache, or the storefront serves a stale layout / a payment method
that was just uninstalled for up to an hour. Current pairs (see `docs/guide.md`,
*Cache & Redis*): `layout.*` (four layout columns per page, `'route' LIKE route` = scan),
`module.*`, `banner.*`, `extension.*`, `event.catalog`.
- `Cache::set($key, $value, $expire = null)` honours the TTL now (it used to be dropped, so
everything lived 3600 s). Anything that must happen **once a day** (auto-renew markers,
`86400`) depends on this — do not "simplify" the third argument away.
- `Cache::delete($prefix)` takes a **prefix** and returns the number of dropped entries. The
Redis adaptor walks the keyspace with `SCAN` and stops only when the **cursor** is back to `0`:
an empty batch mid-walk is normal (phpredis returns `[]` then, and under the default
`SCAN_NORETRY` it never returns `false`), so a `while ($batch = scan(…))` loop silently
skipped every key it had not seen yet — the invalidation reported success and the entry
stayed for the whole TTL. `tools/tests/cases/cache_delete_scan.php` pins the walk, the
1000-key `DEL` chunks and the dedupe; `bin/dockercart_cache_bust.php` prints the per-prefix
counts so a "dropped 0" shows up in the deploy log.
- Do **not** cache `oc_setting` (the settings form rewrites ~100 keys per save) or
`customer_group` (a stale `discount_percent`/`markup_percent` is a wrong price).
- **SQL migrations cannot call those admin models.** `scripts/run-migrations.sh` and `update.sh`
run `bin/dockercart_cache_bust.php` after applying anything, which drops the five prefixes (never
`FLUSHDB` — sessions may live in the same Redis). `tools/tests/cases/reference_data_cache.php`
scans `upload/` for writers of those tables: a new one without `cache->delete()` fails the build.
- Per-request housekeeping belongs in a scheduler task, not in a library constructor:
`Cart\Cart` no longer runs `DELETE … cart` / `DELETE … order_claim` on every page
view — the hidden `cart_gc` task (`bin/dockercart_cart_gc.php`, hourly) owns them.
Same pattern for `session_gc`.

## Store settings (`oc_setting`) — save semantics

- `editSetting($code, $data)` **deletes ALL rows with that `code` first**, then re-inserts
  only the POSTed keys — so it is safe ONLY when `$data` carries the complete key set for
  that code (the full store-settings form in `setting/setting.php` / `setting/store.php`).
- For partial saves (a settings page that manages a subset of `config_*` keys, e.g.
  `catalog/review_setting.php`), use `updateSetting($code, $data)` from
  `upload/admin/model/setting/setting.php` — it upserts only the given keys and leaves
  everything else intact.
- **Never call `editSetting('config', ...)` with a subset of config keys** — it wipes ~100
  store settings (`config_limit_admin`, `config_currency`, `config_language`, ...). The
  first symptom is blank 500s on every admin list page (`DivisionByZeroError` in
  pagination from the missing `config_limit_admin`). Restore from `docker/mysql/init.sql`
  if it happens (dump uses mysqldump escaping: `\"` in the dump = plain `"` in the DB).
- Error-display toggles live in `oc_setting` (`code='config'`): `config_error_display`,
  `config_error_log`, `config_error_filename` — set them in the DB (Settings → Server tab
  or the admin "Display Errors" checkbox), not in code. PHP `display_errors` in the image
  is `Off` (`docker/php.prod.ini`, baked into the image).

## Webhooks (outbound events)

- Subscriptions live in `oc_dockercart_webhook_subscription`, queue rows in
  `oc_dockercart_webhook_delivery` (the **outbox**). Queue rows are written by
  `Dockercart\Webhook\Dispatcher::emit()` **inside the business transaction**, next to
  the data change — never send HTTP from a request.
- The dispatcher must stay transaction-free and exception-free (it logs to
  `storage/logs/webhook.log`): a webhook problem may never roll back an order or a
  stock movement. It never opens its own `START TRANSACTION`.
- Delivery is the scheduler task `webhook_deliver` (`bin/dockercart_webhook_deliver.php`,
  every minute, hidden from the scheduler UI). Retries: 1 m / 5 m / 30 m / 2 h / 12 h;
  `410` disables the subscription, 4 consecutive failures auto-disable it.
- `stock.changed` is emitted from `DockercartWarehouse::journalMovement()` — the only
  writer of `oc_warehouse_stock_movement`. Do **not** insert movement rows directly
  (that skips the event); call `journalMovement()` instead.
- Subscription secrets are encrypted with `config_encryption` and returned exactly once
  (create/rotate). Webhook URLs are SSRF-checked at save **and** re-resolved at send
  (`Dockercart\Webhook\Ssrf`); `WEBHOOK_ALLOW_PRIVATE=1` is a development-only env
  override for the worker.
- Adding an event: flip it to `implemented` in `webhook/events.php`, call `emit()` before
  the `COMMIT` with the version id captured from `getLastId()` at that moment, and
  document it in `docs/guide.md` §18. Then extend `tools/tests/cases/webhook_emit_anchors.php`
  so the new anchor is guarded too.
- Retry classification (`Delivery::isPermanent()`), the backoff table and the global limits
  (`Delivery::limits()`) live in the library, not in the worker — that is what makes them
  testable. Keep the worker as a thin send/journal loop.

## Security invariants (do not regress)

- **The `guest_cart` cookie is not a session id.** `Cart\Cart` recovers a guest
  cart after session rotation through `Dockercart\Security\GuestCart`: the cookie
  holds a random 256-bit token, the token hash (SHA-256) maps to the session in
  `oc_guest_cart`, and only `cart_gc` (30 days) deletes rows. Never write
  `OCSESSID` into a cookie again — the storefront and the admin panel share the
  session name/storage, so that cookie is an admin credential. APIs drop both
  `guest_cart` and the legacy `cart_session` before `Cart\Cart` is built.
- **`Secure` follows the request, not the config.** Use
  `Request::isSecure()` (`HTTPS=on/1` or `X-Forwarded-Proto: https`) for every
  cookie; never `config_ssl` / `DOCKERCART_SSL_ENABLED` (those describe the
  public URL, and the request may still be plain HTTP).
- **Every state-changing storefront endpoint validates CSRF.** Checkout (one-page)
  and the Call-for-Price order endpoint read the token from the JSON body
  (`csrf_token`) or `X-CSRF-Token`; `confirm` is POST-only. The storefront
  publishes `window.dcCsrfToken` from `common/header`.
- **Custom CSS/JS in the theme is superuser-only** (`Cart\User::isSuperuser()`),
  and a non-superuser save must copy the stored values back —
  `editSetting('dockercart_theme', …)` replaces every row of the code.
- **CSV exports go through `Dockercart\Admin\Csv`** (`cell()/line()/write()`);
  formula-leading values are apostrophe-prefixed. Never call `fputcsv()` with
  raw user data.
- **Admin API JSON is escaped like a form post** for every field the panel
  renders unescaped (`Serializer::encodeTextWithin()` on write,
  `decodeText()` on read). `image` is a `path` rule, `tracking_number` an
  allowlist, `no_html` also rejects control characters.
- **Admin nginx logs never contain `user_token`** (`/admin` queries are dropped,
  the rest is masked; the Referer loses its query). Logs are `0640`, backup
  dumps `0600`.

## Admin permissions & roles

- `oc_user_group.permission` holds two route lists: `access` (page opens) and `modify`
  (changes save). `startup/permission.php` gates routes on `access`.
- **Administrator (`user_group_id = 1`) is an implicit superuser** — `Cart\User::hasPermission()`
  always returns `true`. Do **not** write migrations that append new routes to the admin
  group; they are unnecessary.
- Standard roles are defined once in `upload/system/library/dockercart/roles.php`
  (`DockercartRoles`): sales manager, support operator, content manager, marketer, courier,
  storekeeper, accountant. **Added an admin controller? Add its route to the matching
  template(s)** there — that is the replacement for the old "grant route to Administrator"
  migrations. Groups are created on demand (Users → User Groups → "Create standard roles",
  idempotent via `oc_user_group.template_code`).
- Action-level permissions are capability pseudo routes stored in the `modify` list and
  checked with `Controller::userCanModify('sale/order', 'sale/order/status')` (parent route
  OR capability). Current capabilities: `sale/order/status`, `sale/order/shipment`. A third
  JSON key is **not** an option — the JSON repair migrations rebuild the document as
  `{access, modify}` and would drop it.
- Read-only/limited roles must not see editing UI: pass `can_edit` / `can_status` /
  `can_shipment` flags to the template instead of letting actions fail server-side.
- **Admin REST API** (`/api/v1/…`) has no permission model of its own: each key
  borrows the group's `access` (read) / `modify` (write) permissions. Endpoints are
  only reachable if they are listed in `Dockercart\Api\Routes::TABLE` together with
  the required route — adding a controller there *is* the permission grant.
  A key either belongs to an admin user (`oc_api_key.user_id > 0` — then it acts
  with the **current** group of that owner, and a disabled/deleted owner invalidates
  it) or is shared (`user_id = 0` — it uses the stored `user_group_id`).
  Keys are managed under **System → API → Keys** (sidebar: *System → API →
  Keys / Request log / Documentation* — the documentation is a **standalone
  page**: its own document, no panel chrome, but the panel session is still
  required) and per user in the **user form**
  (`user/user/api_key*` actions, gated by the `setting/api_key` permission).
  Errors are RFC 9457 problem documents (`application/problem+json`); single-resource
  reads emit `ETag` (validated via `If-Match` on writes, `Controller::assertPreconditions()`)
  and POST supports `Idempotency-Key` (`oc_api_idempotency`). `GET /v1/openapi.json`
  is the one public endpoint (documented data, no credentials); everything else needs a
  key. No settings endpoint exists by design (a partial
  `editSetting('config', …)` wipes ~100 options) and stock is only written through
  `DockercartWarehouse::setTotalQuantity()`; order status changes never accept `override`
  (a refused transition is `409 invalid_transition`).

## Code conventions (differ from typical PHP defaults)

- **Indentation: tabs** (enforced by `.php-cs-fixer.php` `setIndent("\t")`). Spaces will fail CI.
- `declare(strict_types=1);` at the top of new PHP files.
- OpenCart 3 MVC: load models with `$this->load->model('foo/bar')` — never instantiate models
  directly. DB access only via `$this->db->query()` — never raw `mysqli_*` or PDO. Load language
  with `$this->language->load()` before `$this->language->get()`.
- MVC paths:
  - Catalog: `upload/catalog/{controller,model,view/theme/dockercart/template,language}/{section}/{name}.{php,twig}`
  - Admin:   `upload/admin/{controller,model,view/template,language}/{section}/{name}.{php,twig}`
  - Admin REST API: `upload/admin/controller/api/{section}/{name}.php` (routed by the
    `api` app, wired in `upload/system/library/dockercart/api/routes.php`)
- Locales to keep in sync: `en-gb`, `ru-ua`, `uk-ua` (catalog and admin).
  Mirror any language string changes across all matching `{catalog,admin}/language/{locale}/` files.

## Frontend

- Tailwind CSS 3: `npm run build:css` (minified) or `npm run watch:css` (watch).
  Input `tools/tailwind/tailwind-input.css` → output `upload/catalog/view/theme/dockercart/stylesheet/tailwind.css`.
- ES6+ vanilla JS, **no jQuery** in storefront. Icons: Lucide (not Font Awesome).
- **Tooltips: always use Bootstrap `data-toggle="tooltip"`** with the hint text in `title`.
  A bare `title` (native browser tooltip) is **not** acceptable — it shows nothing here because
  the admin theme only initialises tooltips for `[data-toggle="tooltip"]` elements
  (`upload/admin/view/javascript/common.js`). Wrap the trigger in a `<span>` when it carries a
  Lucide icon:
  ```html
  <span data-toggle="tooltip" title="{{ help_text }}"><i data-lucide="help-circle" width="14" height="14" class="text-muted"></i></span>
  ```
- **The theme brand colour is a paid-theme feature.** `dockercart_theme_brand_color`
  (one hex value, normalised by `Dockercart\Catalog\BrandColor`) is published as
  `--dc-brand` / `--dc-brand-hover` / `--dc-brand-soft` / `--dc-brand-contrast` by the static
  `view/common/header/after` event — and **only** when the active theme directory is not the
  bundled `dockercart` one, whose palette is hard-coded. The admin form keeps the `PRO` badge
  and the free-theme state note; `tools/tests/cases/brand_color.php` guards the palette, the
  rule and the wiring.
- **Category images in the menu are a paid-theme feature too.**
  `dockercart_theme_menu_category_images` (0|1, default off, saved by the same theme-settings
  form right below the brand colour) is gated by `Dockercart\Catalog\MenuCategoryImages`,
  which delegates the free-theme rule to `BrandColor`: on a paid theme the header menu
  controllers add an 80×80 `category.image` thumb to every category node and the templates
  render it *instead of* the `icon` (no image → no picture); the effective flag rides in both
  tree cache keys (`category.menu.tree.v5`, `category.mobile.tree.v4`) so toggling applies
  immediately. Guarded by `tools/tests/cases/theme_menu_category_images.php`.

## Theme page schemes & thin themes

A paid theme may ship `catalog/view/theme/<directory>/scheme.json` — the layouts,
routes and modules its demo shows — and the store applies it from
**Design → Theme Page Schemes**. Every layout belongs to exactly one theme
(`oc_layout.theme`, never `''` — the platform default is `dockercart`,
`Dockercart\Layout\Resolver::DEFAULT_THEME`): a theme's composition lives next
to the other themes' layouts, switches with the store theme and is never merged
into it (`catalog/model/design/layout.php` matches only the active theme's
layouts; the legacy shared rows were migrated away by
`docker/mysql/migrations/20261222_no_shared_layouts.sql`).

- `Dockercart\Theme\Scheme` is the single validator: the importer and
  `module-packager.php` both use it, so a package that builds always applies.
  Only the four canonical zones exist; narrowing a route's zones is free,
  widening needs the theme's own `template/<route>.twig`.
- `Dockercart\Theme\Importer` (Design → Theme Page Schemes) resolves identity from
  `theme`/`scheme_key` and `scheme_theme`/`scheme_key`, never from ids in the
  file, and 3-way merges against the applied snapshot in `oc_theme_scheme`: an
  object the operator edited is kept and reported, `reset` is the override.
- **Banners are content, not theme.** A scheme declares keys with localised name
  hints; the operator binds them to real banners. An unbound key skips its module
  — never fail the apply because a demo banner is missing.
- The importer owns no SQL: it talks to `Dockercart\Theme\Repository`
  (`admin/model/design/theme_scheme.php`), which composes `design/layout` and
  `setting/module` so their cache deletes keep covering the storefront. Raw SQL
  there is limited to per-store `oc_layout_route` rows and `oc_theme_scheme`
  (documented in `tools/tests/cases/reference_data_cache.php`).
- **Thin themes**: `Template\Twig` renders through
  `Dockercart\Template\ThemeLoader` when `template_base_directory` is set
  (`theme_<code>_base`, written by the theme's `install()` from `scheme.json`).
  It resolves the page *and* includes against `[active theme, base theme]` in both
  directions; base-layer templates must therefore include with a full theme path.
- Write the reference document with no ids: `docker/mysql/init.sql` names the
  demo banners a scheme can target (`Slideshow on the Homepage`, …).
  Details: `docs/guide.md` §35.

## Admin empty states

- Admin lists render `common/empty_state.twig`, which resolves its artwork with
  `{% include 'common/empty_icons/' ~ icon ~ '.twig' %}`. A missing icon is a Twig
  `LoaderError` **only when the list is empty**, so it looks fine on seeded data and
  breaks on a fresh/demo DB.
- Adding an empty state = `with { icon: 'name', … }` (icon must be a **quoted literal**)
  plus `upload/admin/view/template/common/empty_icons/name.twig` — self-contained SVG, 200×200,
  gradient ids prefixed by the icon name to stay unique across icons. `default.twig` is the
  fallback used when `icon` is omitted.
- `tools/tests/cases/empty_state_icons.php` fails the build when a referenced icon file is
  missing, when the icon argument is not a literal, or when svg ids collide.
- `Template\Twig::render()` appends render failures to `storage/logs/error.log` (and exits
  non-zero) — with `display_errors=Off` that file is the only trace of a blank page.

## Blog post autosave

- **Only the blog post form** autosaves (`data-autosave="1"` plus
  `data-autosave-*` options on its `<form>` in
  `extension/module/dockercart_blog_post_form.twig`; the module
  `view/javascript/dockercart_autosave.js` is loaded by that form's controller).
  The browser re-posts the form to its own action once a minute — there is **no**
  autosave branch in the controller. The payload includes the Advanced Description
  mode flag and hidden section JSON as well as the classic TinyMCE content.
  Nothing global is wired: the shared header
  and the Settings page are untouched, so a second form must not silently opt in
  (`tools/tests/cases/admin_autosave.php` enforces the single-template rule).
- Switch: `module_dockercart_blog_post_autosave` in the blog settings
  (Extensions → Modules → DockerCart Blog → *Autosave article descriptions*,
  default **on**) resolved by `Dockercart\Admin\Autosave::enabled()`; cadence is
  the fixed `Autosave::INTERVAL` (60 s). Only existing articles are saved
  (`/add` routes and actions without an `*_id` parameter are skipped) and the
  operator always sees the outcome in a status label inserted before the form's
  Save button (“Unsaved changes” → “Saving…” → “Autosaved at HH:MM”, red
  “Not saved: <message>”). Details: `docs/guide.md` §23.

## Custom files & `make update`

`make update` runs `git pull` then re-applies migrations. It **aborts on modified tracked files**
(it checks `--untracked-files=no`, so new untracked files are fine). Don't edit core files
directly — use OCMOD or event hooks. For your own files, use a gitignored prefix so the repo
stays clean: `custom_*`, `dockercart_custom_*`, or `dc_custom_*`. For files you can't rename,
add them to `.git/info/exclude` (local-only). Override the dirty check with `ALLOW_DIRTY=1 make update`;
skip migrations with `SKIP_MIGRATIONS=1 make update`.

## Agent workflow

- **Never restart containers for code changes.** All app code lives in bind-mounted volumes
  (`upload/`, `storage/`). Edits on the host are instantly visible inside the running
  containers. Restarting is only needed after `docker-compose*.yml` changes, image rebuilds,
  or `.env` modifications — not for PHP/Twig/JS/CSS edits.

- **Ask before irreversible changes.** Always confirm with the user before performing actions
  that are hard or impossible to undo: `make clean`, database drops/deletes, force-pushing, deleting tracked files, etc. Propose the action,
  explain consequences, and wait for approval.

When working through a `todowrite` task list, after finishing all items the agent must
verify that each task was actually completed:

- Re-read modified files to confirm changes are correct and match the task requirements.
- Re-run relevant verification commands (lint, typecheck, tests) for each changed area.
- Do not mark a task `completed` or finish the session until every item has been verified
  and all checks pass.
- If verification fails, create a follow-up task to fix the issue rather than silently
  moving on.

## Releases — semantic-release owns these files

Releases are automated from `main` via `semantic-release` (`release.config.cjs`,
`.github/workflows/release.yml`). On push to `main` it bumps and commits:
`upload/VERSION`, `package.json`, `package-lock.json`, `CHANGELOG.md`, then tags `vX.Y.Z` and publishes
a GitHub Release. **Do not manually edit `upload/VERSION` or bump `package.json` version** —
semantic-release will conflict.

Commit messages must follow Conventional Commits — `commitlint` runs on PRs and on pushes to
`main` (`.github/workflows/commitlint.yml`, `commitlint.config.cjs`). Release mapping:
`feat:` → minor, `fix:`/`perf:`/`refactor:` → patch, `feat!:` / breaking → major.
Preview with `npm run release:dry-run`.

## Make commands worth remembering

- `make start` — interactive startup: picks Standalone/Traefik × none/self-signed/Let's Encrypt (remembers last mode in `.env`). Pass `start.sh` flags non-interactively: `make start ARGS="--traefik --le"`
- `make ftp` — attach optional FTP server (chrooted to `./upload/image`)
- `make shell` — bash into the `apache` container (where the app runs)
- `make scheduler-reload` — SIGHUP the scheduler for code reload without container restart
- `make logrotate-install` — (re)install the host logrotate rule for `docker/nginx/logs`
- `make retarget-check` — read-only domain audit (`scripts/domain-check.sh`, also part of
  `make doctor`): what still points at another host after a domain change — `.env` ports and
  explicit URLs, `robots.txt`/`sitemap.xml`, `oc_setting.config_indexing_robots`,
  `oc_store`, webhook endpoints, and content columns. Non-zero exit when something must be fixed
  (runbook: `docs/guide.md` §4 "Moving the store to another domain")
- `make logs-follow`, `make restart`, `make stop`, `make clean` (destructive: removes volumes)
- Container names are prefixed `dockercart_` (e.g. `dockercart_apache`, `dockercart_mariadb`).

## Behaviour snapshots (`tools/snapshots/`)

Before/after page captures are how "nothing changed" is proven here — the price
(§29) and quantity (§30) migrations were verified that way:

```bash
./tools/snapshots/storefront.sh /tmp/before        # guest pages + compare
./tools/snapshots/account-fixture.sh /tmp/before-a # signed-in pages, blog rail
./tools/snapshots/checkout-matrix.sh /tmp/before-c # one-page checkout, EUR
python3 tools/snapshots/normalize.py /tmp/before /tmp/before-n   # then diff -r
```

Diff after the refactor and **explain every remaining line**; live counters, the
cart badge and "Viewed on HH:MM" are the accepted noise. The scripts need the
`golden@fixture.local` customer (see `tools/snapshots/README.md`) and a cleared
`oc_cart` for comparable runs.

## Container logs — never tail stdout/stderr symlinks

- `nginx` official image symlinks `/var/log/nginx/access.log` → `/dev/stdout` and
  `error.log` → `/dev/stderr`. `apache` does the same: `ErrorLog /dev/stderr` +
  `CustomLog /dev/stdout` (`docker/apache.conf`), plus `/var/log/apache2/*.log` symlinks.
- `tail`/`cat` on such a path **blocks forever**: it waits for EOF on a pipe that never
  closes. Same reason `tail -f` without need hangs automation.
- Read container output via Docker instead: `make logs`, `make logs-follow`,
  `docker compose logs --tail=100 <service>`, `docker logs --tail=50 <container>`.
- Safe real files you MAY `tail` via exec: `/var/log/nginx/dockercart_*.log`
  (see `docker/nginx/conf.d/*.conf`) and app logs in `storage/logs/`.
- nginx logs are **bind-mounted to the host** (`./docker/nginx/logs`, see
  `docker-compose*.yml`): read them from the host, they are no longer symlinks and they
  survive container recreates. Rotation is host-side — `docker/logrotate/nginx` installed
  as `/etc/logrotate.d/dockercart-nginx` via `make logrotate-install`; the apache side
  rotates `storage/logs` from inside the container (`docker/logrotate/dockercart`).
  Don't add `copytruncate` there: the rule uses `nginx -s reopen` in `postrotate`.
  Never mount logging straight to `/dev/stdout` to "fix" growth — that is what the
  rotation rule is for.
- Before `tail`/`cat` of any unfamiliar path inside a container, check
  `readlink <path>` / `ls -la` first — if it resolves to `/dev/stdout` or `/dev/stderr`,
  stop and use `docker logs`.
- Never pipe `docker exec` to host `head` (`docker exec ... | head` hangs on SIGPIPE
  after `head` exits) — filter inside instead:
  `docker exec <container> sh -c '... | head -n 30'`. For non-interactive commands prefer
  `docker compose exec -T <service>` (as in `Makefile`) — plain `docker exec -T <container>`
  fails on podman hosts.
- **`docker/nginx/logs` ownership is repaired inside the container, never from git.** The
  directory is a bind mount and its host owner is not versioned, so a fresh clone has it
  owned by the deploy user — while the root nginx master opens its logs by path. nginx runs
  with `cap_drop: ALL` (no `DAC_OVERRIDE` in `docker-compose.traefik.yml`), so it cannot
  create `error.log` there and restart-loops (`open() ".../error.log" failed (13)` →
  502/521). The nginx service therefore overrides `entrypoint` to `chown 0:0` the directory
  (plus `*.log`) before `exec /docker-entrypoint.sh` — `CAP_CHOWN` is granted. A host-side
  `chown -R 0:0` needs root, which the deploy user usually does not have. Do not "simplify"
  that entrypoint away, and do not rely on permissions surviving `git clone`.

## Deploy-config invariants (Traefik resolver, readiness)

- `TRAEFIK_CERTRESOLVER` (default `letsencrypt`) must name a resolver the **external**
  Traefik actually defines (`--certificatesresolvers.<name>.*`). A mismatch is silent on our
  side: Traefik logs `Router uses a nonexistent certificate resolver` and keeps serving
  `TRAEFIK DEFAULT CERT`, which the browser rejects and Cloudflare reports as **526**.
  - Change the default only together with `docs/guide.md` (env table + Traefik section) and
    `tools/tests/cases/deploy_config.php`, which fails the build when the compose default,
    the documented default and `.env.example` disagree.
  - `start.sh` preflights the name against the running Traefik
    (`scripts/traefik-resolver.sh`, shared with `health-check.sh` / `make doctor`) and
    aborts on a mismatch. It cannot decide when the proxy is not visible (another host,
    file-based config): it warns, and the served certificate is verified **after** `up`
    instead (`assert_edge_cert`, bounded by `CERT_TIMEOUT`). A default self-signed cert is a
    hard failure, "nothing on 443" only a warning.
  - Readiness waits for `mariadb`, `apache` **and** `nginx`; reporting success while nginx
    restart-loops was the reason a broken deploy looked green.
- HTTP-01 through a Cloudflare proxy works (the challenge path is not redirected), so
  DNS-01 / Cloudflare Origin Certificates are not required — but the zone's SSL mode must be
  **Full (strict)**, otherwise 526/521 appear even with a valid Let's Encrypt certificate.
- **Store URL is derived, never configured twice.** `docker/store-url.sh`
  (`resolve_store_urls`) turns `DOCKERCART_DOMAIN` + `DOCKERCART_HTTP_PORT` /
  `DOCKERCART_HTTPS_PORT` + `DOCKERCART_SSL_ENABLED` into `STORE_HTTP_URL` /
  `STORE_HTTPS_URL`; it is sourced by `docker/entrypoint.sh` (inside the image),
  `start.sh` and `health-check.sh`. `config.php` gets the resolved URLs as literals
  (marker injection, so CLI roles need no URL env). For the main store
  (`store_id = 0`) `config_url` / `config_ssl` are seeded in
  `upload/system/config/default.php` from those generated constants and are never
  stored in `oc_setting` (startup ignores legacy store-0 rows, the migration
  removes them, `ModelSettingSetting` refuses to write them). Additional stores
  keep their own `oc_store` / `oc_setting` URL rows. `config_ssl` builds every
  asset URL on an https page (`ModelToolImage`, `common/header`), so an http value
  there is a storefront full of blocked images. `DOCKERCART_SSL_ENABLED` is set to
  `true` literally by the TLS compose overrides (the mode is authoritative). The one
  exception to "explicit URL wins": a URL pointing at the template placeholder
  `dockercart.local` is ignored when `DOCKERCART_DOMAIN` names another host — that
  leftover is what made a live HTTPS store emit `http://dockercart.local` images and
  links. Never hand-write the URL into a new consumer; call the resolver, and keep
  `tools/tests/cases/store_url.php` green.
- **The `Sitemap:` line in `robots.txt` follows the store URL too.** A line whose host is
  the placeholder or the store's own host is rewritten to `<store URL>/sitemap.xml`
  (scheme and port included, so an HTTPS store never advertises http):
  `store_robots_fix_sitemap()` (`docker/store-url.sh`, container boot) and
  `Dockercart\Seo\Robots::normalise()` (admin page display + save, so the editor and the
  file can't disagree; the page prefers the **https** base when configured). Any other host is operator-chosen and untouched. `start.sh` also comments a
  placeholder `DOCKERCART_URL`/`DOCKERCART_HTTPS_URL` out of `.env` instead of only
  warning. Guarded by `tools/tests/cases/robots_sitemap.php` (bash and PHP
  implementations are compared byte for byte).
- **`sitemap.xml` advertises the same effective URL.**
  `upload/bin/dockercart_sitemap_generate.php` builds `<loc>`, hreflang alternates and
  the sitemap index through `Dockercart\Seo\StoreUrl::base()` (an https base wins
  when configured; for the main store both `config_url` / `config_ssl` mirror the
  effective `config.php` URL). The value comes from a
  `$store_url()` closure in that script; keep it in step with the robots rule above.
  The entrypoint also **regenerates** it when the effective store URL changes
  (`ensure_sitemap_matches_url`, state in `storage/.applied_store_url` — not in
  `oc_setting`, because the store-settings form saves via `editSetting('config', …)`,
  which deletes every `code='config'` row). Guarded by `tools/tests/cases/domain_move.php`.
- **A half-recreated stack is repaired, not reported.** podman-compose 1.6 removes
  **every other container of the project** during a partial recreate (`up --remove-orphans`
  does not compare them with the compose file) and never recreates them, so `up` exits 125
  while the surviving containers are healthy
  (`Error: "<project>_redis" is not a valid container, cannot be used as a dependency`).
  That is why the `up` call in `start.sh` must not be `set -e`-fatal and is followed by an
  existence check of `REQUIRED_CONTAINERS` plus one `up -d --no-build` repair. Don't
  "simplify" that back into a bare `up`; `tools/tests/cases/deploy_config.php` fails the
  build when the check or the repair disappears. Same story in `docs/guide.md` §1.

## Notes

- **New API endpoint checklist**: add it to `upload/system/library/dockercart/api/routes.php`
  (method, path, route, action, permission, `public` flag only for the OpenAPI document),
  implement the action under `upload/admin/controller/api/`, build single resources with
  `$this->respondResource()` and guard writes with `$this->assertPreconditions()` (so
  ETag/If-Match stay consistent), document it in `upload/api/openapi.json`, and reuse the
  admin model for the work (do not call HTML form controllers as API handlers).
  `upload/api/config.php` is generated by the entrypoint, so `docker/entrypoint.sh` and
  `docker/apache.conf` changes need `make restart`; nginx config is bind-mounted (reload only).
- **New customer (storefront) API endpoint checklist** — a *separate* application:
  add it to `upload/system/library/dockercart/api/store_routes.php` with a scope from
  `CustomerScopes`, implement the action under `upload/admin/controller/store_api/`, scope
  every query to `$this->customerPrincipal()`, document it in
  `upload/api/openapi-store.json` and follow `docs/guide.md` §21. Catalog-only models
  (extension totals/shipping/payment, `checkout/order`) are reachable through
  `Dockercart\Api\CatalogModels` and storefront *controllers* through
  `Dockercart\Api\CatalogControllers` (payment init), never by adding an admin copy;
  anything touching the cart must run inside
  `Dockercart\Api\StoreCart`/`StoreCheckout` (they own the cart
  session scope, the stock holds and the order write), and the payment execution
  step stays in `Dockercart\Api\StorePayment`. `make restart` needed only for
  `upload/store-api/config.php`-level changes, like the admin API.
- **New webhook event checklist**: catalogue entry in
  `upload/system/library/dockercart/webhook/events.php`, `emit()` inside the existing
  transaction right after the data write (version = `getLastId()` captured there), and a
  mention in `docs/guide.md` §18. The API surface (`/v1/webhooks`) needs no change — the
  catalogue feeds `GET /v1/webhooks/events`.
- `build.xml` is a leftover OpenCart ant build file — not used by this project; ignore it.
- `.opencode/`, `node_modules/`, `plan/`, `.cache/`, `.phpunit.cache/` are tool/local-only. Multi-step
  agent plans are written to `.opencode/plans/` (or the legacy `plan/` dir) — these are local
  scratch files, not part of the repo, and must never be committed.
- When a task needs 3+ steps or careful tracking, write the plan to
  `.opencode/plans/YYYYMMDD-HHMMSS-<short-slug>.md` (the date-time prefix keeps plans
  sorted chronologically). Treat it as a working scratchpad, then leave it on disk
  (gitignored) — do not commit it.
- `make start` on a machine without a database volume is an **installation**: `start.sh`
  points the wizard at that (no volume = first schema init) and it asks for the seed mode
  (`DOCKERCART_SEED_MODE=demo|clean`), then the summary prints the generated admin password
  exactly once. Every later start is unattended: generates configs, applies migrations,
  builds the Manticore index, fixes permissions — and stays silent about secrets. There is
  **no `/install` directory** — don't add one. In practice, `make start ARGS="--traefik --le"`
  (or the interactive menu option 6) is the usual entry point (Traefik mode).
- Use `mariadb` command instead of `mysql`
