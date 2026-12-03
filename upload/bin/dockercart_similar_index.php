#!/usr/bin/env php
<?php
/**
 * DockerCart Similar Products Index — CLI worker.
 *
 * Rebuilds `oc_dockercart_product_similarity` (scored pairs) and
 * `oc_dockercart_product_compare` (prebuilt, per-language comparison payloads
 * the product page renders). Runs from the scheduler (`dockercart_similar_index`,
 * nightly) or by hand.
 *
 * The storefront never scores anything: it reads one prepared payload plus one
 * bulk product query. That is why all the parsing/ordering work lives here and
 * in Dockercart\Catalog\Comparison.
 *
 * Usage:
 *   php /var/www/html/bin/dockercart_similar_index.php [--product=ID] [--language=all|ID]
 *       [--full | --incremental] [--since=YYYY-MM-DD[ HH:MM:SS]] [--budget=SECONDS] [--verbose]
 *
 * Without --full/--incremental the mode is `auto`: incremental daily, a full
 * sweep whenever the last full run is older than Similarity::FULL_REBUILD_DAYS
 * (or the prepared payloads were invalidated). The sweep works in product
 * batches, saves its cursor after each one and stops when `--budget` (default
 * Similarity::RUN_BUDGET, 30 min) is spent — the next run resumes from that
 * cursor, so a 300k catalogue finishes over several nights instead of being
 * killed by the scheduler half-way.
 *
 * Exit codes:
 *   0 — success (also when another rebuild already holds the lock)
 *   1 — failure (config missing, bootstrap error, …)
 */

declare(strict_types=1);

use Dockercart\Catalog\Similarity;

if (php_sapi_name() !== 'cli') {
	fwrite(STDERR, "This script must be run from CLI.\n");
	exit(1);
}

// Fake minimal HTTP environment so OpenCart internals don't choke.
$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/';

$options = array(
	'product_id' => 0,
	'languages'  => array(),
	'mode'       => 'auto',
	'since'      => '',
	'budget'     => null,
	'verbose'    => false,
	'help'       => false,
);

foreach (array_slice($argv, 1) as $arg) {
	if ($arg === '--verbose' || $arg === '-v') {
		$options['verbose'] = true;
	} elseif ($arg === '--help' || $arg === '-h') {
		$options['help'] = true;
	} elseif ($arg === '--full') {
		$options['mode'] = 'full';
	} elseif ($arg === '--incremental' || $arg === '--changed') {
		$options['mode'] = 'incremental';
	} elseif (strpos($arg, '--since=') === 0) {
		$options['since'] = substr($arg, strlen('--since='));
	} elseif (strpos($arg, '--budget=') === 0) {
		$options['budget'] = max(0, (int)substr($arg, strlen('--budget=')));
	} elseif (strpos($arg, '--product=') === 0) {
		$options['product_id'] = (int)substr($arg, strlen('--product='));
	} elseif (strpos($arg, '--language=') === 0) {
		$value = substr($arg, strlen('--language='));

		if ($value !== 'all' && (int)$value > 0) {
			$options['languages'] = array((int)$value);
		}
	}
}

if ($options['help']) {
	echo "Usage: dockercart_similar_index.php [--product=ID] [--language=all|ID] [--full|--incremental] [--since=DATE] [--budget=SECONDS] [--verbose]\n";
	exit(0);
}

$config_path = __DIR__ . '/../config.php';

if (!is_file($config_path)) {
	fwrite(STDERR, "[dockercart-similar] ERROR: config.php not found at {$config_path}\n");
	exit(1);
}

require_once $config_path;

if (!defined('DIR_APPLICATION')) {
	fwrite(STDERR, "[dockercart-similar] ERROR: DIR_APPLICATION not defined\n");
	exit(1);
}

require_once DIR_SYSTEM . 'startup.php';

try {
	$registry = new Registry();

	// Config
	$config = new Config();
	$config->load('default');
	$config->load('catalog');
	$registry->set('config', $config);

	// Log
	$log = new Log($config->get('error_filename') ?: 'error.log');
	$registry->set('log', $log);

	// Event
	$event = new Event($registry);
	$registry->set('event', $event);

	// Loader
	$loader = new Loader($registry);
	$registry->set('load', $loader);

	// Database
	$db = new DB(
		$config->get('db_engine')    ?: 'mysqli',
		$config->get('db_hostname')  ?: 'mariadb',
		$config->get('db_username')  ?: 'dockercart',
		$config->get('db_password')  ?: 'dockercart_password',
		$config->get('db_database')  ?: 'dockercart',
		$config->get('db_port')      ?: '3306'
	);
	$registry->set('db', $db);

	// Cache
	$cache = new Cache($config->get('cache_engine') ?: 'file', (int)($config->get('cache_expire') ?: 3600));
	$registry->set('cache', $cache);

	// Defaults required by the libraries. `config_language_id` is deliberately not
	// set here: it is a runtime value (the request language), while `oc_setting`
	// stores the store default as `config_language` (a code). Hard-coding `1` made
	// the spec signal read `oc_product_attribute` rows of a language that may not
	// exist; Similarity::specLanguageId() resolves the default from
	// `config_language` instead.
	$config->set('config_store_id', 0);

	// Load all settings from DB (same as the catalog startup controller)
	foreach ($db->query("SELECT * FROM `" . DB_PREFIX . "setting` WHERE store_id = '0'")->rows as $result) {
		if (!$result['serialized']) {
			$config->set($result['key'], $result['value']);
		} else {
			$config->set($result['key'], json_decode($result['value'], true));
		}
	}

	$verbose_fn = $options['verbose']
		? static function (string $message): void {
			echo '[dockercart-similar] ' . $message . "\n";
		}
		: null;

	echo "[dockercart-similar] Rebuilding similarity index"
		. ($options['product_id'] ? ' for product ' . $options['product_id'] : ' for the whole catalogue')
		. " (mode: " . $options['mode'] . ")...\n";

	$similarity = new Similarity($registry);

	$result = $similarity->rebuild(array(
		'product_id' => $options['product_id'],
		'mode'       => $options['mode'],
		'since'      => $options['since'],
		'budget'     => $options['budget'] === null ? \Dockercart\Catalog\Similarity::RUN_BUDGET : (int)$options['budget'],
		'languages'  => $options['languages'],
		'verbose'    => $verbose_fn,
	));

	if (($result['skipped'] ?? '') === 'locked') {
		echo "[dockercart-similar] another rebuild is already running — skipped\n";

		exit(0);
	}

	$summary = sprintf(
		'mode: %s, products: %d/%d, pairs written: %d, payloads: %d, no attributes: %d, category off: %d, batches: %d, %.2fs%s',
		(string)$result['mode'],
		(int)$result['processed'],
		(int)$result['total'],
		(int)$result['pairs'],
		(int)$result['payloads'],
		(int)$result['no_attributes'],
		(int)$result['category_off'],
		(int)$result['batches'],
		(float)$result['seconds'],
		!empty($result['incomplete']) ? ' (time budget reached, continues on the next run after product ' . (int)$result['cursor'] . ')' : ''
	);

	echo '[dockercart-similar] done — ' . $summary . "\n";

	$log->write('[dockercart-similar] rebuild: ' . $summary);

	exit(0);
} catch (\Throwable $e) {
	fwrite(STDERR, '[dockercart-similar] ERROR: ' . $e->getMessage() . "\n");

	exit(1);
}
