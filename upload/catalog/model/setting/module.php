<?php
class ModelSettingModule extends Model {
	/**
	 * A module instance's decoded settings.
	 *
	 * The homepage renders ~10 module instances, each asking for its settings
	 * (an AJAX-heavy block would ask again). Written only by the admin module
	 * form / module delete, which drop the whole `module` prefix.
	 */
	public function getModule($module_id) {
		$cache_key = 'module.' . (int)$module_id;
		$module = $this->cache->get($cache_key);

		if (is_array($module)) {
			return $module;
		}

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "module WHERE module_id = '" . (int)$module_id . "'");

		if ($query->row) {
			$module = json_decode($query->row['setting'], true);

			if (!is_array($module)) {
				$module = array();
			}
		} else {
			$module = array();
		}

		$this->cache->set($cache_key, $module);

		return $module;
	}
}
