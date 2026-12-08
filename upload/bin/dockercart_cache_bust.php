#!/usr/bin/env php
<?php
/**
 * DockerCart Cache Bust — invalidate the storefront reference-data cache.
 *
 * `layout_route`, `layout_module`, `oc_module`, `oc_banner`, `oc_extension` and
 * `oc_event` are cached by the catalog models (see docs/guide.md, "Cache &
 * Redis"). Every **admin** write drops the matching prefix from the model that
 * wrote the row, so the panel never leaves a stale entry behind.
 *
 * SQL migrations cannot call an admin model, though: a release that inserts an
 * `oc_event` row or an `oc_extension` entry would stay invisible on the
 * storefront for the whole cache TTL (3600 s). `scripts/run-migrations.sh` runs
 * this script whenever it applied at least one migration, so a deploy is never
 * served from a pre-migration cache.
 *
 * Only the reference prefixes are dropped — never `FLUSHDB`: the same Redis
 * instance may hold sessions (SESSION_ENGINE=redis) and the product cache.
 *
 * Usage:
 *   php /var/www/html/bin/dockercart_cache_bust.php [--quiet]
 *
 * Exit codes:
 *   0 — success (including "cache engine unreachable" — never block a deploy)
 *   1 — the cache adaptor could not be created at all
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
	fwrite(STDERR, "This script must be run from CLI.\n");
	exit(1);
}

// The prefixes the catalog models fill. Keep in sync with
// tools/tests/cases/reference_data_cache.php.
const CACHE_BUST_PREFIXES = array('layout', 'module', 'banner', 'extension', 'event');

$quiet = in_array('--quiet', $argv, true);

// Resolve the app root: inside a container it is /var/www/html, from a host
// checkout it is <repo>/upload next to this file.
$app_root = dirname(__DIR__);
$config_path = $app_root . '/config.php';

if (!is_file($config_path)) {
	fwrite(STDERR, "[cache-bust] ERROR: config.php not found at {$config_path}\n");
	exit(1);
}

require_once $config_path;

// `upload/config.php` is generated with absolute in-container paths. When this
// script is reached from a host checkout (scripts/run-migrations.sh can be run
// directly), the framework files are not there — and neither is the `redis`
// hostname. Skipping is correct: it is not a failure, the entries expire.
if (!is_file(DIR_SYSTEM . 'startup.php')) {
	if (!$quiet) {
		fwrite(STDOUT, "[cache-bust] SKIP: " . DIR_SYSTEM . " is not readable from here (run this in the apache container).\n");
	}

	exit(0);
}

require_once DIR_SYSTEM . 'startup.php';

try {
	$cache = new Cache(CACHE_ENGINE, 3600);
} catch (\Throwable $e) {
	fwrite(STDERR, '[cache-bust] ERROR: could not open the cache engine: ' . $e->getMessage() . "\n");
	exit(1);
}

$removed = 0;
$dropped = array();
$failed = array();

foreach (CACHE_BUST_PREFIXES as $prefix) {
	try {
		// The adaptor returns how many entries it actually removed: a prefix that
		// "dropped" nothing (0) is what a silent invalidation failure looks like in
		// the deploy log, instead of an unrecoverable success message.
		$dropped[$prefix] = (int) $cache->delete($prefix);
		$removed++;
	} catch (\Throwable $e) {
		$failed[] = $prefix . ' (' . $e->getMessage() . ')';
	}
}

if ($failed) {
	// A deploy must not fail because Redis blinked; the entries expire anyway.
	fwrite(STDERR, '[cache-bust] WARNING: could not drop: ' . implode(', ', $failed) . "\n");
}

if (!$quiet) {
	fwrite(STDOUT, '[cache-bust] Dropped ' . $removed . '/' . count(CACHE_BUST_PREFIXES) . ' prefix(es): ' . implode(', ', CACHE_BUST_PREFIXES) . ".\n");

	$counts = array();

	foreach ($dropped as $prefix => $count) {
		$counts[] = $prefix . '=' . $count;
	}

	fwrite(STDOUT, '[cache-bust] Entries removed: ' . ($counts ? implode(' ', $counts) : 'none') . ".\n");
}

exit(0);
