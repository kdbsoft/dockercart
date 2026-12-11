<?php
class ModelSettingExtension extends Model {	
	public function getInstalled($type) {
		$extension_data = array();

		$query = $this->db->query("SELECT `code` FROM `" . DB_PREFIX . "extension` WHERE `type` = '" . $this->db->escape($type) . "' GROUP BY `code` ORDER BY `code`");

		foreach ($query->rows as $result) {
			$extension_data[] = $result['code'];
		}

		return $extension_data;
	}

	/**
	 * Full extension rows of a type.
	 *
	 * The storefront model of the same route (upload/catalog/model/setting/
	 * extension.php) declares the very same class, so only one of the two can
	 * exist in a request. The admin MVC tree wins in the panel and in the two
	 * API applications, which means the catalog checkout models — loaded by the
	 * customer API through Dockercart\Api\CatalogModels — see this
	 * implementation when they call $this->load->model('setting/extension').
	 * Keeping the catalog's getExtensions() here makes those models behave
	 * exactly like they do on the storefront.
	 *
	 * @param string $type total|shipping|payment|fraud|…
	 * @return array<int, array>
	 */
	public function getExtensions($type) {
		// Same key as the catalog copy of this model (only one of the two can
		// be loaded per request) — one cache entry per type, dropped by
		// install()/uninstall() below and by ModelSettingEvent::uninstall().
		$cache_key = 'extension.' . (string)$type;
		$extensions = $this->cache->get($cache_key);

		if (is_array($extensions)) {
			return $extensions;
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "extension` WHERE `type` = '" . $this->db->escape($type) . "'");

		$extensions = $query->rows;

		$this->cache->set($cache_key, $extensions);

		return $extensions;
	}

	public function install($type, $code) {
		$extensions = $this->getInstalled($type);

		if (!in_array($code, $extensions)) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "extension` SET `type` = '" . $this->db->escape($type) . "', `code` = '" . $this->db->escape($code) . "'");
		}

		$this->cache->delete('extension');
	}

	public function uninstall($type, $code) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "extension` WHERE `type` = '" . $this->db->escape($type) . "' AND `code` = '" . $this->db->escape($code) . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `code` = '" . $this->db->escape($type . '_' . $code) . "'");

		$this->cache->delete('extension');
	}	

	public function addExtensionInstall($filename, $extension_download_id = 0) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "extension_install` SET `filename` = '" . $this->db->escape($filename) . "', `extension_download_id` = '" . (int)$extension_download_id . "', `date_added` = NOW()");
	
		return $this->db->getLastId();
	}
	
	public function deleteExtensionInstall($extension_install_id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "extension_install` WHERE `extension_install_id` = '" . (int)$extension_install_id . "'");
	}

	/**
	 * Excludes Add-ons Store installs from the manual installer's history.
	 *
	 * Store installs deliberately share `oc_extension_install` (plus the
	 * `oc_extension_path` / `oc_modification` rows keyed by its id) so they can
	 * be rolled back and uninstalled like a manual upload, but they are
	 * managed from the store page. The link back to the store is
	 * `oc_dockercart_extension_meta.extension_install_id` with
	 * `source = 'store'`. Shared by the list and the total below so the
	 * history pagination cannot drift between the two queries.
	 */
	private function excludeStoreExtensionInstalls(): string {
		return " WHERE NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "dockercart_extension_meta` AS `meta` WHERE `meta`.`extension_install_id` = `ei`.`extension_install_id` AND `meta`.`source` = 'store')";
	}

	public function getExtensionInstalls($start = 0, $limit = 10) {
		if ($start < 0) {
			$start = 0;
		}

		if ($limit < 1) {
			$limit = 10;
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "extension_install` AS `ei`" . $this->excludeStoreExtensionInstalls() . " ORDER BY `ei`.`date_added` DESC LIMIT " . (int)$start . "," . (int)$limit);

		return $query->rows;
	}

	public function getExtensionInstallByExtensionDownloadId($extension_download_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "extension_install` WHERE `extension_download_id` = '" . (int)$extension_download_id . "'");

		return $query->row;
	}
		
	public function getTotalExtensionInstalls() {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "extension_install` AS `ei`" . $this->excludeStoreExtensionInstalls());

		return $query->row['total'];
	}
		
	public function addExtensionPath($extension_install_id, $path) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "extension_path` SET `extension_install_id` = '" . (int)$extension_install_id . "', `path` = '" . $this->db->escape($path) . "', `date_added` = NOW()");
	}
		
	public function deleteExtensionPath($extension_path_id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "extension_path` WHERE `extension_path_id` = '" . (int)$extension_path_id . "'");
	}

	public function deleteExtensionPathsByExtensionInstallId($extension_install_id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "extension_path` WHERE `extension_install_id` = '" . (int)$extension_install_id . "'");
	}
	
	public function getExtensionPathsByExtensionInstallId($extension_install_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "extension_path` WHERE `extension_install_id` = '" . (int)$extension_install_id . "' ORDER BY `date_added` ASC");

		return $query->rows;
	}
}