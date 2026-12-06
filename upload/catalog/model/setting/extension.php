<?php
class ModelSettingExtension extends Model {
	/**
	 * Installed extensions of one type.
	 *
	 * Pure reference data (the row is written only by install/uninstall in the
	 * admin), read 2–4 times per page by the checkout totals/shipping/payment
	 * code. Cached under the same key as the admin copy of this model — the
	 * admin MVC tree shadows this class in the panel and in both API
	 * applications — so there is one entry per type.
	 */
	public function getExtensions($type) {
		$cache_key = 'extension.' . (string)$type;
		$extensions = $this->cache->get($cache_key);

		if (is_array($extensions)) {
			return $extensions;
		}

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "extension WHERE `type` = '" . $this->db->escape($type) . "'");

		$extensions = $query->rows;

		$this->cache->set($cache_key, $extensions);

		return $extensions;
	}
}
