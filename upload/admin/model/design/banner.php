<?php
class ModelDesignBanner extends Model {
	private $schema_ensured = false;

	public function addBanner($data) {
		$this->ensureSchema();

		$name = '';
		if (!empty($data['banner_description'])) {
			$desc = reset($data['banner_description']);
			$name = isset($desc['name']) ? $desc['name'] : '';
		}

		$this->db->query("INSERT INTO " . DB_PREFIX . "banner SET name = '" . $this->db->escape($name) . "', status = '" . (int)$data['status'] . "'");

		$banner_id = $this->db->getLastId();

		$this->saveBannerDescriptions($banner_id, $data);

		if (isset($data['banner_image'])) {
			foreach ($data['banner_image'] as $language_id => $value) {
				foreach ($value as $banner_image) {
					$this->insertBannerImage((int)$banner_id, (int)$language_id, $banner_image);
				}
			}
		}

		// The storefront caches banner → images per language.
		$this->cache->delete('banner');

		return $banner_id;
	}

	public function editBanner($banner_id, $data) {
		$this->ensureSchema();

		$name = '';
		if (!empty($data['banner_description'])) {
			$desc = reset($data['banner_description']);
			$name = isset($desc['name']) ? $desc['name'] : '';
		}

		$this->db->query("UPDATE " . DB_PREFIX . "banner SET name = '" . $this->db->escape($name) . "', status = '" . (int)$data['status'] . "' WHERE banner_id = '" . (int)$banner_id . "'");

		$this->saveBannerDescriptions($banner_id, $data);

		$this->db->query("DELETE FROM " . DB_PREFIX . "banner_image WHERE banner_id = '" . (int)$banner_id . "'");

		if (isset($data['banner_image'])) {
			foreach ($data['banner_image'] as $language_id => $value) {
				foreach ($value as $banner_image) {
					$this->insertBannerImage((int)$banner_id, (int)$language_id, $banner_image);
				}
			}
		}

		$this->cache->delete('banner');
	}

	public function deleteBanner($banner_id) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "banner WHERE banner_id = '" . (int)$banner_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "banner_description WHERE banner_id = '" . (int)$banner_id . "'");
		$this->db->query("DELETE FROM " . DB_PREFIX . "banner_image WHERE banner_id = '" . (int)$banner_id . "'");

		$this->cache->delete('banner');
	}

	public function editBannerField($banner_id, $status) {
		$this->db->query("UPDATE " . DB_PREFIX . "banner SET status = '" . (int)$status . "' WHERE banner_id = '" . (int)$banner_id . "'");

		$this->cache->delete('banner');
	}

	public function getBannerDescriptions($banner_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "banner_description WHERE banner_id = '" . (int)$banner_id . "'");

		$descriptions = array();
		foreach ($query->rows as $row) {
			$descriptions[$row['language_id']] = $row;
		}

		return $descriptions;
	}

	private function saveBannerDescriptions($banner_id, $data) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "banner_description WHERE banner_id = '" . (int)$banner_id . "'");

		if (isset($data['banner_description'])) {
			foreach ($data['banner_description'] as $language_id => $value) {
				if (!empty($value['name'])) {
					$this->db->query("INSERT INTO " . DB_PREFIX . "banner_description SET banner_id = '" . (int)$banner_id . "', language_id = '" . (int)$language_id . "', name = '" . $this->db->escape($value['name']) . "'");
				}
			}
		}
	}

	public function getBanner($banner_id) {
		$query = $this->db->query("SELECT DISTINCT * FROM " . DB_PREFIX . "banner WHERE banner_id = '" . (int)$banner_id . "'");

		return $query->row;
	}

	public function getBanners($data = array()) {
		$language_id = (int)$this->config->get('config_language_id');

		$sql = "SELECT b.*, bd.name FROM " . DB_PREFIX . "banner b LEFT JOIN " . DB_PREFIX . "banner_description bd ON (b.banner_id = bd.banner_id AND bd.language_id = '" . $language_id . "')";

		$sort_data = array(
			'name',
			'status'
		);

		if (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			if ($data['sort'] == 'name') {
				$sql .= " ORDER BY bd.name";
			} else {
				$sql .= " ORDER BY " . $data['sort'];
			}
		} else {
			$sql .= " ORDER BY bd.name";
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

	public function getBannerImages($banner_id) {
		$this->ensureSchema();

		$banner_image_data = array();

		$banner_image_query = $this->db->query("SELECT * FROM " . DB_PREFIX . "banner_image WHERE banner_id = '" . (int)$banner_id . "' ORDER BY sort_order ASC");

		foreach ($banner_image_query->rows as $banner_image) {
			$banner_image_data[$banner_image['language_id']][] = array(
				'title'              => $banner_image['title'],
				// The MariaDB column keeps its legacy name (`subtitle`); on the
				// storefront it is plain paragraph text under the title, exposed
				// as `text` — `subtitle` stays as an alias for older templates.
				'text'               => isset($banner_image['subtitle']) ? $banner_image['subtitle'] : '',
				'subtitle'           => isset($banner_image['subtitle']) ? $banner_image['subtitle'] : '',
				'accent_text'        => isset($banner_image['accent_text']) ? $banner_image['accent_text'] : '',
				'primary_btn_text'   => isset($banner_image['primary_btn_text']) ? $banner_image['primary_btn_text'] : '',
				'primary_btn_color'  => isset($banner_image['primary_btn_color']) ? $banner_image['primary_btn_color'] : '',
				'primary_btn_style'  => isset($banner_image['primary_btn_style']) && in_array($banner_image['primary_btn_style'], array('classic', 'modern'), true) ? $banner_image['primary_btn_style'] : 'modern',
				'image'              => $banner_image['image'],
				'image_portrait'     => isset($banner_image['image_portrait']) ? $banner_image['image_portrait'] : '',
				'link'               => isset($banner_image['link']) ? $banner_image['link'] : '',
				'video_type'         => isset($banner_image['video_type']) ? $banner_image['video_type'] : '',
				'video'              => isset($banner_image['video']) ? $banner_image['video'] : '',
				'content_position'   => isset($banner_image['content_position']) && in_array($banner_image['content_position'], array('left', 'center', 'right'), true) ? $banner_image['content_position'] : 'left',
				'sort_order'         => $banner_image['sort_order']
			);
		}

		return $banner_image_data;
	}

	public function getTotalBanners() {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "banner");

		return $query->row['total'];
	}

	private function insertBannerImage($banner_id, $language_id, $banner_image) {
		$image_portrait      = isset($banner_image['image_portrait']) ? $this->db->escape($banner_image['image_portrait']) : '';
		$link                = isset($banner_image['link']) ? $this->db->escape($banner_image['link']) : '';
		// `text` is the form field name; `subtitle` is accepted for callers
		// (and OCMODs) still posting the legacy key.
		$text                = isset($banner_image['text']) ? $banner_image['text'] : (isset($banner_image['subtitle']) ? $banner_image['subtitle'] : '');
		$subtitle            = $this->db->escape($text);
		$accent_text         = isset($banner_image['accent_text']) ? $this->db->escape($banner_image['accent_text']) : '';
		$primary_btn_text    = isset($banner_image['primary_btn_text']) ? $this->db->escape($banner_image['primary_btn_text']) : '';
		$primary_btn_color   = isset($banner_image['primary_btn_color']) ? $this->db->escape($banner_image['primary_btn_color']) : '';
		$primary_btn_style   = isset($banner_image['primary_btn_style']) && in_array($banner_image['primary_btn_style'], array('classic', 'modern'), true) ? $banner_image['primary_btn_style'] : 'modern';
		$video_type          = isset($banner_image['video_type']) ? $this->db->escape($banner_image['video_type']) : '';
		$video               = isset($banner_image['video']) ? $this->db->escape($banner_image['video']) : '';
		$content_position    = isset($banner_image['content_position']) ? $this->db->escape($banner_image['content_position']) : 'left';

		$this->db->query("INSERT INTO " . DB_PREFIX . "banner_image SET
			banner_id = '"           . (int)$banner_id . "',
			language_id = '"         . (int)$language_id . "',
			title = '"               . $this->db->escape($banner_image['title']) . "',
			subtitle = '"            . $subtitle . "',
			accent_text = '"         . $accent_text . "',
			primary_btn_text = '"    . $primary_btn_text . "',
			primary_btn_color = '"   . $primary_btn_color . "',
			primary_btn_style = '"   . $this->db->escape($primary_btn_style) . "',
			image = '"               . $this->db->escape($banner_image['image']) . "',
			image_portrait = '"      . $image_portrait . "',
			link = '"                . $link . "',
			video_type = '"          . $video_type . "',
			video = '"               . $video . "',
			content_position = '"   . $content_position . "',
			sort_order = '"          . (int)$banner_image['sort_order'] . "'");
	}

	private function ensureSchema() {
		if ($this->schema_ensured) {
			return;
		}

		$this->schema_ensured = true;

		// Migrate existing tables: add new columns if they don't exist
		$this->addColumnIfMissing(DB_PREFIX . 'banner_image', 'subtitle',
			"ALTER TABLE `" . DB_PREFIX . "banner_image` ADD `subtitle` varchar(255) NOT NULL DEFAULT '' AFTER `title`");
		$this->addColumnIfMissing(DB_PREFIX . 'banner_image', 'accent_text',
			"ALTER TABLE `" . DB_PREFIX . "banner_image` ADD `accent_text` varchar(128) NOT NULL DEFAULT '' AFTER `subtitle`");
		$this->addColumnIfMissing(DB_PREFIX . 'banner_image', 'accent_color',
			"ALTER TABLE `" . DB_PREFIX . "banner_image` ADD `accent_color` varchar(16) NOT NULL DEFAULT '' AFTER `accent_text`");
		$this->addColumnIfMissing(DB_PREFIX . 'banner_image', 'primary_btn_text',
			"ALTER TABLE `" . DB_PREFIX . "banner_image` ADD `primary_btn_text` varchar(64) NOT NULL DEFAULT '' AFTER `accent_color`");
		$this->addColumnIfMissing(DB_PREFIX . 'banner_image', 'primary_btn_color',
			"ALTER TABLE `" . DB_PREFIX . "banner_image` ADD `primary_btn_color` varchar(16) NOT NULL DEFAULT '' AFTER `primary_btn_text`");
		$this->addColumnIfMissing(DB_PREFIX . 'banner_image', 'primary_btn_style',
			"ALTER TABLE `" . DB_PREFIX . "banner_image` ADD `primary_btn_style` varchar(16) NOT NULL DEFAULT 'modern' AFTER `primary_btn_color`");
		$this->addColumnIfMissing(DB_PREFIX . 'banner_image', 'image_portrait',
			"ALTER TABLE `" . DB_PREFIX . "banner_image` ADD `image_portrait` varchar(255) NOT NULL DEFAULT '' AFTER `image`");
		$this->addColumnIfMissing(DB_PREFIX . 'banner_image', 'video_type',
			"ALTER TABLE `" . DB_PREFIX . "banner_image` ADD `video_type` varchar(16) NOT NULL DEFAULT '' AFTER `image_portrait`");
		$this->addColumnIfMissing(DB_PREFIX . 'banner_image', 'video',
			"ALTER TABLE `" . DB_PREFIX . "banner_image` ADD `video` varchar(255) NOT NULL DEFAULT '' AFTER `video_type`");
		$this->addColumnIfMissing(DB_PREFIX . 'banner_image', 'content_position',
			"ALTER TABLE `" . DB_PREFIX . "banner_image` ADD `content_position` varchar(16) NOT NULL DEFAULT 'left' AFTER `sort_order`");
		$this->addColumnIfMissing(DB_PREFIX . 'banner_image', 'link',
			"ALTER TABLE `" . DB_PREFIX . "banner_image` ADD `link` varchar(255) NOT NULL DEFAULT '' AFTER `image_portrait`");

		// Expand title column if still varchar(64)
		$this->db->query("ALTER TABLE `" . DB_PREFIX . "banner_image` MODIFY `title` varchar(255) NOT NULL");
	}

	private function addColumnIfMissing($table, $column, $alterSql) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->db->escape($table) . "' AND COLUMN_NAME = '" . $this->db->escape($column) . "'");

		if (!$query->row['total']) {
			$this->db->query($alterSql);
		}
	}
}


