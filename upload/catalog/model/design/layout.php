<?php

use Dockercart\Layout\Resolver;

class ModelDesignLayout extends Model {
	/**
	 * Layout id for a route on this store and the active theme.
	 *
	 * The query is `'route' LIKE route` — the column is the pattern, so MySQL
	 * must scan `oc_layout_route` (plus a filesort) and cannot use an index.
	 * Four layout columns (left, right, content top/bottom) ask for it on every
	 * page, and the answer only changes when an admin saves a layout, so it is
	 * cached per route+store+theme and dropped by `ModelDesignLayout::addLayout/
	 * editLayout/deleteLayout` (admin) and by the store copier.
	 *
	 * Theme-scoped layouts (a paid theme ships its own page composition) win over
	 * shared ones for the same route, even when the shared row has a more specific
	 * pattern: otherwise a theme could never override a page completely. Within
	 * one level the legacy tie-break (`route DESC`) is kept.
	 *
	 * The route goes into the key as an md5: the file cache adaptor strips
	 * anything but `[A-Z0-9._-]`, so a raw `product/category` would collide with
	 * `productcategory`.
	 */
	public function getLayout($route) {
		$store_id = (int)$this->config->get('config_store_id');
		$theme = Resolver::themeDirectory($this->config);
		$theme_key = $theme !== '' ? $theme : '-';
		$cache_key = 'layout.route.' . $store_id . '.' . $theme_key . '.' . md5((string)$route);
		$layout_id = $this->cache->get($cache_key);

		if ($layout_id !== false && $layout_id !== null) {
			return (int)$layout_id;
		}

		$theme_sql = '';

		if ($theme !== '') {
			$theme_sql = " AND (l.theme = '' OR l.theme = '" . $this->db->escape($theme) . "')";
		}

		$theme_order = $theme !== '' ? '(l.theme <> \'\') DESC, ' : '';

		$query = $this->db->query("SELECT lr.layout_id FROM " . DB_PREFIX . "layout_route lr LEFT JOIN " . DB_PREFIX . "layout l ON (l.layout_id = lr.layout_id) WHERE '" . $this->db->escape($route) . "' LIKE lr.route AND lr.store_id = '" . $store_id . "'" . $theme_sql . " ORDER BY " . $theme_order . "lr.route DESC LIMIT 1");

		$layout_id = $query->num_rows ? (int)$query->row['layout_id'] : 0;

		$this->cache->set($cache_key, $layout_id);

		return $layout_id;
	}

	/**
	 * Theme directory a layout belongs to, '' for a shared layout.
	 *
	 * Cached under the `layout.` prefix, which the admin layout writer drops.
	 */
	public function getLayoutTheme($layout_id) {
		$cache_key = 'layout.theme.' . (int)$layout_id;
		$layout_theme = $this->cache->get($cache_key);

		if ($layout_theme !== false && $layout_theme !== null) {
			return (string)$layout_theme;
		}

		$query = $this->db->query("SELECT theme FROM " . DB_PREFIX . "layout WHERE layout_id = '" . (int)$layout_id . "'");

		$layout_theme = $query->num_rows ? (string)$query->row['theme'] : '';

		$this->cache->set($cache_key, $layout_theme);

		return $layout_theme;
	}

	public function getLayoutModules($layout_id, $position) {
		$cache_key = 'layout.modules.' . (int)$layout_id . '.' . md5((string)$position);
		$modules = $this->cache->get($cache_key);

		if (is_array($modules)) {
			return $modules;
		}

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "layout_module WHERE layout_id = '" . (int)$layout_id . "' AND position = '" . $this->db->escape($position) . "' ORDER BY sort_order");

		$modules = $query->rows;

		$this->cache->set($cache_key, $modules);

		return $modules;
	}
}
