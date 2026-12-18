<?php
/**
 * Data migration for 20261223_retire_legacy_scheme_duplicates.sql.
 *
 * The 20261222_no_shared_layouts migration re-homed shared layouts into the
 * store's active theme with `scheme_key = ''`; the first activation of that
 * theme then applied its scheme as "never applied" and created a duplicate set
 * of layouts, module instances and route bindings. New applies adopt matching
 * legacy rows (`Dockercart\Theme\Importer::legacyClaims()`), but databases
 * already applied before that fix still hold both sets.
 *
 * Merges a legacy layout into the surviving scheme-owned layout with the same
 * theme and route signature:
 *
 *   1. missing route bindings of the legacy layout are added to the scheme one
 *      (store + route, never a new binding for another store);
 *   2. per-entity layout assignments and `config_layout_id` move to the scheme
 *      layout;
 *   3. the legacy layout, its descriptions, routes and module rows are deleted;
 *   4. a module instance referenced only by the deleted legacy layouts (and
 *      still unclaimed) is deleted too — instances still placed elsewhere or
 *      owned by a scheme are kept.
 *
 * The scheme snapshot (`oc_theme_scheme`) keeps pointing at the scheme rows, so
 * the merge does not invalidate it. A database without duplicate pairs is a
 * no-op, so replaying the file by hand is safe.
 */

declare(strict_types=1);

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
	fwrite(STDERR, 'Retire legacy scheme duplicates: ' . $db->connect_error . "\n");
	exit(1);
}

/**
 * @return mysqli_result|true
 */
function tsd_query(mysqli $db, string $sql) {
	$result = $db->query($sql);

	if ($result === false) {
		throw new RuntimeException('query failed: ' . $db->error . ' :: ' . $sql);
	}

	return $result;
}

/**
 * @return array<int, array<string, mixed>>
 */
function tsd_rows(mysqli $db, string $sql): array {
	$result = tsd_query($db, $sql);
	$rows = array();

	if ($result instanceof mysqli_result) {
		while ($row = $result->fetch_assoc()) {
			$rows[] = $row;
		}

		$result->free();
	}

	return $rows;
}

/**
 * Module instance id encoded at the end of a `layout_module.code` (`code.42`),
 * 0 for a plain module placement.
 */
function tsd_code_module_id(string $code): int {
	$dot = strrpos($code, '.');

	if ($dot === false) {
		return 0;
	}

	$suffix = substr($code, $dot + 1);

	return $suffix !== '' && ctype_digit($suffix) ? (int)$suffix : 0;
}

$db->begin_transaction();

try {
	$layouts = array();

	foreach (tsd_rows($db, "SELECT `layout_id`, `theme`, `scheme_key` FROM `{$prefix}layout` ORDER BY `layout_id` ASC") as $row) {
		$layouts[(int)$row['layout_id']] = array(
			'theme' => (string)$row['theme'],
			'scheme_key' => (string)$row['scheme_key'],
		);
	}

	$route_rows = array();
	$route_pairs = array();
	$signature_routes = array();

	foreach (tsd_rows($db, "SELECT `layout_id`, `store_id`, `route` FROM `{$prefix}layout_route` ORDER BY `layout_id` ASC, `store_id` ASC, `route` ASC") as $row) {
		$layout_id = (int)$row['layout_id'];
		$store_id = (int)$row['store_id'];
		$route = (string)$row['route'];

		if (!isset($layouts[$layout_id])) {
			continue;
		}

		$pair = $store_id . "\x00" . $route;

		if (isset($route_pairs[$layout_id][$pair])) {
			continue;
		}

		$route_pairs[$layout_id][$pair] = true;
		$route_rows[$layout_id][] = array('store_id' => $store_id, 'route' => $route);
		$signature_routes[$layout_id][$route] = true;
	}

	$signatures = array();

	foreach ($signature_routes as $layout_id => $routes) {
		$routes = array_keys($routes);
		sort($routes);
		$signatures[(int)$layout_id] = (string)json_encode($routes);
	}

	// Route signature identifies a layout inside one theme (the scheme format
	// makes routes unique across its document). A scheme-owned row is the one
	// that may survive; an unclaimed row with the same signature is the legacy
	// duplicate to retire.
	$scheme_by_theme_signature = array();

	foreach ($layouts as $layout_id => $layout) {
		if ($layout['theme'] === '' || $layout['scheme_key'] === '' || !isset($signatures[$layout_id])) {
			continue;
		}

		$key = $layout['theme'] . "\x00" . $signatures[$layout_id];

		if (!isset($scheme_by_theme_signature[$key]) || $layout_id < $scheme_by_theme_signature[$key]) {
			$scheme_by_theme_signature[$key] = $layout_id;
		}
	}

	$replacements = array();

	foreach ($layouts as $layout_id => $layout) {
		if ($layout['theme'] === '' || $layout['scheme_key'] !== '' || !isset($signatures[$layout_id])) {
			continue;
		}

		$key = $layout['theme'] . "\x00" . $signatures[$layout_id];

		if (isset($scheme_by_theme_signature[$key])) {
			$replacements[$layout_id] = $scheme_by_theme_signature[$key];
		}
	}

	if ($replacements === array()) {
		$db->rollback();
		echo "Retire legacy scheme duplicates: nothing to do.\n";

		exit(0);
	}

	$legacy_ids = array_keys($replacements);

	$layout_modules = array();
	$module_candidates = array();

	foreach (tsd_rows($db, "SELECT `layout_id`, `code` FROM `{$prefix}layout_module` WHERE `layout_id` IN (" . implode(',', array_map('intval', $legacy_ids)) . ") ORDER BY `layout_id` ASC, `position` ASC, `sort_order` ASC") as $row) {
		$layout_id = (int)$row['layout_id'];
		$code = (string)$row['code'];

		$layout_modules[$layout_id][] = $code;

		$module_id = tsd_code_module_id($code);

		if ($module_id > 0) {
			$module_candidates[$module_id] = true;
		}
	}

	$created_routes = 0;
	$repointed = 0;

	foreach ($replacements as $legacy_id => $scheme_id) {
		foreach ($route_rows[$legacy_id] ?? array() as $binding) {
			$pair = $binding['store_id'] . "\x00" . $binding['route'];

			if (isset($route_pairs[$scheme_id][$pair])) {
				continue;
			}

			tsd_query($db, "INSERT INTO `{$prefix}layout_route` SET `layout_id` = " . (int)$scheme_id . ", `store_id` = " . (int)$binding['store_id'] . ", `route` = '" . $db->real_escape_string($binding['route']) . "'");
			$route_pairs[$scheme_id][$pair] = true;
			$created_routes++;
		}

		foreach (array('product_to_layout', 'category_to_layout', 'information_to_layout') as $table) {
			tsd_query($db, "UPDATE `{$prefix}{$table}` SET `layout_id` = " . (int)$scheme_id . " WHERE `layout_id` = " . (int)$legacy_id);
			$repointed += $db->affected_rows;
		}

		tsd_query($db, "UPDATE `{$prefix}setting` SET `value` = '" . (int)$scheme_id . "' WHERE `code` = 'config' AND `key` = 'config_layout_id' AND `value` = '" . (int)$legacy_id . "'");
		$repointed += $db->affected_rows;
	}

	foreach ($replacements as $legacy_id => $scheme_id) {
		tsd_query($db, "DELETE FROM `{$prefix}layout_route` WHERE `layout_id` = " . (int)$legacy_id);
		tsd_query($db, "DELETE FROM `{$prefix}layout_module` WHERE `layout_id` = " . (int)$legacy_id);
		tsd_query($db, "DELETE FROM `{$prefix}layout_description` WHERE `layout_id` = " . (int)$legacy_id);
		tsd_query($db, "DELETE FROM `{$prefix}layout` WHERE `layout_id` = " . (int)$legacy_id);
	}

	$still_referenced = array();

	foreach (tsd_rows($db, "SELECT `code` FROM `{$prefix}layout_module`") as $row) {
		$module_id = tsd_code_module_id((string)$row['code']);

		if ($module_id > 0) {
			$still_referenced[$module_id] = true;
		}
	}

	$deleted_modules = 0;

	foreach (array_keys($module_candidates) as $module_id) {
		if (isset($still_referenced[$module_id])) {
			continue;
		}

		tsd_query($db, "DELETE FROM `{$prefix}module` WHERE `module_id` = " . (int)$module_id . " AND `scheme_key` = '' AND `scheme_theme` <> ''");
		$deleted_modules += $db->affected_rows;
	}

	$db->commit();

	echo 'Retire legacy scheme duplicates: merged ' . count($replacements) . ' legacy layout(s)'
		. ', added ' . $created_routes . ' route binding(s)'
		. ', repointed ' . $repointed . ' reference(s)'
		. ', deleted ' . $deleted_modules . " legacy module instance(s).\n";
} catch (Throwable $exception) {
	$db->rollback();

	fwrite(STDERR, 'Retire legacy scheme duplicates: ' . $exception->getMessage() . "\n");
	exit(1);
}
