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
 *   php /var/www/html/bin/dockercart_similar_index.php [--product=ID] [--language=all|ID] [--verbose]
 *
 * Exit codes:
 *   0 — success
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
	'verbose'    => false,
	'help'       => false,
);

foreach (array_slice($argv, 1) as $arg) {
	if ($arg === '--verbose' || $arg === '-v') {
		$options['verbose'] = true;
	} elseif ($arg === '--help' || $arg === '-h') {
		$options['help'] = true;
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
	echo "Usage: dockercart_similar_index.php [--product=ID] [--language=all|ID] [--verbose]\n";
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

	// Defaults required by the libraries
	$config->set('config_store_id', 0);
	$config->set('config_language_id', 1);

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
		. "...\n";

	$similarity = new Similarity($registry);

	$result = $similarity->rebuild(array(
		'product_id' => $options['product_id'],
		'languages'  => $options['languages'],
		'verbose'    => $verbose_fn,
	));

	$summary = sprintf(
		'products: %d, pairs written: %d, payloads: %d, no attributes: %d, category off: %d, batches: %d, %.2fs',
		(int)$result['products'],
		(int)$result['pairs'],
		(int)$result['payloads'],
		(int)$result['no_attributes'],
		(int)$result['category_off'],
		(int)$result['batches'],
		(float)$result['seconds']
	);

	echo '[dockercart-similar] done — ' . $summary . "\n";

	$log->write('[dockercart-similar] rebuild: ' . $summary);

	exit(0);
} catch (\Throwable $e) {
	fwrite(STDERR, '[dockercart-similar] ERROR: ' . $e->getMessage() . "\n");

	exit(1);
}
