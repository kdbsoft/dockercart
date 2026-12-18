<?php
/**
 * Data migration for 20261222_no_shared_layouts.sql.
 *
 * Re-homes the legacy shared layouts (`oc_layout.theme = ''`) into the active
 * theme of the stores that bind them, then removes what that re-homing makes
 * redundant. A database without shared rows (a fresh install from the
 * regenerated init.sql) is a no-op, so replaying the file by hand is safe.
 *
 *   1. Every store's active theme directory is resolved like
 *      `ModelDesignLayout::themeDirectoryForStore()`: `config_theme` →
 *      `theme_<code>_directory` → the code itself → `dockercart`.
 *   2. A shared layout is re-homed into the first theme of the stores that
 *      bind it. When stores of a second theme bind the same row, the row is
 *      cloned (name, descriptions, module placements) into that theme and
 *      those stores' route rows follow the clone — a layout row is
 *      store-independent, so one row cannot serve two themes.
 *   3. Per-entity layout assignments (`oc_product_to_layout`, ...) and the
 *      per-store `config_layout_id` that reference a re-homed row move to the
 *      same-named layout of the store's theme when one exists (scheme-owned
 *      rows preferred); otherwise the reference keeps the re-homed row.
 *   4. Route bindings are de-duplicated per (store, route): the layout that
 *      was already themed before this migration wins, because that is what
 *      the storefront rendered (a theme layout always beat a shared one).
 *   5. A re-homed layout left without any route binding, entity reference or
 *      `config_layout_id` reference is deleted — its composition was fully
 *      shadowed already.
 *   6. Untagged module instances (`oc_module.scheme_theme = ''`) follow their
 *      host: a placed one is stamped with the theme of the layout that places
 *      it, an unplaced one is a pre-theme-era leftover and is deleted.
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
	fwrite(STDERR, 'No shared layouts migration: ' . $db->connect_error . "\n");
	exit(1);
}

/**
 * @return mysqli_result|true
 */
function nsl_query(mysqli $db, string $sql) {
	$result = $db->query($sql);

	if ($result === false) {
		throw new RuntimeException('query failed: ' . $db->error . ' :: ' . $sql);
	}

	return $result;
}

/**
 * @return array<int, array<string, mixed>>
 */
function nsl_rows(mysqli $db, string $sql): array {
	$result = nsl_query($db, $sql);
	$rows = array();

	if ($result instanceof mysqli_result) {
		while ($row = $result->fetch_assoc()) {
			$rows[] = $row;
		}
	}

	return $rows;
}

function nsl_scalar(mysqli $db, string $sql) {
	$row = nsl_rows($db, $sql);

	return $row !== array() ? reset($row[0]) : null;
}

function nsl_setting(mysqli $db, string $prefix, string $code, string $key, int $store_id): string {
	$value = nsl_scalar($db, "SELECT `value` FROM `{$prefix}setting` WHERE `code` = '" . $db->real_escape_string($code) . "' AND `key` = '" . $db->real_escape_string($key) . "' AND `store_id` = " . $store_id);

	return is_string($value) ? trim($value) : '';
}

/**
 * Theme directory a store renders with, mirroring
 * ModelDesignLayout::themeDirectoryForStore() (which is not loadable from a
 * bare CLI migration).
 */
function nsl_store_theme(mysqli $db, string $prefix, int $store_id): string {
	$code = nsl_setting($db, $prefix, 'config', 'config_theme', $store_id);

	$directory = $code !== '' ? nsl_setting($db, $prefix, 'theme_' . $code, 'theme_' . $code . '_directory', $store_id) : '';

	if ($directory !== '') {
		return $directory;
	}

	return $code !== '' ? $code : 'dockercart';
}

$db->begin_transaction();

try {
	$shared = array();
	$shared_rows = nsl_rows($db, "SELECT `layout_id`, `name` FROM `{$prefix}layout` WHERE `theme` = '' ORDER BY `layout_id` ASC");

	foreach ($shared_rows as $row) {
		$shared[(int)$row['layout_id']] = (string)$row['name'];
	}

	$untagged = nsl_rows($db, "SELECT `module_id`, `code` FROM `{$prefix}module` WHERE `scheme_theme` = '' ORDER BY `module_id` ASC");

	if ($shared === array() && $untagged === array()) {
		$db->rollback();

		echo "No shared layouts migration: nothing to do.\n";

		exit(0);
	}

	// ── 1. active theme per store ─────────────────────────────────────────
	$stores = array(0);

	foreach (nsl_rows($db, "SELECT `store_id` FROM `{$prefix}store` ORDER BY `store_id` ASC") as $row) {
		$store_id = (int)$row['store_id'];

		if ($store_id > 0 && !in_array($store_id, $stores, true)) {
			$stores[] = $store_id;
		}
	}

	$store_theme = array();

	foreach ($stores as $store_id) {
		$store_theme[$store_id] = nsl_store_theme($db, $prefix, $store_id);
	}

	// ── 2. re-home shared layouts; clone per extra theme ──────────────────
	$route_rows = array();

	foreach (nsl_rows($db, "SELECT `layout_route_id`, `layout_id`, `store_id`, `route` FROM `{$prefix}layout_route`") as $row) {
		$route_rows[] = array(
			'layout_route_id' => (int)$row['layout_route_id'],
			'layout_id' => (int)$row['layout_id'],
			'store_id' => (int)$row['store_id'],
			'route' => (string)$row['route'],
		);
	}

	$adopted = array();
	$clones = array();
	$clone_of = array();
	$cloned = 0;

	foreach (array_keys($shared) as $layout_id) {
		$themes = array();

		foreach ($route_rows as $binding) {
			if ($binding['layout_id'] !== $layout_id) {
				continue;
			}

			$theme = $store_theme[$binding['store_id']];

			if (!in_array($theme, $themes, true)) {
				$themes[] = $theme;
			}
		}

		if ($themes === array()) {
			// Nothing binds it: the default theme adopts the row so its
			// entity references keep rendering.
			$themes = array('dockercart');
		}

		nsl_query($db, "UPDATE `{$prefix}layout` SET `theme` = '" . $db->real_escape_string($themes[0]) . "' WHERE `layout_id` = " . $layout_id);
		$adopted[$layout_id] = $themes[0];

		foreach (array_slice($themes, 1) as $theme) {
			nsl_query($db, "INSERT INTO `{$prefix}layout` (`name`, `theme`, `scheme_key`) SELECT `name`, '" . $db->real_escape_string($theme) . "', `scheme_key` FROM `{$prefix}layout` WHERE `layout_id` = " . $layout_id);

			$clone_id = (int)$db->insert_id;

			nsl_query($db, "INSERT INTO `{$prefix}layout_description` (`layout_id`, `language_id`, `name`) SELECT " . $clone_id . ", `language_id`, `name` FROM `{$prefix}layout_description` WHERE `layout_id` = " . $layout_id);
			nsl_query($db, "INSERT INTO `{$prefix}layout_module` (`layout_id`, `code`, `position`, `sort_order`) SELECT " . $clone_id . ", `code`, `position`, `sort_order` FROM `{$prefix}layout_module` WHERE `layout_id` = " . $layout_id);

			foreach ($stores as $store_id) {
				if ($store_theme[$store_id] !== $theme) {
					continue;
				}

				nsl_query($db, "UPDATE `{$prefix}layout_route` SET `layout_id` = " . $clone_id . " WHERE `layout_id` = " . $layout_id . " AND `store_id` = " . $store_id);
			}

			$clones[$layout_id][$theme] = $clone_id;
			$clone_of[$clone_id] = $layout_id;
			$cloned++;
		}
	}

	$former_shared = array_fill_keys(array_keys($shared), true);

	foreach ($clone_of as $clone_id => $unused) {
		$former_shared[$clone_id] = true;
	}

	// ── 3. repoint entity references and the store default layout ────────
	$layout_name = array();
	$layout_theme_row = array();
	$layout_scheme_key = array();

	foreach (nsl_rows($db, "SELECT `layout_id`, `name`, `theme`, `scheme_key` FROM `{$prefix}layout`") as $row) {
		$layout_name[(int)$row['layout_id']] = (string)$row['name'];
		$layout_theme_row[(int)$row['layout_id']] = (string)$row['theme'];
		$layout_scheme_key[(int)$row['layout_id']] = (string)$row['scheme_key'];
	}

	$namesake_cache = array();

	/**
	 * A layout of `$theme` with the same name, created before this migration
	 * (never a re-homed row): the store's real composition. A scheme-owned row
	 * wins over a manually created namesake.
	 */
	$namesake = function (int $layout_id, string $theme) use (&$namesake_cache, &$former_shared, &$layout_name, &$layout_theme_row, &$layout_scheme_key): int {
		$name_key = mb_strtolower(trim($layout_name[$layout_id]));

		if (!isset($namesake_cache[$theme][$name_key])) {
			$found = 0;
			$found_schemed = false;

			foreach ($layout_name as $candidate_id => $candidate_name) {
				if (isset($former_shared[$candidate_id])) {
					continue;
				}

				if ($layout_theme_row[$candidate_id] !== $theme || mb_strtolower(trim($candidate_name)) !== $name_key) {
					continue;
				}

				$candidate_schemed = $layout_scheme_key[$candidate_id] !== '';

				if ($found === 0 || ($candidate_schemed && !$found_schemed)) {
					$found = $candidate_id;
					$found_schemed = $candidate_schemed;
				}
			}

			$namesake_cache[$theme][$name_key] = $found;
		}

		return $namesake_cache[$theme][$name_key];
	};

	$repointed = 0;

	foreach ($stores as $store_id) {
		$theme = $store_theme[$store_id];

		$target_for = function (int $layout_id) use ($theme, &$namesake, &$clones, &$clone_of, &$layout_theme_row): int {
			if (($layout_theme_row[$layout_id] ?? '') === $theme) {
				// Homed into this store's theme: a same-named pre-themed
				// layout (the real composition) wins, else the row itself.
				$namesake_id = $namesake($layout_id, $theme);

				return $namesake_id > 0 ? $namesake_id : $layout_id;
			}

			// A row homed into another theme: prefer a same-named themed
			// layout, then this theme's clone of the original row.
			$original = $clone_of[$layout_id] ?? $layout_id;

			$namesake_id = $namesake($original, $theme);

			if ($namesake_id > 0) {
				return $namesake_id;
			}

			return $clones[$original][$theme] ?? $layout_id;
		};

		foreach (array('product_to_layout' => 'product_id', 'category_to_layout' => 'category_id', 'information_to_layout' => 'information_id') as $table => $entity) {
			$shared_ids = implode(',', array_keys($former_shared));

			if ($shared_ids === '') {
				continue;
			}

			foreach (nsl_rows($db, "SELECT `{$entity}`, `layout_id` FROM `{$prefix}{$table}` WHERE `store_id` = " . $store_id . " AND `layout_id` IN (" . $shared_ids . ")") as $row) {
				$entity_id = (int)$row[$entity];
				$layout_id = (int)$row['layout_id'];
				$target = $target_for($layout_id);

				if ($target !== $layout_id) {
					nsl_query($db, "UPDATE `{$prefix}{$table}` SET `layout_id` = " . $target . " WHERE `{$entity}` = " . $entity_id . " AND `store_id` = " . $store_id);
					$repointed++;
				}
			}
		}

		$default_id = (int)nsl_setting($db, $prefix, 'config', 'config_layout_id', $store_id);

		if ($default_id > 0 && isset($former_shared[$default_id])) {
			$target = $target_for($default_id);

			if ($target !== $default_id) {
				nsl_query($db, "UPDATE `{$prefix}setting` SET `value` = '" . $target . "' WHERE `code` = 'config' AND `key` = 'config_layout_id' AND `store_id` = " . $store_id);
				$repointed++;
			}
		}
	}

	// ── 4. de-duplicate route bindings per (store, route) ─────────────────
	$by_route = array();

	foreach ($route_rows as $binding) {
		$by_route[$binding['store_id'] . "\x00" . $binding['route']][] = $binding;
	}

	$dropped_bindings = 0;

	foreach ($by_route as $bindings) {
		if (count($bindings) < 2) {
			continue;
		}

		$pre_themed = array();

		foreach ($bindings as $binding) {
			if (!isset($former_shared[$binding['layout_id']])) {
				$pre_themed[] = $binding['layout_id'];
			}
		}

		if ($pre_themed === array()) {
			// Only former-shared rows: whatever ambiguity exists predates
			// this migration and is not ours to rewrite.
			continue;
		}

		foreach ($bindings as $binding) {
			if (isset($former_shared[$binding['layout_id']])) {
				nsl_query($db, "DELETE FROM `{$prefix}layout_route` WHERE `layout_route_id` = " . $binding['layout_route_id']);
				$dropped_bindings++;
			}
		}
	}

	// ── 5. delete re-homed layouts nothing references any more ────────────
	$deleted_layouts = 0;

	foreach (array_keys($former_shared) as $layout_id) {
		$routes = (int)nsl_scalar($db, "SELECT COUNT(*) FROM `{$prefix}layout_route` WHERE `layout_id` = " . $layout_id);

		if ($routes > 0) {
			continue;
		}

		$references = 0;

		foreach (array('product_to_layout', 'category_to_layout', 'information_to_layout') as $table) {
			$references += (int)nsl_scalar($db, "SELECT COUNT(*) FROM `{$prefix}{$table}` WHERE `layout_id` = " . $layout_id);
		}

		$references += (int)nsl_scalar($db, "SELECT COUNT(*) FROM `{$prefix}setting` WHERE `code` = 'config' AND `key` = 'config_layout_id' AND CAST(`value` AS UNSIGNED) = " . $layout_id);

		if ($references > 0) {
			continue;
		}

		nsl_query($db, "DELETE FROM `{$prefix}layout` WHERE `layout_id` = " . $layout_id);
		nsl_query($db, "DELETE FROM `{$prefix}layout_description` WHERE `layout_id` = " . $layout_id);
		nsl_query($db, "DELETE FROM `{$prefix}layout_module` WHERE `layout_id` = " . $layout_id);
		$deleted_layouts++;
	}

	// ── 6. untagged module instances follow their host ───────────────────
	$stamped = 0;
	$deleted_instances = 0;

	foreach ($untagged as $row) {
		$module_id = (int)$row['module_id'];

		$placed = nsl_rows($db, "SELECT l.`theme` FROM `{$prefix}layout_module` lm INNER JOIN `{$prefix}layout` l ON (l.`layout_id` = lm.`layout_id`) WHERE lm.`code` LIKE '%." . $module_id . "' ORDER BY lm.`layout_id` ASC LIMIT 1");

		if ($placed !== array()) {
			$theme = (string)reset($placed[0]);

			if ($theme !== '') {
				nsl_query($db, "UPDATE `{$prefix}module` SET `scheme_theme` = '" . $db->real_escape_string($theme) . "' WHERE `module_id` = " . $module_id);
				$stamped++;
				continue;
			}
		}

		nsl_query($db, "DELETE FROM `{$prefix}module` WHERE `module_id` = " . $module_id);
		$deleted_instances++;
	}

	$db->commit();

	echo 'No shared layouts migration: re-homed ' . count($shared) . ' layout(s)'
		. ($cloned > 0 ? ', cloned ' . $cloned . ' for other themes' : '')
		. ', repointed ' . $repointed . ' reference(s)'
		. ', dropped ' . $dropped_bindings . ' duplicate route binding(s)'
		. ', deleted ' . $deleted_layouts . ' shadowed layout(s)'
		. ', stamped ' . $stamped . ' and deleted ' . $deleted_instances . ' module instance(s)'
		. ".\n";
} catch (Throwable $exception) {
	$db->rollback();

	fwrite(STDERR, 'No shared layouts migration: ' . $exception->getMessage() . "\n");
	exit(1);
}
