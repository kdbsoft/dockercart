<?php
class ModelDesignLayout extends Model {
	/**
	 * Layout id for a route.
	 *
	 * The query is `'route' LIKE route` — the column is the pattern, so MySQL
	 * must scan `oc_layout_route` (plus a filesort) and cannot use an index.
	 * Four layout columns (left, right, content top/bottom) ask for it on every
	 * page, and the answer only changes when an admin saves a layout, so it is
	 * cached per route+store and dropped by `ModelDesignLayout::addLayout/
	 * editLayout/deleteLayout` (admin) and by the store copier.
	 *
	 * The route goes into the key as an md5: the file cache adaptor strips
	 * anything but `[A-Z0-9._-]`, so a raw `product/category` would collide with
	 * `productcategory`.
	 */
	public function getLayout($route) {
		$store_id = (int)$this->config->get('config_store_id');
		$cache_key = 'layout.route.' . $store_id . '.' . md5((string)$route);
		$layout_id = $this->cache->get($cache_key);

		if ($layout_id !== false && $layout_id !== null) {
			return (int)$layout_id;
		}

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "layout_route WHERE '" . $this->db->escape($route) . "' LIKE route AND store_id = '" . $store_id . "' ORDER BY route DESC LIMIT 1");

		$layout_id = $query->num_rows ? (int)$query->row['layout_id'] : 0;

		$this->cache->set($cache_key, $layout_id);

		return $layout_id;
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
