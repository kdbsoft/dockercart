<?php
class ModelDesignLayout extends Model {
	public function addLayout($data) {
		// Backward compat: convert old $data['name'] format to layout_description
		if (!isset($data['layout_description']) && isset($data['name'])) {
			$language_id = (int)$this->config->get('config_language_id');
			$data['layout_description'] = array(
				$language_id => array('name' => $data['name'])
			);
		}

		$name = '';
		if (!empty($data['layout_description'])) {
			$desc = reset($data['layout_description']);
			$name = isset($desc['name']) ? $desc['name'] : '';
		}

		$theme = isset($data['theme']) ? preg_replace('/[^a-z0-9_.-]/i', '', (string)$data['theme']) : '';

		if ($theme === '') {
			// Every layout belongs to a theme; an unset one joins the store's
			// active composition.
			$theme = $this->themeDirectoryForStore(0);
		}
		$scheme_key = isset($data['scheme_key']) ? preg_replace('/[^a-z0-9_.-]/i', '', (string)$data['scheme_key']) : '';

		$this->db->query("INSERT INTO " . DB_PREFIX . "layout SET name = '" . $this->db->escape($name) . "', theme = '" . $this->db->escape($theme) . "', scheme_key = '" . $this->db->escape($scheme_key) . "'");

		// The storefront caches route → layout and layout → modules.
		$this->cache->delete('layout');

		$layout_id = $this->db->getLastId();

		$this->saveLayoutDescriptions($layout_id, $data);

		if (isset($data['layout_route'])) {
			foreach ($data['layout_route'] as $layout_route) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "layout_route SET layout_id = '" . (int)$layout_id . "', store_id = '" . (int)$layout_route['store_id'] . "', route = '" . $this->db->escape($layout_route['route']) . "'");
			}
		}

		if (isset($data['layout_module'])) {
			foreach ($data['layout_module'] as $layout_module) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "layout_module SET layout_id = '" . (int)$layout_id . "', code = '" . $this->db->escape($layout_module['code']) . "', position = '" . $this->db->escape($layout_module['position']) . "', sort_order = '" . (int)$layout_module['sort_order'] . "'");
			}
		}

		return $layout_id;
	}

	public function editLayout($layout_id, $data) {
		// Backward compat: convert old $data['name'] format to layout_description
		if (!isset($data['layout_description']) && isset($data['name'])) {
			$language_id = (int)$this->config->get('config_language_id');
			$data['layout_description'] = array(
				$language_id => array('name' => $data['name'])
			);
		}

		$name = '';
		if (!empty($data['layout_description'])) {
			$desc = reset($data['layout_description']);
			$name = isset($desc['name']) ? $desc['name'] : '';
		}

		$this->db->query("UPDATE " . DB_PREFIX . "layout SET name = '" . $this->db->escape($name) . "' WHERE layout_id = '" . (int)$layout_id . "'");

		$this->cache->delete('layout');

		$this->saveLayoutDescriptions($layout_id, $data);

		$this->db->query("DELETE FROM " . DB_PREFIX . "layout_route WHERE layout_id = '" . (int)$layout_id . "'");

		if (isset($data['layout_route'])) {
			foreach ($data['layout_route'] as $layout_route) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "layout_route SET layout_id = '" . (int)$layout_id . "', store_id = '" . (int)$layout_route['store_id'] . "', route = '" . $this->db->escape($layout_route['route']) . "'");
			}
		}

		$this->db->query("DELETE FROM " . DB_PREFIX . "layout_module WHERE layout_id = '" . (int)$layout_id . "'");

		if (isset($data['layout_module'])) {
			foreach ($data['layout_module'] as $layout_module) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "layout_module SET layout_id = '" . (int)$layout_id . "', code = '" . $this->db->escape($layout_module['code']) . "', position = '" . $this->db->escape($layout_module['position']) . "', sort_order = '" . (int)$layout_module['sort_order'] . "'");
			}
		}
	}

	/**
	 * Claims an unclaimed layout (no `scheme_key`) for a scheme key on first
	 * apply, preserving the store's existing composition instead of creating a
	 * duplicate for the same theme and route.
	 */
	public function claimSchemeKey($layout_id, string $scheme_key): void {
		$scheme_key = (string)preg_replace('/[^a-z0-9_.-]/i', '', $scheme_key);

		if ($scheme_key === '') {
			throw new \RuntimeException('Scheme key is required to claim a layout');
		}

		$this->db->query("UPDATE " . DB_PREFIX . "layout SET scheme_key = '" . $this->db->escape($scheme_key) . "' WHERE layout_id = '" . (int)$layout_id . "' AND scheme_key = '' AND theme <> ''");

		if ($this->db->countAffected() !== 1) {
			throw new \RuntimeException('Layout ' . (int)$layout_id . ' could not be claimed by the scheme');
		}

		$this->cache->delete('layout');
	}

	public function deleteLayout($layout_id) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "layout WHERE layout_id = '" . (int)$layout_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "layout_description WHERE layout_id = '" . (int)$layout_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "layout_route WHERE layout_id = '" . (int)$layout_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "layout_module WHERE layout_id = '" . (int)$layout_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "category_to_layout WHERE layout_id = '" . (int)$layout_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "product_to_layout WHERE layout_id = '" . (int)$layout_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "information_to_layout WHERE layout_id = '" . (int)$layout_id . "'");

		$this->cache->delete('layout');
	}

	public function getLayoutDescriptions($layout_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "layout_description WHERE layout_id = '" . (int)$layout_id . "'");

		$descriptions = array();
		foreach ($query->rows as $row) {
			$descriptions[$row['language_id']] = $row;
		}

		return $descriptions;
	}

	private function saveLayoutDescriptions($layout_id, $data) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "layout_description WHERE layout_id = '" . (int)$layout_id . "'");

		if (isset($data['layout_description'])) {
			foreach ($data['layout_description'] as $language_id => $value) {
				if (!empty($value['name'])) {
					$this->db->query("INSERT INTO " . DB_PREFIX . "layout_description SET layout_id = '" . (int)$layout_id . "', language_id = '" . (int)$language_id . "', name = '" . $this->db->escape($value['name']) . "'");
				}
			}
		}
	}

	public function getLayout($layout_id) {
		$query = $this->db->query("SELECT DISTINCT * FROM " . DB_PREFIX . "layout WHERE layout_id = '" . (int)$layout_id . "'");

		return $query->row;
	}

	public function getLayouts($data = array()) {
		$language_id = (int)$this->config->get('config_language_id');

		$sql = "SELECT l.*, ld.name FROM " . DB_PREFIX . "layout l LEFT JOIN " . DB_PREFIX . "layout_description ld ON (l.layout_id = ld.layout_id AND ld.language_id = '" . $language_id . "')";

		if (isset($data['theme'])) {
			$sql .= " WHERE l.theme = '" . $this->db->escape((string)$data['theme']) . "'";
		}

		$sort_data = array('name');

		if (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			if ($data['sort'] == 'name') {
				$sql .= " ORDER BY ld.name";
			} else {
				$sql .= " ORDER BY " . $data['sort'];
			}
		} else {
			$sql .= " ORDER BY ld.name";
		}

		if (isset($data['order']) && ($data['order'] == 'DESC')) {
			$sql .= " DESC";
		} else {
			$sql .= " ASC";
		}

		if (isset($data['start']) || isset($data['limit'])) {
			if ($data['start'] < 0) {
				$data['start'] = 0;
			}

			if ($data['limit'] < 1) {
				$data['limit'] = 20;
			}

			$sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
		}

		$query = $this->db->query($sql);

		return $query->rows;
	}

	public function getLayoutRoutes($layout_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "layout_route WHERE layout_id = '" . (int)$layout_id . "'");

		return $query->rows;
	}

	public function getLayoutModules($layout_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "layout_module WHERE layout_id = '" . (int)$layout_id . "' ORDER BY position ASC, sort_order ASC");

		return $query->rows;
	}

	public function getTotalLayouts($data = array()) {
		$sql = "SELECT COUNT(*) AS total FROM " . DB_PREFIX . "layout";

		if (isset($data['theme'])) {
			$sql .= " WHERE theme = '" . $this->db->escape((string)$data['theme']) . "'";
		}

		$query = $this->db->query($sql);

		return $query->row['total'];
	}

	/**
	 * Theme directory a store renders with (`dockercart`), never ''.
	 *
	 * `$theme_code` overrides the store's saved `config_theme` (the settings
	 * forms pass the posted value so a validation re-render keeps the chosen
	 * theme). The directory comes from `theme_<code>_directory`, falling back to
	 * the code itself, and a store whose theme cannot be resolved reads the
	 * platform default theme — every layout owner is a concrete theme.
	 */
	public function themeDirectoryForStore(int $store_id, string $theme_code = ''): string {
		$this->load->model('setting/setting');

		if ($theme_code === '') {
			$config = $this->model_setting_setting->getSetting('config', $store_id);

			$theme_code = isset($config['config_theme']) ? (string)$config['config_theme'] : '';

			if ($theme_code === '') {
				$theme_code = (string)$this->config->get('config_theme');
			}
		}

		if ($theme_code === '') {
			return \Dockercart\Layout\Resolver::DEFAULT_THEME;
		}

		$settings = $this->model_setting_setting->getSetting('theme_' . $theme_code, $store_id);
		$key = 'theme_' . $theme_code . '_directory';
		$directory = isset($settings[$key]) ? (string)$settings[$key] : '';

		if ($directory === '') {
			$directory = $theme_code;
		}

		return trim($directory, '/');
	}

	/**
	 * Layout options for one store's active theme.
	 *
	 * Returns the active theme's layouts; another theme's rows stay hidden. A
	 * selected layout outside that set is kept (flagged `fallback`) so a form
	 * save never drops an existing assignment.
	 *
	 * @return array<int, array{layout_id: int, name: string, theme: string, fallback: bool}>
	 */
	public function getLayoutsForStore(int $store_id, int $selected_layout_id = 0, string $theme_code = ''): array {
		$theme = $this->themeDirectoryForStore($store_id, $theme_code);

		return \Dockercart\Layout\Options::forTheme($this->getLayouts(), $theme, $selected_layout_id);
	}

	/**
	 * Layout a theme's scheme owns under a key (`theme` + `scheme_key` identity).
	 *
	 * Layout rows are store-independent (`oc_layout_route` carries `store_id`),
	 * so applying the same scheme to a second store must find and reuse this row
	 * instead of creating a duplicate composition.
	 *
	 * @return array<string, mixed>|null
	 */
	public function getLayoutByScheme(string $theme, string $scheme_key) {
		$query = $this->db->query("SELECT DISTINCT * FROM " . DB_PREFIX . "layout WHERE theme = '" . $this->db->escape($theme) . "' AND scheme_key = '" . $this->db->escape($scheme_key) . "' LIMIT 1");

		return $query->num_rows ? $query->row : null;
	}

	/**
	 * Default layout of one theme for a store.
	 *
	 * Selection follows `Dockercart\Layout\Options::defaultLayoutId()`: the
	 * layout bound to the store's empty route pattern wins (the scheme default
	 * over a re-homed legacy row), otherwise a scheme-owned `default` row.
	 *
	 * @return array<string, mixed>|null
	 */
	public function getDefaultLayoutForTheme(string $theme, int $store_id = 0): ?array {
		$theme = (string)preg_replace('/[^a-z0-9_.-]/i', '', $theme);

		if ($theme === '') {
			return null;
		}

		$layouts = $this->getLayouts(array('theme' => $theme));
		$routes = $this->db->query("SELECT layout_id, store_id, route FROM " . DB_PREFIX . "layout_route WHERE store_id = '" . (int)$store_id . "'");
		$default_id = \Dockercart\Layout\Options::defaultLayoutId($layouts, $routes->rows, $theme, $store_id);

		if ($default_id <= 0) {
			return null;
		}

		foreach ($layouts as $layout) {
			if ((int)$layout['layout_id'] === $default_id) {
				return $layout;
			}
		}

		return null;
	}
}