<?php
/**
 * Data migration for 20261207_compare_unit_catalog.sql.
 *
 * Seeds the factory unit families once. `INSERT IGNORE` keeps operator edits
 * intact if the file is replayed by hand.
 */

declare(strict_types=1);

use Dockercart\Catalog\UnitCatalog;

$unit_library = '';

foreach (array(getenv('DC_APP_ROOT'), '/var/www/html', dirname(__DIR__, 3)) as $candidate) {
	if (!is_string($candidate)) {
		continue;
	}

	foreach (array('/upload/system/library/dockercart/catalog/unit_catalog.php', '/system/library/dockercart/catalog/unit_catalog.php') as $relative) {
		if (is_file(rtrim($candidate, '/') . $relative)) {
			$unit_library = rtrim($candidate, '/') . $relative;
			break 2;
		}
	}
}

if ($unit_library === '') {
	fwrite(STDERR, "Unit catalogue migration: application sources not found.\n");
	exit(1);
}

require_once $unit_library;

if (PHP_SAPI !== 'cli') {
	fwrite(STDERR, "This migration must run from CLI.\n");
	exit(1);
}

$prefix = (string)(getenv('DB_PREFIX') ?: 'oc_');

if ($prefix === '' || preg_match('/[^a-zA-Z0-9_]/', $prefix)) {
	fwrite(STDERR, "Unsupported DB_PREFIX.\n");
	exit(1);
}

$db = new mysqli(
	(string)(getenv('DB_HOSTNAME') ?: getenv('MARIADB_HOST') ?: 'mariadb'),
	(string)(getenv('DB_USERNAME') ?: getenv('MARIADB_USER') ?: 'dockercart'),
	(string)(getenv('DB_PASSWORD') ?: getenv('MARIADB_PASSWORD') ?: ''),
	(string)(getenv('DB_DATABASE') ?: getenv('MARIADB_DATABASE') ?: 'dockercart'),
	(int)(getenv('DB_PORT') ?: '3306')
);

if ($db->connect_errno) {
	fwrite(STDERR, 'Unit catalogue migration: ' . $db->connect_error . "\n");
	exit(1);
}

$table = '`' . $prefix . 'dockercart_compare_unit`';
$statement = $db->prepare(
	'INSERT IGNORE INTO ' . $table . ' (`unit_code`, `family_code`, `factor`, `synonyms`, `status`, `sort_order`) VALUES (?, ?, ?, ?, 1, ?)'
);

if (!$statement) {
	fwrite(STDERR, 'Unit catalogue migration: ' . $db->error . "\n");
	exit(1);
}

foreach (UnitCatalog::defaultRows() as $row) {
	$synonyms = json_encode($row['synonyms'], JSON_UNESCAPED_UNICODE);
	$factor = (float)$row['factor'];
	$sort = (int)$row['sort_order'];

	$statement->bind_param('ssdsi', $row['unit_code'], $row['family_code'], $factor, $synonyms, $sort);
	$statement->execute();
}

$statement->close();
$db->close();
