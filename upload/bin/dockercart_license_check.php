#!/usr/bin/env php
<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
	fwrite(STDERR, "This script must be run from CLI.\n");
	exit(1);
}

// Fake minimal HTTP environment so OpenCart internals don't choke.
$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/';

$config_path = __DIR__ . '/../admin/config.php';

if (!is_file($config_path)) {
	fwrite(STDERR, "Config file not found.\n");
	exit(1);
}

require_once $config_path;

require_once DIR_SYSTEM . 'startup.php';

// Bootstrap enough of the engine for a CLI worker (mirrors the other
// scheduled workers: update_check, search_reindex, sitemap_generate).
$registry = new Registry();
$config   = new Config();
$config->load('default');
$config->load('admin');
$registry->set('config', $config);

$db = new DB(
	$config->get('db_engine')    ?: 'mysqli',
	$config->get('db_hostname')  ?: 'mariadb',
	$config->get('db_username')  ?: 'dockercart',
	$config->get('db_password')  ?: 'dockercart_password',
	$config->get('db_database')  ?: 'dockercart',
	$config->get('db_port')      ?: '3306'
);
$registry->set('db', $db);

// Load settings into Config so DockercartLogger reads its debug flag from the
// already-loaded configuration instead of a per-instance database fallback.
$query = $db->query("SELECT * FROM `" . DB_PREFIX . "setting` WHERE store_id = '0'");

foreach ($query->rows as $setting) {
	if (!$setting['serialized']) {
		$config->set($setting['key'], $setting['value']);
	} else {
		$config->set($setting['key'], json_decode($setting['value'], true));
	}
}

$licensing = new DockercartLicensing($registry);

echo '[' . date('Y-m-d H:i:s') . '] Starting license verification...' . "\n";

$populated = $licensing->autoPopulate();

echo '[' . date('Y-m-d H:i:s') . '] Auto-populated ' . $populated . ' new license(s)' . "\n";

$licenses = $db->query(
	"SELECT `module_code`, `license_key`, `sku`, `status`, `domain`, `frontend_blocked`
	 FROM `" . DB_PREFIX . "dockercart_license`"
);

$count = 0;
$errors = 0;
$blocked = 0;
$restored = 0;

foreach ($licenses->rows as $row) {
	$result = $licensing->validate($row['module_code'], true);

	if (!empty($result['valid'])) {
		$licensing->heartbeat($row['module_code']);

		if (!empty($row['frontend_blocked'])) {
			$licensing->enableExtension($row['module_code']);
			$restored++;
			echo '[' . date('Y-m-d H:i:s') . '] RESTORED: ' . $row['module_code'] . ' (license valid)' . "\n";
		}

		$count++;
	} else {
		$reason = $result['reason'] ?? 'unknown';
		echo '[' . date('Y-m-d H:i:s') . '] INVALID: ' . $row['module_code'] . ' reason=' . $reason . "\n";

		$blockable_statuses = ['revoked', 'expired', 'invalid'];
		$row_status = $db->query(
			"SELECT `status` FROM `" . DB_PREFIX . "dockercart_license`
			 WHERE `module_code` = '" . $db->escape($row['module_code']) . "'"
		);

		if ($row_status->num_rows && in_array($row_status->row['status'], $blockable_statuses, true)) {
			$licensing->disableExtension($row['module_code']);
			$blocked++;
			echo '[' . date('Y-m-d H:i:s') . '] BLOCKED: ' . $row['module_code'] . ' (frontend disabled)' . "\n";
		}

		$errors++;
	}
}

echo '[' . date('Y-m-d H:i:s') . '] Verification complete. ' . $count . ' valid, ' . $errors . ' invalid, ' . $blocked . ' blocked, ' . $restored . ' restored.' . "\n";

exit(0);
