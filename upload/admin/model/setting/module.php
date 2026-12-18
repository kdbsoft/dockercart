<?php
class ModelSettingModule extends Model {
	/**
	 * Adds a module instance.
	 *
	 * `$scheme_theme` / `$scheme_key` mark an instance owned by a theme (see
	 * `Dockercart\Theme\Importer`). They are real columns, not a key inside
	 * `setting`: every module form rewrites `setting` wholesale, so a marker in the
	 * JSON would disappear on the first manual save and the importer would lose
	 * track of the instance it owns. A manually created instance (no theme passed)
	 * is stamped with the store's active theme directory, so it stays visible in
	 * the active-theme instance lists.
	 */
	public function addModule($code, $data, $scheme_theme = null, $scheme_key = '') {
		if ($scheme_theme === null) {
			$scheme_theme = $this->getActiveThemeDirectory();
		}

		$scheme_theme = preg_replace('/[^a-z0-9_.-]/i', '', (string)$scheme_theme);
		$scheme_key = preg_replace('/[^a-z0-9_.-]/i', '', (string)$scheme_key);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "module` SET `name` = '" . $this->db->escape($data['name']) . "', `code` = '" . $this->db->escape($code) . "', `setting` = '" . $this->db->escape(json_encode($data)) . "', `scheme_theme` = '" . $this->db->escape((string)$scheme_theme) . "', `scheme_key` = '" . $this->db->escape((string)$scheme_key) . "'");

		$this->cache->delete('module');

		return (int)$this->db->getLastId();
	}
	
	public function editModule($module_id, $data) {
		$this->db->query("UPDATE `" . DB_PREFIX . "module` SET `name` = '" . $this->db->escape($data['name']) . "', `setting` = '" . $this->db->escape(json_encode($data)) . "' WHERE `module_id` = '" . (int)$module_id . "'");

		$this->cache->delete('module');
	}

	/**
	 * Claims an unclaimed module instance (no `scheme_key`) for a scheme key on
	 * first apply, reusing the theme's existing instance instead of creating a
	 * duplicate.
	 */
	public function claimSchemeKey($module_id, string $scheme_key): void {
		$scheme_key = (string)preg_replace('/[^a-z0-9_.-]/i', '', $scheme_key);

		if ($scheme_key === '') {
			throw new \RuntimeException('Scheme key is required to claim a module instance');
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "module` SET `scheme_key` = '" . $this->db->escape($scheme_key) . "' WHERE `module_id` = '" . (int)$module_id . "' AND `scheme_key` = '' AND `scheme_theme` <> ''");

		if ($this->db->countAffected() !== 1) {
			throw new \RuntimeException('Module instance ' . (int)$module_id . ' could not be claimed by the scheme');
		}

		$this->cache->delete('module');
	}

	public function deleteModule($module_id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "module` WHERE `module_id` = '" . (int)$module_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "layout_module` WHERE `code` LIKE '%." . (int)$module_id . "'");

		$this->cache->delete('module');
		$this->cache->delete('layout');
	}
		
	public function getModule($module_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "module` WHERE `module_id` = '" . (int)$module_id . "'");

		if ($query->row) {
			return json_decode($query->row['setting'], true);
		} else {
			return array();
		}
	}
	
	public function getModules() {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "module` ORDER BY `code`");

		return $query->rows;
	}	
		
	public function getModulesByCode($code) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "module` WHERE `code` = '" . $this->db->escape($code) . "' ORDER BY `name`");

		return $query->rows;
	}

	/**
	 * Module instances of one code that belong to a theme directory.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getModulesByCodeForTheme($code, string $theme) {
		return \Dockercart\Theme\Instances::forTheme($this->getModulesByCode($code), $theme);
	}

	/**
	 * Directory of the default store's active theme (`dockercart`, `boston`, …),
	 * never '' — a store whose theme cannot be resolved reads the platform
	 * default theme.
	 */
	public function getActiveThemeDirectory(): string {
		$this->load->model('design/layout');

		return $this->model_design_layout->themeDirectoryForStore(0);
	}

	/**
	 * Instance a theme page scheme owns under a key.
	 *
	 * Module instances are store-independent (the page composition lives in
	 * `oc_layout_module`), so applying the same scheme to a second store reuses
	 * this row.
	 *
	 * @return array<string, mixed>|null
	 */
	public function getModuleByScheme(string $theme, string $scheme_key) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "module` WHERE `scheme_theme` = '" . $this->db->escape($theme) . "' AND `scheme_key` = '" . $this->db->escape($scheme_key) . "' LIMIT 1");

		return $query->num_rows ? $query->row : null;
	}
	
	public function deleteModulesByCode($code) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "module` WHERE `code` = '" . $this->db->escape($code) . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "layout_module` WHERE `code` LIKE '" . $this->db->escape($code) . "' OR `code` LIKE '" . $this->db->escape($code . '.%') . "'");

		$this->cache->delete('module');
		$this->cache->delete('layout');
	}	
}