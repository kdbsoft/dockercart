<?php
class ModelDesignBanner extends Model {
	/**
	 * A banner with its images for the active language.
	 *
	 * The homepage asks for 3 banners per render; the rows change only when an
	 * admin edits the banner (or a language is copied — that path already calls
	 * `cache->delete('banner')`).
	 */
	public function getBanner($banner_id) {
		$cache_key = 'banner.' . (int)$banner_id . '.' . (int)$this->config->get('config_language_id');
		$banner = $this->cache->get($cache_key);

		if (is_array($banner)) {
			return $banner;
		}

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "banner b LEFT JOIN " . DB_PREFIX . "banner_image bi ON (b.banner_id = bi.banner_id) WHERE b.banner_id = '" . (int)$banner_id . "' AND b.status = '1' AND bi.language_id = '" . (int)$this->config->get('config_language_id') . "' ORDER BY bi.sort_order ASC");

		$banner = $query->rows;

		$this->cache->set($cache_key, $banner);

		return $banner;
	}
}
