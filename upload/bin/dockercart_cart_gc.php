#!/usr/bin/env php
<?php
/**
 * DockerCart Cart GC — CLI worker.
 *
 * Two housekeeping DELETEs used to run on **every** storefront page view,
 * inside `Cart\Cart::__construct()`:
 *
 *   DELETE FROM oc_cart        WHERE customer_id = 0 AND date_added < NOW() - 30 DAY
 *   DELETE FROM oc_order_claim WHERE date_added < NOW() - 1 DAY
 *
 * Both are pure janitor work — nothing on a page depends on them:
 *
 *   - the storefront addresses cart rows by `session_id` (or `customer_id` for
 *     a signed-in customer), so a 30-day-old guest cart is unreachable anyway;
 *   - a stale checkout claim does not block a new order: `ModelCheckoutOrder::
 *     addOrder()` only reuses a claim whose `order_id` points at an order
 *     younger than 15 minutes, and re-inserts its own claim otherwise.
 *
 * Running them per request meant a write transaction (and a binlog entry) for
 * every visitor, plus a scan on `oc_order_claim`, which has no index on
 * `date_added` before migration 20261212_cart_gc_task.sql. This worker owns
 * both, hourly.
 *
 * Registered as the system scheduler task `cart_gc` (hidden from the scheduler
 * UI — see migration 20261212_cart_gc_task.sql).
 *
 * Usage:
 *   php /var/www/html/bin/dockercart_cart_gc.php
 *
 * Exit codes:
 *   0 — success
 *   1 — failure (a purge failed; the other one may already have run)
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
	fwrite(STDERR, "This script must be run from CLI.\n");
	exit(1);
}

$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/';

$config_path = __DIR__ . '/../config.php';

if (!is_file($config_path)) {
	fwrite(STDERR, "[cart-gc] ERROR: config.php not found at {$config_path}\n");
	exit(1);
}

require_once $config_path;

require_once DIR_SYSTEM . 'startup.php';

// Same retention the per-request DELETE used.
const CART_GC_GUEST_CART_DAYS    = 30;
const CART_GC_ORDER_CLAIM_HOURS  = 24;

try {
	$db = new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT);

	$db->query(
		"DELETE FROM " . DB_PREFIX . "cart WHERE customer_id = '0' AND date_added < DATE_SUB(NOW(), INTERVAL " . (int)CART_GC_GUEST_CART_DAYS . " DAY)"
	);

	fwrite(
		STDOUT,
		'[cart-gc] Removed ' . (int)$db->countAffected() . ' guest cart row(s) older than ' . (int)CART_GC_GUEST_CART_DAYS . " day(s).\n"
	);

	// Guest-cart recovery tokens (`oc_guest_cart`, see
	// migration 20261215_guest_cart_token.sql) live exactly as long as the guest
	// cart rows they point at: a token whose cart is gone can only attach an
	// empty cart to a new session.
	$db->query(
		"DELETE FROM " . DB_PREFIX . "guest_cart WHERE date_modified < DATE_SUB(NOW(), INTERVAL " . (int)CART_GC_GUEST_CART_DAYS . " DAY)"
	);

	fwrite(
		STDOUT,
		"[cart-gc] Removed " . (int)$db->countAffected() . " expired guest cart token(s).\n"
	);

	$db->query(
		"DELETE FROM " . DB_PREFIX . "order_claim WHERE date_added < DATE_SUB(NOW(), INTERVAL " . (int)CART_GC_ORDER_CLAIM_HOURS . " HOUR)"
	);

	fwrite(
		STDOUT,
		'[cart-gc] Removed ' . (int)$db->countAffected() . ' stale order claim(s) older than ' . (int)CART_GC_ORDER_CLAIM_HOURS . " hour(s).\n"
	);
} catch (\Throwable $e) {
	fwrite(STDERR, '[cart-gc] FATAL: ' . $e->getMessage() . "\n");
	exit(1);
}

exit(0);
